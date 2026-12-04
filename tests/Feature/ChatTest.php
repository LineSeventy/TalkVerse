<?php

use App\Events\ChatRequestUpdated;
use App\Events\MessageSent;
use App\Events\MessagesRead;
use App\Livewire\ChatWorkspace;
use App\Livewire\ProfileSettings;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('excludes self from username search and finds matching users', function () {
    $alice = User::factory()->create(['username' => 'alice_dev']);
    $bob = User::factory()->create(['username' => 'alice_bob']);
    User::factory()->create(['username' => 'charlie']);

    Livewire::actingAs($alice)
        ->test(ChatWorkspace::class)
        ->set('search', 'alice')
        ->assertSee('@alice_bob')
        ->assertDontSee('@alice_dev')
        ->assertDontSee('@charlie');
});

it('creates an empty pending chat request and prevents duplicates', function () {
    Event::fake([ChatRequestUpdated::class]);

    $alice = User::factory()->create(['username' => 'alice']);
    $bob = User::factory()->create(['username' => 'bob']);

    Livewire::actingAs($alice)
        ->test(ChatWorkspace::class)
        ->call('requestChat', $bob->id)
        ->call('requestChat', $bob->id);

    expect(Conversation::query()->count())->toBe(1);

    $conversation = Conversation::query()->first();
    expect($conversation->user_one_id)->toBe(min($alice->id, $bob->id))
        ->and($conversation->user_two_id)->toBe(max($alice->id, $bob->id))
        ->and($conversation->pair_key)->toBe(Conversation::pairKeyFor($alice->id, $bob->id))
        ->and($conversation->requested_by_id)->toBe($alice->id)
        ->and($conversation->status)->toBe(Conversation::STATUS_PENDING)
        ->and($conversation->messages()->count())->toBe(0);

    Event::assertDispatchedTimes(ChatRequestUpdated::class, 1);
});

it('prevents requester from self-accepting or self-rejecting a pending request', function () {
    Event::fake([ChatRequestUpdated::class]);

    $alice = User::factory()->create();
    $bob = User::factory()->create();

    $conversation = Conversation::query()->create([
        'user_one_id' => min($alice->id, $bob->id),
        'user_two_id' => max($alice->id, $bob->id),
        'pair_key' => Conversation::pairKeyFor($alice->id, $bob->id),
        'requested_by_id' => $alice->id,
        'status' => Conversation::STATUS_PENDING,
    ]);

    Livewire::actingAs($alice)
        ->test(ChatWorkspace::class)
        ->call('acceptRequest', $conversation->id)
        ->assertForbidden();

    Livewire::actingAs($alice)
        ->test(ChatWorkspace::class)
        ->call('rejectRequest', $conversation->id)
        ->assertForbidden();
});

it('allows recipient to reject and later re-request resets to pending with new requester', function () {
    Event::fake([ChatRequestUpdated::class, MessageSent::class]);

    $alice = User::factory()->create();
    $bob = User::factory()->create();

    $conversation = Conversation::query()->create([
        'user_one_id' => min($alice->id, $bob->id),
        'user_two_id' => max($alice->id, $bob->id),
        'pair_key' => Conversation::pairKeyFor($alice->id, $bob->id),
        'requested_by_id' => $alice->id,
        'status' => Conversation::STATUS_PENDING,
    ]);

    Livewire::actingAs($bob)
        ->test(ChatWorkspace::class)
        ->call('rejectRequest', $conversation->id);

    $conversation->refresh();
    expect($conversation->status)->toBe(Conversation::STATUS_REJECTED)
        ->and($conversation->responded_at)->not->toBeNull();

    // Messaging is denied on rejected conversation
    Livewire::actingAs($bob)
        ->test(ChatWorkspace::class)
        ->set('activeConversationId', $conversation->id)
        ->set('messageBody', 'Hello?')
        ->call('sendMessage')
        ->assertForbidden();

    // Bob re-requests later
    Livewire::actingAs($bob)
        ->test(ChatWorkspace::class)
        ->call('requestChat', $alice->id);

    $conversation->refresh();
    expect(Conversation::query()->count())->toBe(1)
        ->and($conversation->status)->toBe(Conversation::STATUS_PENDING)
        ->and($conversation->requested_by_id)->toBe($bob->id)
        ->and($conversation->responded_at)->toBeNull();
});

it('persists message and dispatches MessageSent for accepted conversation', function () {
    Event::fake([MessageSent::class]);

    $alice = User::factory()->create();
    $bob = User::factory()->create();

    $conversation = Conversation::query()->create([
        'user_one_id' => min($alice->id, $bob->id),
        'user_two_id' => max($alice->id, $bob->id),
        'pair_key' => Conversation::pairKeyFor($alice->id, $bob->id),
        'requested_by_id' => $alice->id,
        'status' => Conversation::STATUS_ACCEPTED,
        'responded_at' => now(),
    ]);

    Livewire::actingAs($alice)
        ->test(ChatWorkspace::class)
        ->call('selectConversation', $conversation->id)
        ->set('messageBody', 'Hello Bob!')
        ->call('sendMessage')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('messages', [
        'conversation_id' => $conversation->id,
        'sender_id' => $alice->id,
        'body' => 'Hello Bob!',
    ]);

    Event::assertDispatched(MessageSent::class, function (MessageSent $event) use ($conversation) {
        return $event->message->conversation_id === $conversation->id
            && $event->message->body === 'Hello Bob!';
    });
});

it('denies sending messages to pending or non-participant conversations', function () {
    Event::fake([MessageSent::class]);

    $alice = User::factory()->create();
    $bob = User::factory()->create();
    $outsider = User::factory()->create();

    $pendingConversation = Conversation::query()->create([
        'user_one_id' => min($alice->id, $bob->id),
        'user_two_id' => max($alice->id, $bob->id),
        'pair_key' => Conversation::pairKeyFor($alice->id, $bob->id),
        'requested_by_id' => $alice->id,
        'status' => Conversation::STATUS_PENDING,
    ]);

    Livewire::actingAs($alice)
        ->test(ChatWorkspace::class)
        ->set('activeConversationId', $pendingConversation->id)
        ->set('messageBody', 'Should fail')
        ->call('sendMessage')
        ->assertForbidden();

    $acceptedConversation = Conversation::query()->create([
        'user_one_id' => min($alice->id, $outsider->id),
        'user_two_id' => max($alice->id, $outsider->id),
        'pair_key' => Conversation::pairKeyFor($alice->id, $outsider->id),
        'requested_by_id' => $alice->id,
        'status' => Conversation::STATUS_ACCEPTED,
        'responded_at' => now(),
    ]);

    Livewire::actingAs($bob)
        ->test(ChatWorkspace::class)
        ->set('activeConversationId', $acceptedConversation->id)
        ->set('messageBody', 'Outsider!')
        ->call('sendMessage')
        ->assertForbidden();

    Event::assertNotDispatched(MessageSent::class);
});

it('authorizes users.{id} and conversations.{conversation} channels properly', function () {
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'test-key',
        'broadcasting.connections.reverb.secret' => 'test-secret',
        'broadcasting.connections.reverb.app_id' => '123456',
    ]);
    Broadcast::forgetDrivers();

    $alice = User::factory()->create();
    $bob = User::factory()->create();
    $outsider = User::factory()->create();

    $accepted = Conversation::query()->create([
        'user_one_id' => min($alice->id, $bob->id),
        'user_two_id' => max($alice->id, $bob->id),
        'pair_key' => Conversation::pairKeyFor($alice->id, $bob->id),
        'requested_by_id' => $alice->id,
        'status' => Conversation::STATUS_ACCEPTED,
        'responded_at' => now(),
    ]);

    $pending = Conversation::query()->create([
        'user_one_id' => min($alice->id, $outsider->id),
        'user_two_id' => max($alice->id, $outsider->id),
        'pair_key' => Conversation::pairKeyFor($alice->id, $outsider->id),
        'requested_by_id' => $alice->id,
        'status' => Conversation::STATUS_PENDING,
    ]);

    // users.{id}
    $this->actingAs($alice)
        ->post('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-users.'.$alice->id,
        ])
        ->assertOk();

    $this->actingAs($alice)
        ->post('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-users.'.$bob->id,
        ])
        ->assertForbidden();

    // conversations.{conversation}: accepted participant -> 200
    $this->actingAs($alice)
        ->post('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-conversations.'.$accepted->id,
        ])
        ->assertOk();

    // conversations.{conversation}: outsider -> 403
    $this->actingAs($outsider)
        ->post('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-conversations.'.$accepted->id,
        ])
        ->assertForbidden();

    // conversations.{conversation}: pending -> 403
    $this->actingAs($alice)
        ->post('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-conversations.'.$pending->id,
        ])
        ->assertForbidden();
});

it('calculates unread count excluding own messages and marks messages read on open and receive', function () {
    Event::fake([MessagesRead::class]);

    $alice = User::factory()->create(['username' => 'alice_read']);
    $bob = User::factory()->create(['username' => 'bob_read']);

    $conversation = Conversation::query()->create([
        'user_one_id' => min($alice->id, $bob->id),
        'user_two_id' => max($alice->id, $bob->id),
        'pair_key' => Conversation::pairKeyFor($alice->id, $bob->id),
        'requested_by_id' => $alice->id,
        'status' => Conversation::STATUS_ACCEPTED,
    ]);

    // Alice sent 1 message, Bob sent 2 unread messages
    Message::query()->create([
        'conversation_id' => $conversation->id,
        'sender_id' => $alice->id,
        'body' => 'Hi Bob',
    ]);
    Message::query()->create([
        'conversation_id' => $conversation->id,
        'sender_id' => $bob->id,
        'body' => 'Hey Alice',
    ]);
    Message::query()->create([
        'conversation_id' => $conversation->id,
        'sender_id' => $bob->id,
        'body' => 'How are you?',
    ]);

    $component = Livewire::actingAs($alice)->test(ChatWorkspace::class);
    $accepted = $component->instance()->acceptedConversations();
    expect($accepted->first()->unread_count)->toBe(2);

    // Selecting conversation marks Bob's messages as read and dispatches MessagesRead
    $component->call('selectConversation', $conversation->id);

    expect(Message::query()->where('conversation_id', $conversation->id)->where('sender_id', $bob->id)->whereNull('read_at')->count())->toBe(0);
    Event::assertDispatched(MessagesRead::class);

    // Receiving a new message while active marks it read too
    Message::query()->create([
        'conversation_id' => $conversation->id,
        'sender_id' => $bob->id,
        'body' => 'Ping again',
    ]);
    $component->call('handleMessageSent');

    expect(Message::query()->where('conversation_id', $conversation->id)->where('sender_id', $bob->id)->whereNull('read_at')->count())->toBe(0);
});

it('authorizes presence.online channel for authenticated users', function () {
    $user = User::factory()->create(['username' => 'presence_user']);

    $this->actingAs($user)
        ->post('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'presence-presence.online',
        ])
        ->assertOk();
});

it('paginates messages and loads older messages on demand', function () {
    $alice = User::factory()->create();
    $bob = User::factory()->create();

    $conversation = Conversation::query()->create([
        'user_one_id' => min($alice->id, $bob->id),
        'user_two_id' => max($alice->id, $bob->id),
        'pair_key' => Conversation::pairKeyFor($alice->id, $bob->id),
        'requested_by_id' => $alice->id,
        'status' => Conversation::STATUS_ACCEPTED,
    ]);

    for ($i = 1; $i <= 35; $i++) {
        Message::query()->create([
            'conversation_id' => $conversation->id,
            'sender_id' => $alice->id,
            'body' => "Message {$i}",
        ]);
    }

    $component = Livewire::actingAs($alice)
        ->test(ChatWorkspace::class)
        ->call('selectConversation', $conversation->id);

    $component->assertDontSee('<div>Message 1</div>', false)
        ->assertSee('<div>Message 35</div>', false)
        ->assertSee('Load older messages')
        ->call('loadOlderMessages')
        ->assertSee('<div>Message 1</div>', false)
        ->assertDontSee('Load older messages');
});

it('rate limits burst spam on sendMessage and requestChat', function () {
    Event::fake([MessageSent::class, ChatRequestUpdated::class]);

    $alice = User::factory()->create();
    $bob = User::factory()->create();

    $conversation = Conversation::query()->create([
        'user_one_id' => min($alice->id, $bob->id),
        'user_two_id' => max($alice->id, $bob->id),
        'pair_key' => Conversation::pairKeyFor($alice->id, $bob->id),
        'requested_by_id' => $alice->id,
        'status' => Conversation::STATUS_ACCEPTED,
    ]);

    $component = Livewire::actingAs($alice)
        ->test(ChatWorkspace::class)
        ->call('selectConversation', $conversation->id);

    for ($i = 0; $i < 30; $i++) {
        $component->set('messageBody', "Msg {$i}")->call('sendMessage');
    }

    $component->set('messageBody', 'One too many')
        ->call('sendMessage')
        ->assertHasErrors(['messageBody']);

    for ($i = 0; $i < 10; $i++) {
        $target = User::factory()->create();
        $component->call('requestChat', $target->id);
    }

    $extraTarget = User::factory()->create();
    $component->call('requestChat', $extraTarget->id)
        ->assertHasErrors(['rateLimit']);
});

it('allows authenticated users to update profile information and password', function () {
    $user = User::factory()->create([
        'name' => 'Old Name',
        'email' => 'old@example.com',
        'username' => 'immutable_user',
    ]);

    $this->actingAs($user)
        ->get('/settings/profile')
        ->assertOk()
        ->assertSee('immutable_user');

    Livewire::actingAs($user)
        ->test(ProfileSettings::class)
        ->set('name', 'New Name')
        ->set('email', 'new@example.com')
        ->call('updateProfile')
        ->assertHasNoErrors();

    expect($user->fresh()->name)->toBe('New Name')
        ->and($user->fresh()->email)->toBe('new@example.com');

    Livewire::actingAs($user)
        ->test(ProfileSettings::class)
        ->set('current_password', 'password')
        ->set('password', 'new-secret-password')
        ->set('password_confirmation', 'new-secret-password')
        ->call('updatePassword')
        ->assertHasNoErrors();

    expect(Hash::check('new-secret-password', $user->fresh()->password))->toBeTrue();
});
