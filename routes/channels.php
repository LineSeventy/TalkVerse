<?php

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
        && $model->isAccepted();
});

Broadcast::channel('presence.online', fn (User $user) => [
    'id' => $user->id,
    'username' => $user->username,
]);
