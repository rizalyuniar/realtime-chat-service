<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ChatController;
use Illuminate\Support\Facades\Route;
use App\Events\MessageSent;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Support\Facades\Broadcast;

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

Broadcast::routes([
    'middleware' => ['auth.jwt']
]);

Route::post('/2fa/verify', [AuthController::class, 'verify2FA']);

Route::middleware('auth.jwt')->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::post('/chat/send', [ChatController::class, 'sendMessage']);
    Route::get('/chat/{conversationId}', [ChatController::class, 'getMessages']);
    Route::get('/conversations', [ChatController::class, 'getConversations']);

    Route::post('/2fa/setup', [AuthController::class, 'setup2FA']);
    Route::post('/2fa/enable', [AuthController::class, 'enable2FA']);
    Route::post('/2fa/disable', [AuthController::class, 'disable2FA']);
});
