<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Auth;

class UserController extends Controller
{
    /**
     * Get all users with their roles
     */
    public function index(Request $request)
{
    try {
        $perPage = $request->input('per_page', 20);
        $perPage = min($perPage, 100);

        $query = User::with(['roles.permissions']);

        // Search filter
        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%");
            });
        }

        // Role filter
        if ($request->has('role')) {
            $query->whereHas('roles', function($q) use ($request) {
                $q->where('slug', $request->role);
            });
        }

        // Status filter
        if ($request->has('is_active')) {
            $query->where('is_active', $request->is_active);
        }

        $users = $query->orderBy('created_at', 'desc')->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => $users->items(),
            'pagination' => [
                'current_page' => $users->currentPage(),
                'last_page' => $users->lastPage(),
                'per_page' => $users->perPage(),
                'total' => $users->total(),
                'from' => $users->firstItem(),
                'to' => $users->lastItem(),
            ],
        ]);
    } catch (\Exception $e) {
        Log::error('Get users error:', ['error' => $e->getMessage()]);
        return response()->json([
            'success' => false,
            'message' => 'Failed to fetch users',
        ], 500);
    }
}
    /**
     * Get single user details
     */
    public function show($id)
    {
        try {
            $user = User::with(['roles.permissions', 'children', 'parents'])->findOrFail($id);

            return response()->json([
                'success' => true,
                'data' => $user,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'User not found',
            ], 404);
        }
    }

    /**
     * Create new user
     */
    public function store(Request $request)
    {
        try {
            $validated = $request->validate([
                'name' => 'required|string|max:255',
                'email' => 'required|string|email|max:255|unique:users',
                'password' => 'required|string|min:8',
                'role_ids' => 'required|array|min:1',
                'role_ids.*' => 'exists:roles,id',
                'is_active' => 'boolean',
            ]);

            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
                'is_active' => $validated['is_active'] ?? true,
            ]);

            $user->roles()->sync($validated['role_ids']);
            $user->load('roles');

            Log::info('User created successfully:', ['user_id' => $user->id]);

            return response()->json([
                'success' => true,
                'message' => 'User created successfully',
                'data' => $user,
            ], 201);

        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            Log::error('User creation failed:', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to create user: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Update user
     */
    public function update(Request $request, $id)
    {
        try {
            $user = User::findOrFail($id);

            $validated = $request->validate([
                'name' => 'required|string|max:255',
                'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users')->ignore($id)],
                'password' => 'nullable|string|min:8',
                'is_active' => 'boolean',
            ]);

            $updateData = [
                'name' => $validated['name'],
                'email' => $validated['email'],
                'is_active' => $validated['is_active'] ?? $user->is_active,
            ];

            if (!empty($validated['password'])) {
                $updateData['password'] = Hash::make($validated['password']);
            }

            $user->update($updateData);

            Log::info('User updated successfully:', ['user_id' => $user->id]);

            return response()->json([
                'success' => true,
                'message' => 'User updated successfully',
                'data' => $user->load('roles'),
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            Log::error('User update failed:', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to update user: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Delete user
     */
    public function destroy($id)
    {
        try {
            $user = User::findOrFail($id);

            if ($user->id === auth()->id) {
                return response()->json([
                    'success' => false,
                    'message' => 'You cannot delete your own account',
                ], 403);
            }

            $user->delete();

            Log::info('User deleted successfully:', ['user_id' => $id]);

            return response()->json([
                'success' => true,
                'message' => 'User deleted successfully',
            ]);

        } catch (\Exception $e) {
            Log::error('User deletion failed:', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete user: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Assign roles to user
     */
    public function assignRoles(Request $request, $id)
    {
        try {
            $user = User::findOrFail($id);

            $validated = $request->validate([
                'role_ids' => 'required|array|min:1',
                'role_ids.*' => 'exists:roles,id',
            ]);

            $user->roles()->sync($validated['role_ids']);

            Log::info('Roles assigned to user:', ['user_id' => $user->id]);

            return response()->json([
                'success' => true,
                'message' => 'Roles assigned successfully',
                'data' => $user->load('roles'),
            ]);

        } catch (\Exception $e) {
            Log::error('Role assignment failed:', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to assign roles: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Link parent to students
     */
    public function linkParentToStudents(Request $request, $id)
    {
        try {
            $parent = User::findOrFail($id);

            if (!$parent->hasRole('parent')) {
                return response()->json([
                    'success' => false,
                    'message' => 'User must have Parent role to be linked to students',
                ], 403);
            }

            $validated = $request->validate([
                'student_ids' => 'required|array',
                'student_ids.*' => 'exists:users,id',
                'relationship' => 'nullable|in:father,mother,guardian,other',
            ]);

            $relationship = $validated['relationship'] ?? 'parent';

            $syncData = [];
            foreach ($validated['student_ids'] as $studentId) {
                $syncData[$studentId] = ['relationship' => $relationship];
            }

            $parent->children()->sync($syncData);

            Log::info('Parent linked to students:', ['parent_id' => $parent->id]);

            return response()->json([
                'success' => true,
                'message' => 'Parent linked to students successfully',
                'data' => $parent->load('children'),
            ]);

        } catch (\Exception $e) {
            Log::error('Parent-student linking failed:', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to link parent to students: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get user's children
     */
    public function getChildren($id)
    {
        try {
            $user = User::findOrFail($id);
            $children = $user->children()->with('roles')->get();

            return response()->json([
                'success' => true,
                'data' => $children,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch children',
            ], 500);
        }
    }

    /**
     * Get all students
     */
    public function getStudents()
    {
        try {
            $studentRole = Role::where('slug', 'student')->first();

            if (!$studentRole) {
                return response()->json([
                    'success' => false,
                    'message' => 'Student role not found',
                ], 404);
            }

            return response()->json([
                'success' => true,
                'data' => $studentRole->users()->get(),
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch students',
            ], 500);
        }
    }

    /**
     * Toggle user active status
     * Admins can toggle any user
     * Registrars can ONLY toggle students (Grade 1-12)
     */
    public function toggleStatus($id)
    {
        try {
            /** @var User $currentUser */
            $currentUser = Auth::user();
            $targetUser = User::with('roles')->findOrFail($id);

            // Prevent deactivating self
            if ($targetUser->id === $currentUser->id) {
                return response()->json([
                    'success' => false,
                    'message' => 'You cannot deactivate your own account',
                ], 403);
            }

            // Check permissions
            $isAdmin = $currentUser->hasRole('admin');
            $isRegistrar = $currentUser->hasRole('registrar');

            // If registrar: can ONLY toggle students with grade levels
            if ($isRegistrar && !$isAdmin) {
                if (!$targetUser->isStudentWithGrade()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'You can only toggle status for students (Grade 1-12)',
                    ], 403);
                }
            }

            // Toggle status
            $targetUser->is_active = !$targetUser->is_active;
            $targetUser->save();

            Log::info('User status toggled:', [
                'user_id' => $targetUser->id,
                'is_active' => $targetUser->is_active,
                'changed_by' => $currentUser->id,
                'changed_by_role' => $currentUser->roles->pluck('slug')->toArray(),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'User status updated successfully',
                'data' => $targetUser,
            ]);

        } catch (\Exception $e) {
            Log::error('Status toggle failed:', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to toggle user status: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Generate ACTIVATION link for parent 
     * This generates a link for parent to activate their account (set password + complete profile)
     */
    public function generateRegistrationLink($id)
    {
        try {
            $user = User::findOrFail($id);

            // Verify user has parent role
            if (!$user->hasRole('parent')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Only parent accounts can receive activation links.',
                ], 403);
            }

            // Check if token already exists and is still valid
            if ($user->registration_token && $user->isTokenValid()) {
                // Return existing valid token
                $activationUrl = $user->getRegistrationUrl();

                return response()->json([
                    'success' => true,
                    'message' => 'Existing activation link retrieved (still valid).',
                    'data' => [
                        'token' => $user->registration_token,
                        'url' => $activationUrl,
                        'expires_at' => $user->token_expires_at,
                        'parent_name' => $user->name,
                        'is_new' => false,
                    ],
                ]);
            }

            // Generate new token
            $token = $user->generateRegistrationToken();

            // Get full activation URL (uses /activate/ not /register/)
            $activationUrl = $user->getRegistrationUrl();

            Log::info('Activation link generated:', [
                'user_id' => $user->id,
                'expires_at' => $user->token_expires_at,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Activation link generated successfully!',
                'data' => [
                    'token' => $token,
                    'url' => $activationUrl,
                    'expires_at' => $user->token_expires_at,
                    'parent_name' => $user->name,
                    'is_new' => true,
                    'purpose' => 'account_activation',
                ],
            ]);

        } catch (\Exception $e) {
            Log::error('Activation link generation failed:', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate activation link: ' . $e->getMessage(),
            ], 500);
        }
    }
}