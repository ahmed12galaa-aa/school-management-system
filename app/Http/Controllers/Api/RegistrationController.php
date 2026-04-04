<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rules\Password;

class RegistrationController extends Controller
{
    /**
     * Validate registration token - works for ALL user types (parent, student, teacher)
     * PUBLIC ROUTE - No authentication required
     */
    public function validateToken($token)
    {
        try {
            $token = strip_tags(trim($token));

            if (empty($token) || strlen($token) < 20) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid token format.',
                ], 400);
            }

            $user = User::findByRegistrationToken($token);

            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid or expired activation link. Please contact the school administrator.',
                ], 404);
            }

            // Determine user type from roles
            $userType = $this->getUserType($user);

            // Build base response
            $responseData = [
                'user_name'        => $user->name,
                'user_email'       => $user->email,
                'user_type'        => $userType,
                'token_expires_at' => $user->token_expires_at,
            ];

            // If parent, also check for pending children in cache
            if ($userType === 'parent') {
                $cachedChildren = Cache::get('parent_children_' . $user->id, []);
                $responseData['has_children_pending'] = !empty($cachedChildren);
                $responseData['children_pending']     = $cachedChildren;
                $responseData['parent_name']          = $user->name;
                $responseData['parent_email']         = $user->email;
            }

            return response()->json([
                'success' => true,
                'data'    => $responseData,
            ]);

        } catch (\Exception $e) {
            Log::error('Token validation failed:', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to validate registration link.',
            ], 500);
        }
    }

    /**
     * Activate account - works for ALL user types
     * For parents: also activates Grade 1-5 children passwords from cache
     * PUBLIC ROUTE - No authentication required
     * ONE-TIME USE - Token is marked as used after successful activation
     */
    public function activateAccount(Request $request, $token)
    {
        try {
            $token = strip_tags(trim($token));

            if (empty($token) || strlen($token) < 20) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid token format.',
                ], 400);
            }

            $user = User::findByRegistrationToken($token);

            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid or expired activation link. The link may have already been used or has expired.',
                ], 404);
            }

            $userType = $this->getUserType($user);

            if ($userType === 'parent') {
                return $this->activateParent($request, $user);
            } else {
                return $this->activateUserAccount($request, $user, $userType);
            }

        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors'  => $e->errors(),
            ], 422);

        } catch (\Exception $e) {
            Log::error('Account activation failed:', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to activate account. Please try again or contact support.',
            ], 500);
        }
    }

    /**
     * Activate parent account + optionally set passwords for Grade 1-5 children
     */
    private function activateParent(Request $request, User $parent)
    {
        $validated = $request->validate([
            'password' => [
                'required',
                'string',
                'confirmed',
                Password::min(8)->mixedCase()->numbers()->symbols()->uncompromised(),
            ],
            'phone'                            => 'nullable|string|max:20',
            'address'                          => 'nullable|string|max:500',
            'emergency_contact'                => 'nullable|string|max:20',
            'children'                         => 'nullable|array',
            'children.*.id'                    => 'required_with:children|integer|exists:users,id',
            'children.*.password'              => [
                'required_with:children',
                'string',
                Password::min(8)->mixedCase()->numbers()->symbols(),
            ],
            'children.*.password_confirmation' => 'required_with:children|string',
        ]);

        DB::beginTransaction();

        try {
            // Activate parent account
            $parent->update([
                'password'          => Hash::make($validated['password']),
                'phone'             => $validated['phone'] ?? null,
                'address'           => $validated['address'] ?? null,
                'emergency_contact' => $validated['emergency_contact'] ?? null,
                'is_active'         => true,
                'email_verified_at' => now(),
            ]);

            $activatedChildren = [];

            // Activate Grade 1-5 children if provided
            if (!empty($validated['children'])) {
                $cachedChildren = Cache::get('parent_children_' . $parent->id, []);
                $cachedChildIds = collect($cachedChildren)->pluck('id')->toArray();

                foreach ($validated['children'] as $childData) {
                    // Validate password confirmation per child
                    if ($childData['password'] !== $childData['password_confirmation']) {
                        DB::rollBack();
                        return response()->json([
                            'success' => false,
                            'message' => 'Password confirmation does not match for one of the children.',
                        ], 422);
                    }

                    $child = User::find($childData['id']);
                    if (!$child) continue;

                    // Security: verify this child is actually linked to this parent
                    $isLinked = DB::table('parent_student')
                        ->where('parent_id', $parent->id)
                        ->where('student_id', $child->id)
                        ->exists();

                    if (!$isLinked) continue;

                    $child->update([
                        'password'          => Hash::make($childData['password']),
                        'is_active'         => true,
                        'email_verified_at' => now(),
                    ]);

                    $activatedChildren[] = [
                        'id'    => $child->id,
                        'name'  => $child->name,
                        'email' => $child->email,
                        'grade' => $child->grade_level ?? null,
                    ];
                }

                // Clear children cache after activation
                Cache::forget('parent_children_' . $parent->id);
            }

            $parent->markTokenAsUsed();
            $authToken      = $parent->createToken('parent-activation')->plainTextToken;
            $primaryRole    = $parent->roles()->first();
            $dashboardRoute = $primaryRole?->dashboard_route ?? '/parent/dashboard';

            DB::commit();

            Log::info('Parent account activated successfully:', [
                'parent_id'          => $parent->id,
                'parent_email'       => $parent->email,
                'children_activated' => count($activatedChildren),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Account activated successfully!',
                'data'    => [
                    'user'               => $parent->load('roles', 'children'),
                    'token'              => $authToken,
                    'dashboard_route'    => $dashboardRoute,
                    'user_type'          => 'parent',
                    'activated_children' => $activatedChildren,
                ],
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Activate student or teacher account (simple password set)
     */
    private function activateUserAccount(Request $request, User $user, string $userType)
    {
        $validated = $request->validate([
            'password' => [
                'required',
                'string',
                'confirmed',
                Password::min(8)->mixedCase()->numbers()->symbols()->uncompromised(),
            ],
            'phone'   => 'nullable|string|max:20',
            'address' => 'nullable|string|max:500',
        ]);

        DB::beginTransaction();

        try {
            $user->update([
                'password'          => Hash::make($validated['password']),
                'phone'             => $validated['phone'] ?? null,
                'address'           => $validated['address'] ?? null,
                'is_active'         => true,
                'email_verified_at' => now(),
            ]);

            $user->markTokenAsUsed();
            $authToken      = $user->createToken($userType . '-activation')->plainTextToken;
            $primaryRole    = $user->roles()->first();
            $dashboardRoute = $primaryRole?->dashboard_route ?? ('/' . $userType . '/dashboard');

            DB::commit();

            Log::info('Account activated successfully:', [
                'user_id'    => $user->id,
                'user_email' => $user->email,
                'user_type'  => $userType,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Account activated successfully!',
                'data'    => [
                    'user'            => $user->load('roles'),
                    'token'           => $authToken,
                    'dashboard_route' => $dashboardRoute,
                    'user_type'       => $userType,
                ],
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Determine user type from their roles
     */
    private function getUserType(User $user): string
    {
        if ($user->hasRole('parent'))  return 'parent';
        if ($user->hasRole('teacher')) return 'teacher';
        if ($user->hasRole('student')) return 'student';
        if ($user->hasRole('admin'))   return 'admin';
        return 'user';
    }

    /**
     * Register children using token (DEPRECATED - Keep for backward compatibility)
     */
    public function registerChildren(Request $request, $token)
    {
        try {
            $token = strip_tags(trim($token));

            if (empty($token) || strlen($token) < 20) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid token format.',
                ], 400);
            }

            $parent = User::findByRegistrationToken($token);

            if (!$parent) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid or expired registration link.',
                ], 404);
            }

            if (!$parent->hasRole('parent')) {
                return response()->json([
                    'success' => false,
                    'message' => 'This registration link is only for parent accounts.',
                ], 403);
            }

            $validated = $request->validate([
                'children'            => 'required|array|min:1|max:10',
                'children.*.name'     => 'required|string|max:255',
                'children.*.email'    => 'required|email|unique:users,email|max:255',
                'children.*.password' => ['required', 'string', Password::min(8)],
                'relationship'        => 'required|in:father,mother,guardian,other',
            ]);

            $studentRole = Role::where('slug', 'student')->first();
            if (!$studentRole) {
                return response()->json([
                    'success' => false,
                    'message' => 'Student role not found in system.',
                ], 500);
            }

            $createdChildren = [];

            DB::beginTransaction();

            try {
                foreach ($validated['children'] as $childData) {
                    $student = User::create([
                        'name'      => strip_tags($childData['name']),
                        'email'     => filter_var($childData['email'], FILTER_SANITIZE_EMAIL),
                        'password'  => Hash::make($childData['password']),
                        'is_active' => true,
                    ]);

                    $student->roles()->attach($studentRole->id);
                    $parent->children()->attach($student->id, [
                        'relationship' => $validated['relationship'],
                    ]);

                    $createdChildren[] = [
                        'id'    => $student->id,
                        'name'  => $student->name,
                        'email' => $student->email,
                    ];
                }

                $parent->markTokenAsUsed();
                DB::commit();

                return response()->json([
                    'success' => true,
                    'message' => 'Children registered successfully!',
                    'data'    => [
                        'children'    => $createdChildren,
                        'parent_name' => $parent->name,
                    ],
                ], 201);

            } catch (\Exception $e) {
                DB::rollBack();
                throw $e;
            }

        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors'  => $e->errors(),
            ], 422);

        } catch (\Exception $e) {
            Log::error('Children registration failed:', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to register children. Please try again or contact support.',
            ], 500);
        }
    }
}