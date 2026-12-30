<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Users are switched off rather than deleted, because their sales keep their name. */
class UserController extends Controller
{
    public function index()
    {
        return ['data' => User::orderBy('name')->get()];
    }

    public function store(Request $request)
    {
        $user = User::create($this->input($request));
        ActivityLog::record('user.created', "Added {$user->name} as {$user->role}", $user);

        return response()->json(['data' => $user], 201);
    }

    public function update(Request $request, User $user)
    {
        $data = array_filter($this->input($request, $user), fn ($v) => $v !== null);
        $losesAdmin = $user->role === 'admin' && ($data['role'] !== 'admin' || ($data['is_active'] ?? true) === false);
        if ($losesAdmin && User::where('role', 'admin')->where('is_active', true)->whereKeyNot($user->id)->doesntExist()) {
            throw ValidationException::withMessages(['role' => 'This is the only active admin.']);
        }
        $user->update($data);
        if (isset($data['password']) || ! $user->is_active) {
            $user->tokens()->when($user->is($request->user()), fn ($q) => $q->whereKeyNot($request->user()->currentAccessToken()->getKey()))->delete();
        }
        ActivityLog::record('user.updated', "Updated {$user->name} ({$user->role}".($user->is_active ? '' : ', switched off').')', $user);

        return ['data' => $user];
    }

    public function activity(Request $request)
    {
        $filter = $request->validate(['user_id' => 'nullable|integer', 'search' => 'nullable|string|max:100']);

        return ActivityLog::with('user:id,name')
            ->when($filter['user_id'] ?? null, fn ($q, $v) => $q->where('user_id', $v))
            ->when($filter['search'] ?? null, fn ($q, $v) => $q->where('description', 'like', "%$v%"))
            ->orderByDesc('id')->paginate(50);
    }

    private function input(Request $request, ?User $user = null): array
    {
        return $request->validate([
            'name' => 'required|string|max:100',
            'username' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9._-]+$/', Rule::unique('users')->ignore($user)],
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:8', 'max:200'],
            'role' => ['required', Rule::in(array_keys(config('permissions.roles')))],
            'is_active' => 'boolean',
        ]);
    }
}
