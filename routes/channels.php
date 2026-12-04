<?php

use App\Models\Block;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('users.{id}', function (User $user, int $id) {
    return $user->id === $id;
});

Broadcast::channel('conversations.{conversation}', function (User $user, int $conversation) {
    $model = Conversation::query()->find($conversation);

    return $model !== null
        && $model->hasParticipant($user->id)
        && $model->isAccepted()
        && ! Block::isBlockedBetween($model->user_one_id, $model->user_two_id);
});

Broadcast::channel('presence.online', fn (User $user) => [
    'id' => $user->id,
    'username' => $user->username,
]);
