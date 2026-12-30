<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $data = $request->validate([
            'username' => 'required|string|max:100',
            'password' => 'required|string|max:200',
            'device_name' => 'nullable|string|max:100',
        ]);
        $user = User::where('username', $data['username'])->first();
        // Always run one hash check so response time does not reveal which usernames exist.
        $valid = Hash::check($data['password'], $user->password ?? '$2y$12$rscgrL6UL/Fipqc13JTLv.Uumfnp.qFM0QqNq/CQBoCnoFa4TMJnG');
        if (! $user || ! $valid || ! $user->is_active) {
            throw ValidationException::withMessages(['username' => 'The username or password is not correct.']);
        }

        $user->update(['last_login_at' => now()]);
        ActivityLog::record('user.login', "{$user->name} signed in", $user, $user);

        return ['token' => $user->createToken($data['device_name'] ?? 'web')->plainTextToken, 'user' => $this->profile($user)];
    }

    public function me(Request $request)
    {
        return ['user' => $this->profile($request->user())];
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }

    public function password(Request $request)
    {
        $data = $request->validate(['current_password' => 'required|current_password:sanctum', 'password' => 'required|string|min:8|max:200|confirmed']);
        $user = $request->user();
        $user->update(['password' => $data['password']]);
        $user->tokens()->whereKeyNot($user->currentAccessToken()->getKey())->delete();
        ActivityLog::record('user.password', "{$user->name} changed their password", $user);

        return response()->noContent();
    }

    private function profile(User $user): array
    {
        return $user->only('id', 'name', 'username', 'role') + ['abilities' => $user->abilities()];
    }
}
