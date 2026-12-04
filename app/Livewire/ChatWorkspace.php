<?php

namespace App\Livewire;

use App\Events\ChatRequestUpdated;
use App\Events\MessageDeleted;
use App\Events\MessageSent;
use App\Events\MessagesRead;
use App\Models\Block;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * @property-read ?Conversation $activeConversation
 */
#[Layout('layouts.app')]
#[Title('Chat')]
class ChatWorkspace extends Component
{
    public string $search = '';

    public ?int $activeConversationId = null;

    public string $messageBody = '';

    public int $authUserId;

    public int $messagesLimit = 30;

    public function mount(): void
    {
        $this->authUserId = (int) Auth::id();
    }

    public function getListeners(): array
    {
        return [
            "echo-private:users.{$this->authUserId},.chat-request.updated" => 'handleChatRequestUpdated',
            "echo-private:users.{$this->authUserId},.message.sent" => 'handleInboxMessageSent',
        ];
    }

    public function handleChatRequestUpdated(): void
    {
        unset($this->incomingRequests, $this->outgoingRequests, $this->acceptedConversations, $this->searchResults, $this->activeConversation);
    }

    public function handleInboxMessageSent(): void
    {
        $this->markActiveConversationAsRead();
        unset($this->acceptedConversations, $this->messages, $this->activeConversation);
    }

    public function handleMessageSent(): void
    {
        $this->markActiveConversationAsRead();
        unset($this->messages, $this->acceptedConversations, $this->activeConversation, $this->hasOlderMessages);
        $this->dispatch('scroll-to-bottom');
    }

    public function handleMessagesRead(): void
    {
        unset($this->messages, $this->acceptedConversations);
    }

    public function markActiveConversationAsRead(): void
    {
        if (! $this->activeConversationId) {
            return;
        }

        $now = now();
        $updated = Message::query()
            ->where('conversation_id', $this->activeConversationId)
            ->where('sender_id', '!=', $this->authUserId)
            ->whereNull('read_at')
            ->update(['read_at' => $now]);

        if ($updated > 0) {
            broadcast(new MessagesRead(
                $this->activeConversationId,
                $this->authUserId,
                $now->toIso8601String(),
            ))->toOthers();

            unset($this->acceptedConversations, $this->messages);
        }
    }

    public function loadOlderMessages(): void
    {
        $this->messagesLimit += 30;
        unset($this->messages, $this->hasOlderMessages);
    }

    public function requestChat(int $targetUserId): void
    {
        $authId = $this->authUserId;

        if ($targetUserId === $authId) {
            return;
        }

        $rateLimitKey = 'request-chat:'.$authId;
        if (RateLimiter::tooManyAttempts($rateLimitKey, 10)) {
            $seconds = RateLimiter::availableIn($rateLimitKey);
            $this->addError('rateLimit', "Too many chat requests. Please wait {$seconds} seconds.");

            return;
        }
        RateLimiter::hit($rateLimitKey, 60);

        User::query()->findOrFail($targetUserId);

        if (Block::isBlockedBetween($authId, $targetUserId)) {
            $this->addError('rateLimit', 'Unable to send chat request to this user.');

            return;
        }

        $userOneId = min($authId, $targetUserId);
        $userTwoId = max($authId, $targetUserId);
        $pairKey = Conversation::pairKeyFor($authId, $targetUserId);

        $conversation = Conversation::query()->where('pair_key', $pairKey)->first();

        if ($conversation) {
            if ($conversation->isPending() || $conversation->isAccepted()) {
                return;
            }

            if ($conversation->isRejected()) {
                $conversation->update([
                    'status' => Conversation::STATUS_PENDING,
                    'requested_by_id' => $authId,
                    'responded_at' => null,
                ]);

                broadcast(new ChatRequestUpdated($conversation));
                $this->handleChatRequestUpdated();
            }

            return;
        }

        $conversation = Conversation::query()->create([
            'user_one_id' => $userOneId,
            'user_two_id' => $userTwoId,
            'pair_key' => $pairKey,
            'requested_by_id' => $authId,
            'status' => Conversation::STATUS_PENDING,
        ]);

        broadcast(new ChatRequestUpdated($conversation));
        $this->handleChatRequestUpdated();
    }

    public function acceptRequest(int $conversationId): void
    {
        $conversation = Conversation::query()->findOrFail($conversationId);

        abort_unless($conversation->canBeRespondedBy($this->authUserId), 403);
        abort_if(Block::isBlockedBetween($conversation->user_one_id, $conversation->user_two_id), 403);

        $conversation->update([
            'status' => Conversation::STATUS_ACCEPTED,
            'responded_at' => now(),
        ]);

        broadcast(new ChatRequestUpdated($conversation));
        $this->activeConversationId = $conversation->id;
        $this->messagesLimit = 30;
        $this->markActiveConversationAsRead();
        $this->handleChatRequestUpdated();
        $this->dispatch('scroll-to-bottom');
    }

    public function rejectRequest(int $conversationId): void
    {
        $conversation = Conversation::query()->findOrFail($conversationId);

        abort_unless($conversation->canBeRespondedBy($this->authUserId), 403);
        abort_if(Block::isBlockedBetween($conversation->user_one_id, $conversation->user_two_id), 403);

        $conversation->update([
            'status' => Conversation::STATUS_REJECTED,
            'responded_at' => now(),
        ]);

        if ($this->activeConversationId === $conversation->id) {
            $this->activeConversationId = null;
        }

        broadcast(new ChatRequestUpdated($conversation));
        $this->handleChatRequestUpdated();
    }

    public function selectConversation(int $conversationId): void
    {
        $conversation = Conversation::query()->findOrFail($conversationId);

        abort_unless(
            $conversation->hasParticipant($this->authUserId) && $conversation->isAccepted(),
            403
        );
        abort_if(Block::isBlockedBetween($conversation->user_one_id, $conversation->user_two_id), 403);

        $this->activeConversationId = $conversation->id;
        $this->messagesLimit = 30;
        $this->markActiveConversationAsRead();
        unset($this->activeConversation, $this->messages, $this->hasOlderMessages);
        $this->dispatch('scroll-to-bottom');
    }

    public function sendMessage(): void
    {
        $rateLimitKey = 'send-message:'.$this->authUserId;
        if (RateLimiter::tooManyAttempts($rateLimitKey, 30)) {
            $seconds = RateLimiter::availableIn($rateLimitKey);
            $this->addError('messageBody', "You're sending messages too fast. Please wait {$seconds} seconds.");

            return;
        }
        RateLimiter::hit($rateLimitKey, 60);

        $this->validate([
            'messageBody' => ['required', 'string', 'max:2000'],
        ]);

        abort_unless($this->activeConversationId !== null, 403);

        $conversation = Conversation::query()->findOrFail($this->activeConversationId);

        abort_unless(
            $conversation->hasParticipant($this->authUserId) && $conversation->isAccepted(),
            403
        );
        abort_if(Block::isBlockedBetween($conversation->user_one_id, $conversation->user_two_id), 403);

        $message = Message::query()->create([
            'conversation_id' => $conversation->id,
            'sender_id' => $this->authUserId,
            'body' => trim($this->messageBody),
        ]);

        $conversation->update([
            'last_message_at' => now(),
        ]);

        broadcast(new MessageSent($message))->toOthers();

        $this->messageBody = '';
        unset($this->messages, $this->acceptedConversations, $this->activeConversation);
        $this->dispatch('scroll-to-bottom');
    }

    public function deleteMessage(int $messageId): void
    {
        $message = Message::query()->findOrFail($messageId);

        abort_unless($message->sender_id === $this->authUserId, 403);

        $conversationId = $message->conversation_id;
        $message->delete();

        broadcast(new MessageDeleted($conversationId, $messageId))->toOthers();

        unset($this->messages, $this->acceptedConversations, $this->activeConversation);
    }

    public function blockUser(int $targetUserId): void
    {
        $authId = $this->authUserId;

        if ($targetUserId === $authId) {
            return;
        }

        Block::query()->firstOrCreate([
            'blocker_id' => $authId,
            'blocked_id' => $targetUserId,
        ]);

        $pairKey = Conversation::pairKeyFor($authId, $targetUserId);
        $conversation = Conversation::query()->where('pair_key', $pairKey)->first();

        if ($conversation) {
            if ($conversation->isPending()) {
                $conversation->update([
                    'status' => Conversation::STATUS_REJECTED,
                    'responded_at' => now(),
                ]);
            }

            broadcast(new ChatRequestUpdated($conversation));

            if ($this->activeConversationId === $conversation->id) {
                $this->activeConversationId = null;
            }
        }

        $this->handleChatRequestUpdated();
    }

    public function unblockUser(int $targetUserId): void
    {
        Block::query()
            ->where('blocker_id', $this->authUserId)
            ->where('blocked_id', $targetUserId)
            ->delete();

        $this->handleChatRequestUpdated();
    }

    #[Computed]
    public function totalUnreadCount(): int
    {
        return (int) $this->acceptedConversations->sum(fn ($conv) => (int) ($conv->unread_count ?? 0));
    }

    #[Computed]
    public function searchResults(): Collection
    {
        $term = ltrim(trim($this->search), '@');

        if ($term === '') {
            return collect();
        }

        $users = User::query()
            ->whereKeyNot($this->authUserId)
            ->where('username', 'like', "%{$term}%")
            ->orderBy('username')
            ->limit(10)
            ->get(['id', 'name', 'username']);

        if ($users->isEmpty()) {
            return collect();
        }

        $pairKeys = $users->map(
            fn (User $user) => Conversation::pairKeyFor($this->authUserId, $user->id)
        );

        $conversationsByPair = Conversation::query()
            ->whereIn('pair_key', $pairKeys)
            ->get()
            ->keyBy('pair_key');

        return $users->map(function (User $user) use ($conversationsByPair) {
            $pairKey = Conversation::pairKeyFor($this->authUserId, $user->id);

            return (object) [
                'user' => $user,
                'conversation' => $conversationsByPair->get($pairKey),
            ];
        });
    }

    #[Computed]
    public function incomingRequests(): Collection
    {
        return Conversation::query()
            ->with(['userOne:id,username', 'userTwo:id,username'])
            ->where('status', Conversation::STATUS_PENDING)
            ->where('requested_by_id', '!=', $this->authUserId)
            ->where(function ($query) {
                $query->where('user_one_id', $this->authUserId)
                    ->orWhere('user_two_id', $this->authUserId);
            })
            ->latest('updated_at')
            ->get();
    }

    #[Computed]
    public function outgoingRequests(): Collection
    {
        return Conversation::query()
            ->with(['userOne:id,username', 'userTwo:id,username'])
            ->where('status', Conversation::STATUS_PENDING)
            ->where('requested_by_id', $this->authUserId)
            ->latest('updated_at')
            ->get();
    }

    #[Computed]
    public function acceptedConversations(): Collection
    {
        return Conversation::query()
            ->with(['userOne:id,username', 'userTwo:id,username'])
            ->withCount([
                'messages as unread_count' => fn ($query) => $query
                    ->where('sender_id', '!=', $this->authUserId)
                    ->whereNull('read_at'),
            ])
            ->where('status', Conversation::STATUS_ACCEPTED)
            ->where(function ($query) {
                $query->where('user_one_id', $this->authUserId)
                    ->orWhere('user_two_id', $this->authUserId);
            })
            ->orderByDesc('last_message_at')
            ->orderByDesc('updated_at')
            ->get();
    }

    #[Computed]
    public function activeConversation(): ?Conversation
    {
        if (! $this->activeConversationId) {
            return null;
        }

        return Conversation::query()
            ->with(['userOne:id,username', 'userTwo:id,username'])
            ->whereKey($this->activeConversationId)
            ->where('status', Conversation::STATUS_ACCEPTED)
            ->where(function ($query) {
                $query->where('user_one_id', $this->authUserId)
                    ->orWhere('user_two_id', $this->authUserId);
            })
            ->first();
    }

    #[Computed]
    public function messages(): Collection
    {
        if (! $this->activeConversation) {
            return collect();
        }

        return Message::query()
            ->with('sender:id,username')
            ->where('conversation_id', $this->activeConversation->id)
            ->orderByDesc('id')
            ->limit($this->messagesLimit)
            ->get()
            ->reverse()
            ->values();
    }

    #[Computed]
    public function hasOlderMessages(): bool
    {
        if (! $this->activeConversation) {
            return false;
        }

        return Message::query()
            ->where('conversation_id', $this->activeConversation->id)
            ->count() > $this->messagesLimit;
    }

    public function render()
    {
        return view('livewire.chat-workspace');
    }
}
