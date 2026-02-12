<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use App\Helpers\ApiResponse;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        $request->validate([
            'name' => 'required|string',
            'email' => 'required|email|unique:users',
            'password' => 'required|min:6'
        ]);

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password)
        ]);

        return ApiResponse::success(
            'Register berhasil',
            $user,
            201
        );
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required'
        ]);

        if (! $token = Auth::guard('api')->attempt($credentials)) {
            return ApiResponse::error(
                'Email atau password salah',
                'INVALID_CREDENTIALS',
                401
            );
        }

        $user = Auth::guard('api')->user();

        return ApiResponse::success(
            'Login berhasil',
            [
                'user_id' => $user->id,
                'access_token' => $token,
                'token_type' => 'bearer',
                'expires_in' => auth('api')->factory()->getTTL() * 60
            ]
        );
    }

    public function me()
    {
        return ApiResponse::success(
            'Data user',
            auth('api')->user()
        );
    }

    public function update(Request $request, $id)
    {
        $request->validate([
            'name' => 'required|string'
        ]);

        $updated = User::query()
            ->where('id', $id)
            ->update([
                'name' => $request->name,
                'updated_at' => now()
            ]);

        if ($updated === 0) {
            return ApiResponse::error(
                'User tidak ditemukan atau tidak ada perubahan',
                'UPDATE_FAILED',
                404
            );
        }

        return ApiResponse::success(
            'Nama user berhasil diperbarui'
        );
    }

    public function destroy($id)
    {
        $deleted = User::query()
            ->where('id', $id)
            ->delete();

        if ($deleted === 0) {
            return ApiResponse::error(
                'User tidak ditemukan',
                'DELETE_FAILED',
                404
            );
        }

        return ApiResponse::success(
            'User berhasil dihapus'
        );
    }
}
