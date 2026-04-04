<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
   public function register(Request $request)
{
    $request->validate([
        'name' => 'required|string|max:255',
        'email' => 'required|string|email|max:255|unique:users',
        'password' => 'required|string|min:8|confirmed',
        'role_id' => 'required|exists:roles,id',
    ]);

    $user = User::create([
        'name' => $request->name,
        'email' => $request->email,
        'password' => Hash::make($request->password),
    ]);

    $user->roles()->attach($request->role_id);
    $token = $user->createToken('auth_token')->plainTextToken;

    // Get primary role's dashboard route
    $primaryRole = $user->roles()->first();
    $dashboardRoute = $primaryRole?->dashboard_route ?? '/admin/dashboard';

    return response()->json([
        'success' => true,
        'message' => 'User registered successfully',
        'data' => [
            'user' => $user->load('roles.permissions'),
            'token' => $token,
            'dashboard_route' => $dashboardRoute,  // ← ADD THIS
        ]
    ], 201);
}
    public function login(Request $request)
{
    $request->validate([
        'email' => 'required|email',
        'password' => 'required',
    ]);

    $user = User::where('email', $request->email)->first();

    if (!$user || !Hash::check($request->password, $user->password)) {
        throw ValidationException::withMessages([
            'email' => ['The provided credentials are incorrect.'],
        ]);
    }

    if (!$user->is_active) {
        return response()->json([
            'success' => false,
            'message' => 'Your account has been deactivated.',
        ], 403);
    }

    $user->updateLastLogin();
    $token = $user->createToken('auth_token')->plainTextToken;

    // Get primary role's dashboard route
    $primaryRole = $user->roles()->first();
    $dashboardRoute = $primaryRole?->dashboard_route ?? '/admin/dashboard';

    return response()->json([
        'success' => true,
        'message' => 'Login successful',
        'data' => [
            'user' => $user->load('roles.permissions'),
            'token' => $token,
            'dashboard_route' => $dashboardRoute,  // ← ADD THIS
        ]
    ]);
}
    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'success' => true,
            'message' => 'Logged out successfully',
        ]);
    }

    public function me(Request $request)
    {
        return response()->json([
            'success' => true,
            'data' => $request->user()->load('roles.permissions'),
        ]);
    }

    public function refresh(Request $request)
    {
        $user = $request->user();
        $user->currentAccessToken()->delete();
        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => 'Token refreshed successfully',
            'data' => [
                'token' => $token,
            ]
        ]);
    }
}