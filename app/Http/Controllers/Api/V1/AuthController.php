<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\School;
use App\Models\User;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    use ApiResponse;

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'schoolCode' => ['nullable', 'string'],
            'remember' => ['nullable', 'boolean'],
        ]);

        $user = User::where('email', $validated['email'])->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            return $this->error('Invalid credentials.', 401, null, 'INVALID_CREDENTIALS');
        }

        if (! $user->is_active) {
            return $this->error('Your account has been deactivated.', 403, null, 'ACCOUNT_INACTIVE');
        }

        if (! empty($validated['schoolCode'])) {
            $school = School::where('code', $validated['schoolCode'])->first();
            if (! $school || ($user->school_id && $user->school_id !== $school->id)) {
                return $this->error('User does not belong to the specified school.', 403, null, 'SCHOOL_MISMATCH');
            }
        }

        $token = $user->createToken('api-token')->plainTextToken;

        return $this->success([
            'user' => (new UserResource($user))->resolve(),
            'token' => $token,
            'tokenType' => 'Bearer',
            'expiresIn' => 60 * 24 * 7,
        ], 'Login successful');
    }

    public function me(Request $request): JsonResponse
    {
        return $this->success(
            (new UserResource($request->user()))->resolve(),
            'Authenticated user retrieved'
        );
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()?->currentAccessToken()?->delete();

        return $this->success(null, 'Logged out successfully');
    }

    public function refresh(Request $request): JsonResponse
    {
        $user = $request->user();
        $user->currentAccessToken()?->delete();
        $token = $user->createToken('api-token')->plainTextToken;

        return $this->success([
            'user' => (new UserResource($user))->resolve(),
            'token' => $token,
            'tokenType' => 'Bearer',
            'expiresIn' => 60 * 24 * 7,
        ], 'Token refreshed');
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $request->validate(['email' => ['required', 'email']]);

        return $this->success(null, 'If an account exists for this email, password reset instructions have been sent.');
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'token' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user = User::where('email', $validated['email'])->first();
        if (! $user) {
            return $this->error('User not found.', 404, null, 'NOT_FOUND');
        }

        $user->update(['password' => $validated['password']]);

        return $this->success(null, 'Password has been reset successfully.');
    }
}
