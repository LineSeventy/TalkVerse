<?php

use App\Events\ChatRequestUpdated;
use App\Events\MessageDeleted;
use App\Livewire\ChatWorkspace;
use App\Models\Block;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('allows a sender to delete their own message and forbids deleting others messages', function () {
    Event::fake([MessageDeleted::class]);

    $alice = User::factory()->create();
    $bob = User::factory()->create();

    $conversation = Conversation::query()->create([
        'user_one_id' => min($alice->id, $bob->id),
        'user_two_id' => max($alice->id, $bob->id),
        'pair_key' => Conversation::pairKeyFor($alice->id, $bob->id),
        'requested_by_id' => $alice->id,
        'status' => Conversation::STATUS_ACCEPTED,
    ]);

    $aliceMessage = Message::query()->create([
        'conversation_id' => $conversation->id,
        'sender_id' => $alice->id,
        'body' => 'Hello Bob',
    ]);

    $bobMessage = Message::query()->create([
        'conversation_id' => $conversation->id,
        'sender_id' => $bob->id,
        'body' => 'Hello Alice',
    ]);

    Livewire::actingAs($alice)
        ->test(ChatWorkspace::class)
        ->call('deleteMessage', $bobMessage->id)
        ->assertForbidden();

    expect(Message::query()->find($bobMessage->id))->not->toBeNull();

    Livewire::actingAs($alice)
        ->test(ChatWorkspace::class)
        ->call('deleteMessage', $aliceMessage->id)
        ->assertOk();

    expect(Message::query()->find($aliceMessage->id))->toBeNull();
    Event::assertDispatched(MessageDeleted::class);
});

it('prevents chat requests and messaging when a user is blocked', function () {
    Event::fake([ChatRequestUpdated::class]);

    $alice = User::factory()->create();
    $bob = User::factory()->create();

    $conversation = Conversation::query()->create([
        'user_one_id' => min($alice->id, $bob->id),
        'user_two_id' => max($alice->id, $bob->id),
        'pair_key' => Conversation::pairKeyFor($alice->id, $bob->id),
        'requested_by_id' => $alice->id,
        'status' => Conversation::STATUS_ACCEPTED,
    ]);

    Livewire::actingAs($alice)
        ->test(ChatWorkspace::class)
        ->set('activeConversationId', $conversation->id)
        ->call('blockUser', $bob->id)
        ->assertSet('activeConversationId', null);

    expect(Block::isBlockedBetween($alice->id, $bob->id))->toBeTrue();

    Livewire::actingAs($bob)
        ->test(ChatWorkspace::class)
        ->set('activeConversationId', $conversation->id)
        ->set('messageBody', 'Can you hear me?')
        ->call('sendMessage')
        ->assertForbidden();

    Livewire::actingAs($bob)
        ->test(ChatWorkspace::class)
        ->call('requestChat', $alice->id)
        ->assertHasErrors('rateLimit');
});
