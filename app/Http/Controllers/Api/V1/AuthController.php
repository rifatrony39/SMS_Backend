<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\School;
use App\Models\Teacher;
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

        if (! $user) {
            return $this->error('Email not found. No account exists with this email.', 401, null, 'EMAIL_NOT_FOUND');
        }

        if (! Hash::check($validated['password'], $user->password)) {
            return $this->error('Password does not match. Please check your password.', 401, null, 'INVALID_PASSWORD');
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

    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'avatarUrl' => ['nullable', 'string', 'max:500'],
            'avatar' => ['nullable', 'image', 'max:2048'],
        ]);

        $avatarUrl = array_key_exists('avatarUrl', $validated) ? $validated['avatarUrl'] : $user->avatar_url;
        if ($request->hasFile('avatar')) {
            $path = $request->file('avatar')->store('avatars', 'public');
            $avatarUrl = url('storage/'.$path);
        }

        $user->update([
            'name' => $validated['name'],
            'phone' => $validated['phone'] ?? $user->phone,
            'avatar_url' => $avatarUrl,
        ]);

        $teacher = Teacher::where('user_id', $user->id)->orWhere('email', $user->email)->first();
        if ($teacher) {
            $teacher->update([
                'name' => $validated['name'],
                'phone' => $validated['phone'] ?? $teacher->phone,
                'photo_url' => $avatarUrl ?? $teacher->photo_url,
            ]);
        }

        return $this->success(
            (new UserResource($user->fresh()))->resolve(),
            'Profile updated successfully'
        );
    }

    public function updatePassword(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'currentPassword' => ['required', 'string'],
            'newPassword' => ['required', 'string', 'min:8'],
            'confirmPassword' => ['required', 'same:newPassword'],
        ]);

        if (! Hash::check($validated['currentPassword'], $user->password)) {
            return $this->error('Current password is incorrect.', 422, [
                'currentPassword' => ['The provided current password does not match our records.'],
            ], 'INVALID_CURRENT_PASSWORD');
        }

        $user->update([
            'password' => $validated['newPassword'],
        ]);

        return $this->success(null, 'Password updated successfully');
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
