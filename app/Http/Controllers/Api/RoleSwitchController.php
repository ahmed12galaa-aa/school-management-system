<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class RoleSwitchController extends Controller
{
    public function getAvailableRoles()
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();
        $roles = $user->roles()->with('permissions')->get();

        return response()->json([
            'success' => true,
            'data' => $roles,
            'current_role' => session('active_role'),
        ]);
    }

    public function switchRole(Request $request)
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();
        $roleId = $request->validate(['role_id' => 'required|exists:roles,id'])['role_id'];

        // Verify user has this role
        if (!$user->roles()->where('roles.id', $roleId)->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'You do not have this role',
            ], 403);
        }

        $role = $user->roles()->where('roles.id', $roleId)->with('permissions')->first();

        // Store active role in session
        session(['active_role' => $role->id]);

        return response()->json([
            'success' => true,
            'message' => 'Role switched successfully',
            'data' => [
                'user' => $user,
                'active_role' => $role,
            ],
        ]);
    }

    public function getCurrentRole()
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();
        $activeRoleId = session('active_role') ?? $user->roles()->first()?->id;

        if (!$activeRoleId) {
            return response()->json([
                'success' => false,
                'message' => 'No role assigned',
            ], 404);
        }

        $role = $user->roles()->where('roles.id', $activeRoleId)->with('permissions')->first();

        return response()->json([
            'success' => true,
            'data' => $role,
        ]);
    }
}
