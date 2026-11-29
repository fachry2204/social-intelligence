<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $credentials = $request->validate(['username' => 'required|string|max:50|regex:/^[a-zA-Z0-9_.-]+$/', 'password' => 'required|string']);
        $credentials['username'] = strtolower($credentials['username']);
        if (! Auth::attempt($credentials)) {
            throw ValidationException::withMessages(['username' => 'Username atau kata sandi tidak sesuai.']);
        }
        $request->session()->regenerate();
        AuditLog::create(['user_id' => $request->user()->id, 'event' => 'auth.login']);

        return $this->user($request);
    }

    public function register(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|max:100', 'username' => 'required|string|min:3|max:50|regex:/^[a-z0-9_.-]+$/|unique:users', 'email' => 'required|email|max:255|unique:users', 'password' => ['required', 'confirmed', Password::min(12)->mixedCase()->numbers()]]);
        $user = User::create($data);
        $user->role()->associate(Role::firstOrCreate(['name' => 'analyst']));
        $user->retention_days = config('intelligence.retention_days');
        $user->save();
        Auth::login($user);
        $request->session()->regenerate();
        AuditLog::create(['user_id' => $user->id, 'event' => 'auth.register']);

        return response()->json($user->refresh()->load('role'), 201);
    }

    public function user(Request $request)
    {
        return response()->json($request->user()->load('role'));
    }

    public function logout(Request $request)
    {
        AuditLog::create(['user_id' => $request->user()->id, 'event' => 'auth.logout']);
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }

    public function settings(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|max:100', 'retention_days' => 'required|integer|min:7|max:365', 'current_password' => 'required_with:password|current_password', 'password' => ['nullable', 'confirmed', Password::min(12)->mixedCase()->numbers()]]);
        $user = $request->user();
        $user->name = $data['name'];
        $user->retention_days = $data['retention_days'];
        if (! empty($data['password'])) {
            $user->password = $data['password'];
        }
        $user->save();
        AuditLog::create(['user_id' => $user->id, 'event' => 'settings.updated', 'metadata' => ['password_changed' => ! empty($data['password'])]]);

        return $this->user($request);
    }
}
