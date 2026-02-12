<?php

use App\Models\Conversation;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('conversation.{id}', function ($user, $id) {

    return true;

    // atau kalau mau aman:
    // return (int) $user->id === ...;
});
