<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Log;

class RoleController extends Controller
{
    public function index()
    {
        $roles = Role::with('permissions')->get();

        return response()->json([
            'success' => true,
            'data' => $roles,
        ]);
    }

    public function store(Request $request)
    {
        // Log incoming request for debugging
        Log::info('Role creation request:', $request->all());

        try {
            $validated = $request->validate([
                'name' => 'required|string|max:255|unique:roles',
                'description' => 'nullable|string',
                'permission_ids' => 'nullable|array',
                'permission_ids.*' => 'exists:permissions,id',
            ]);

            // Create role with auto-generated slug AND auto-assigned admin dashboard
            $role = Role::create([
                'name' => $validated['name'],
                'slug' => Str::slug($validated['name']),
                'description' => $validated['description'] ?? null,
                'dashboard_route' => '/admin/dashboard',  // ← AUTO-ASSIGN to admin dashboard
            ]);

            // Attach permissions if provided
            if (!empty($validated['permission_ids'])) {
                $role->permissions()->sync($validated['permission_ids']);
            }

            // Reload with relationships
            $role->load('permissions');

            Log::info('Role created successfully:', [
                'role_id' => $role->id, 
                'slug' => $role->slug,
                'dashboard_route' => $role->dashboard_route
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Role created successfully',
                'data' => $role,
            ], 201);

        } catch (\Illuminate\Validation\ValidationException $e) {
            Log::error('Role creation validation failed:', $e->errors());
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);

        } catch (\Exception $e) {
            Log::error('Role creation failed:', [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to create role: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function show($id)
    {
        try {
            $role = Role::with('permissions')->findOrFail($id);

            return response()->json([
                'success' => true,
                'data' => $role,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Role not found',
            ], 404);
        }
    }

    public function update(Request $request, $id)
    {
        Log::info('Role update request:', ['id' => $id, 'data' => $request->all()]);

        try {
            $role = Role::findOrFail($id);

            $validated = $request->validate([
                'name' => 'required|string|max:255|unique:roles,name,' . $id,
                'description' => 'nullable|string',
                'permission_ids' => 'nullable|array',
                'permission_ids.*' => 'exists:permissions,id',
            ]);

            // Update role (slug auto-updates, dashboard_route stays the same)
            $role->update([
                'name' => $validated['name'],
                'slug' => Str::slug($validated['name']),
                'description' => $validated['description'] ?? $role->description,
                // dashboard_route is NOT changed on update (keeps existing route)
            ]);

            // Sync permissions
            if (isset($validated['permission_ids'])) {
                $role->permissions()->sync($validated['permission_ids']);
            }

            $role->load('permissions');

            Log::info('Role updated successfully:', ['role_id' => $role->id]);

            return response()->json([
                'success' => true,
                'message' => 'Role updated successfully',
                'data' => $role,
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            Log::error('Role update validation failed:', $e->errors());
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);

        } catch (\Exception $e) {
            Log::error('Role update failed:', [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to update role: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function destroy($id)
    {
        try {
            $role = Role::findOrFail($id);

            // Prevent deletion of system roles
            if (in_array($role->slug, ['admin', 'teacher', 'parent', 'student'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot delete default system roles',
                ], 403);
            }

            // Check if role has users
            $userCount = $role->users()->count();
            if ($userCount > 0) {
                return response()->json([
                    'success' => false,
                    'message' => "Cannot delete role. It is assigned to {$userCount} user(s).",
                ], 403);
            }

            $role->delete();

            Log::info('Role deleted successfully:', ['role_id' => $id]);

            return response()->json([
                'success' => true,
                'message' => 'Role deleted successfully',
            ]);

        } catch (\Exception $e) {
            Log::error('Role deletion failed:', [
                'message' => $e->getMessage(),
                'id' => $id
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete role: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function assignPermissions(Request $request, $id)
    {
        try {
            $role = Role::findOrFail($id);

            $validated = $request->validate([
                'permission_ids' => 'required|array',
                'permission_ids.*' => 'exists:permissions,id',
            ]);

            $role->permissions()->sync($validated['permission_ids']);
            $role->load('permissions');

            return response()->json([
                'success' => true,
                'message' => 'Permissions assigned successfully',
                'data' => $role,
            ]);

        } catch (\Exception $e) {
            Log::error('Permission assignment failed:', [
                'message' => $e->getMessage(),
                'role_id' => $id
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to assign permissions: ' . $e->getMessage(),
            ], 500);
        }
    }
}