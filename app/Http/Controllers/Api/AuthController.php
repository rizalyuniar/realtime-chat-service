<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use App\Helpers\ApiResponse;
use PragmaRX\Google2FA\Google2FA;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Cache;
use Illuminate\Http\JsonResponse;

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

        if ($user->has2FAEnabled()) {
            $tempToken = Str::random(40);
            Cache::put('2fa_token_' . $tempToken, $token, 600); // 10 menit

            return ApiResponse::success(
                'Verifikasi 2FA diperlukan',
                [
                    '2fa_required' => true, // tambah field ini
                    'temp_token' => $tempToken, // untuk verifikasi OTP
                ]
            );
        }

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

    public function setup2FA()
    {
        $user = Auth::guard('api')->user();
        $google2fa = app('pragmarx.google2fa');

        $secret = $google2fa->generateSecretKey();

        $user->google2fa_secret = $secret;
        $user->save();

        $qrCode = $google2fa->getQRCodeInline(
            config('app.name'),
            $user->email,
            $secret
        );

        return ApiResponse::success('2FA setup berhasil', [
            'qr_code' => $qrCode,
            'secret' => $secret,
        ]);
    }

    public function enable2FA(Request $request)
    {
        $request->validate(['otp' => 'required|string']);
        $user = Auth::guard('api')->user();
        $google2fa = app('pragmarx.google2fa');

        if ($google2fa->verifyKey($user->google2fa_secret, $request->otp)) {
            $user->google2fa_enabled = true;
            $user->save();
            return ApiResponse::success('2FA diaktifkan');
        }

        return ApiResponse::error('OTP salah', 'INVALID_OTP', 422);
    }

    public function disable2FA(Request $request): JsonResponse
    {
        $request->validate([
            'otp' => 'required|string|digits:6',
        ]);

        $user = Auth::guard('api')->user();

        if (! $user->has2FAEnabled()) {
            return ApiResponse::error(
                message: '2FA belum diaktifkan',
                code: '2FA_NOT_ENABLED',
                status: 400
            );
        }

        $google2fa = app('pragmarx.google2fa');

        if (! $google2fa->verifyKey($user->google2fa_secret, $request->otp)) {
            return ApiResponse::error(
                message: 'OTP salah',
                code: 'INVALID_OTP',
                status: 422
            );
        }

        $user->google2fa_secret = null;
        $user->google2fa_enabled = false;
        $user->save();

        return ApiResponse::success(
            message: '2FA berhasil dinonaktifkan',
            data: null
        );
    }

    public function verify2FA(Request $request)
    {
        $request->validate([
            'temp_token' => 'required|string',
            'otp' => 'required|string|digits:6',
        ]);

        $tempToken = $request->temp_token;
        $otp = $request->otp;

        $token = Cache::pull('2fa_token_' . $tempToken);

        if (! $token) {
            return ApiResponse::error('Token sementara invalid atau kadaluarsa', 'INVALID_TEMP_TOKEN', 422);
        }

        $user = Auth::guard('api')->setToken($token)->user();

        $google2fa = app('pragmarx.google2fa');

        if ($google2fa->verifyKey($user->google2fa_secret, $otp)) {
            return ApiResponse::success(
                '2FA terverifikasi, login berhasil',
                [
                    'user_id' => $user->id,
                    'access_token' => $token,
                    'token_type' => 'bearer',
                    'expires_in' => auth('api')->factory()->getTTL() * 60
                ]
            );
        }

        return ApiResponse::error('OTP salah', 'INVALID_OTP', 422);
    }
}
