<?php

namespace App\Http\Controllers\Api;

use App\Events\MessageSent;
use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class ChatController extends Controller
{
    /**
     * Kirim pesan ke user lain (private chat 1-1)
     */
    public function sendMessage(Request $request): JsonResponse
    {
        try {
            $request->validate([
                'receiver_id' => ['required', 'integer', 'exists:users,id'],
                'message'     => ['required', 'string', 'max:2000', 'min:1'],
            ]);

            // Ambil ID pengirim (pengguna yang sedang login)
            $senderId = Auth::id();  // atau Auth::user()->id
            if (! $senderId) {
                return ApiResponse::error(
                    message: 'Pengguna tidak terautentikasi',
                    code: 'UNAUTHENTICATED',
                    status: 401
                );
            }

            $receiverId = $request->input('receiver_id');

            // Ambil atau buat conversation private antara kedua user
            $conversation = Conversation::getOrCreatePrivate($senderId, $receiverId);

            // Simpan pesan ke database
            $message = Message::create([
                'conversation_id' => $conversation->id,
                'user_id'         => $senderId,
                'message'         => $request->input('message'),
            ]);

            // Load relasi user (pengirim) untuk response yang lebih lengkap
            $message->load('user:id,name');

            // Broadcast event ke channel conversation terkait
            broadcast(new MessageSent($message))->toOthers();

            return ApiResponse::success(
                message: 'Pesan berhasil dikirim',
                data: [
                    'message'         => $message,
                    'conversation_id' => $conversation->id,
                ]
            );

        } catch (ValidationException $e) {
            return ApiResponse::error(
                message: 'Validasi gagal',
                code: 'VALIDATION_ERROR',
                status: 422,
                data: $e->errors()
            );
        } catch (\Exception $e) {
            // \Log::error('Error sending message: ' . $e->getMessage());
            return ApiResponse::error(
                message: 'Gagal mengirim pesan: ' . $e->getMessage(),
                code: 'SERVER_ERROR',
                status: 500
            );
        }
    }

    public function getMessages($conversationId): JsonResponse
    {
        $conversationId = (int) $conversationId;

        if ($conversationId <= 0) {
            return ApiResponse::error(
                message: 'Invalid conversation ID',
                code: 'INVALID_ID',
                status: 400
            );
        }

        try {
            $user = Auth::user();

            if (! $user) {
                return ApiResponse::error(
                    message: 'Pengguna tidak terautentikasi',
                    code: 'UNAUTHENTICATED',
                    status: 401
                );
            }

            $conversation = Conversation::findOrFail($conversationId);

            if (! $conversation->hasUser($user->id)) {
                return ApiResponse::error(
                    message: 'Anda tidak memiliki akses ke conversation ini',
                    code: 'FORBIDDEN',
                    status: 403
                );
            }

            $messages = $conversation->messages()
                ->with('user:id,name')
                ->whereNull('deleted_at')
                ->latest()
                ->take(50)
                ->get()
                ->reverse(); // urut dari lama ke baru

            return ApiResponse::success(
                message: 'Pesan berhasil dimuat',
                data: [
                    'conversation' => $conversation->only(['id', 'type', 'name']),
                    'messages' => $messages,
                ]
            );

        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return ApiResponse::error(
                message: 'Conversation tidak ditemukan',
                code: 'NOT_FOUND',
                status: 404
            );
        } catch (\Exception $e) {
            return ApiResponse::error(
                message: 'Gagal memuat pesan: ' . $e->getMessage(),
                code: 'SERVER_ERROR',
                status: 500
            );
        }
    }

    /**
     * Ambil daftar semua conversation milik user yang login
     */
    public function getConversations(): JsonResponse
    {
        try {
            $user = Auth::user();
            if (! $user) {
                return ApiResponse::error(
                    message: 'Pengguna tidak terautentikasi',
                    code: 'UNAUTHENTICATED',
                    status: 401
                );
            }

            $conversations = $user->conversations()
                ->with([
                    'users' => function ($q) use ($user) {
                        $q->where('user_id', '!=', $user->id)
                          ->select('id', 'name');
                    },
                    'messages' => fn($q) => $q->latest()->take(1)
                ])
                ->withCount('messages')
                ->latest('updated_at')
                ->get();

            return ApiResponse::success(
                message: 'Daftar conversation berhasil dimuat',
                data: $conversations
            );

        } catch (\Exception $e) {
            return ApiResponse::error(
                message: 'Gagal memuat daftar conversation: ' . $e->getMessage(),
                code: 'SERVER_ERROR',
                status: 500
            );
        }
    }
}
