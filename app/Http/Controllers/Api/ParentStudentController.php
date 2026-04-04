<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class ParentStudentController extends Controller
{
    // Get all children for current user
    public function getMyChildren(Request $request)
    {
        $children = $request->user()->children()->with('roles')->get();

        return response()->json([
            'success' => true,
            'data' => $children,
        ]);
    }

    // Link parent to student (Admin only)
    public function linkParentToStudent(Request $request)
    {
        $request->validate([
            'parent_id' => 'required|exists:users,id',
            'student_id' => 'required|exists:users,id',
            'relationship' => 'required|in:father,mother,guardian,other',
        ]);

        $parent = User::findOrFail($request->parent_id);
        
        // Check if parent has parent role
        if (!$parent->hasRole('parent')) {
            $parentRole = \App\Models\Role::where('slug', 'parent')->first();
            if ($parentRole) {
                $parent->assignRole($parentRole);
            }
        }

        $parent->children()->attach($request->student_id, [
            'relationship' => $request->relationship,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Parent linked to student successfully',
        ]);
    }

    // Unlink parent from student (Admin only)
    public function unlinkParentFromStudent(Request $request)
    {
        $request->validate([
            'parent_id' => 'required|exists:users,id',
            'student_id' => 'required|exists:users,id',
        ]);

        $parent = User::findOrFail($request->parent_id);
        $parent->children()->detach($request->student_id);

        return response()->json([
            'success' => true,
            'message' => 'Parent unlinked from student successfully',
        ]);
    }

    // Get student details for parent
    public function getStudentDetails(Request $request, $studentId)
    {
        $user = $request->user();
        $student = User::findOrFail($studentId);

        // Check if user is parent of this student OR is admin
        if (!$user->isAdmin() && !$user->children->contains($studentId)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized. You are not the parent of this student.',
            ], 403);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'student' => $student->load('roles'),
                'relationship' => $user->children()->where('student_id', $studentId)->first()?->pivot->relationship,
            ],
        ]);
    }

    //  View as student (Parent impersonation)
    public function viewAsStudent(Request $request)
    {
        $request->validate([
            'student_id' => 'required|exists:users,id',
        ]);

        $parent = $request->user();
        $studentId = $request->student_id;

        // Security check: Parent can only impersonate their own children
        if (!$parent->isAdmin() && !$parent->children->contains($studentId)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized. You can only view your own children.',
            ], 403);
        }

        $student = User::with('roles.permissions')->findOrFail($studentId);

        // Store impersonation state in cache (expires in 1 hour)
        $impersonationKey = "impersonation_{$parent->id}";
        Cache::put($impersonationKey, [
            'parent_id' => $parent->id,
            'student_id' => $studentId,
            'started_at' => now(),
        ], now()->addHour());

        return response()->json([
            'success' => true,
            'message' => 'Now viewing as student',
            'data' => [
                'impersonating' => true,
                'parent' => [
                    'id' => $parent->id,
                    'name' => $parent->name,
                ],
                'student' => $student,
                'impersonation_token' => encrypt([
                    'parent_id' => $parent->id,
                    'student_id' => $studentId,
                    'expires_at' => now()->addHour()->timestamp,
                ]),
            ],
        ]);
    }

    // Exit impersonation
    public function exitImpersonation(Request $request)
    {
        $parent = $request->user();
        $impersonationKey = "impersonation_{$parent->id}";
        
        Cache::forget($impersonationKey);

        return response()->json([
            'success' => true,
            'message' => 'Exited student view',
            'data' => [
                'impersonating' => false,
                'user' => $parent->load('roles.permissions'),
            ],
        ]);
    }

    //  Get impersonated student data
    public function getImpersonatedStudentData(Request $request)
    {
        $parent = $request->user();
        $impersonationKey = "impersonation_{$parent->id}";
        
        $impersonationData = Cache::get($impersonationKey);

        if (!$impersonationData) {
            return response()->json([
                'success' => false,
                'message' => 'No active impersonation session',
            ], 404);
        }

        $student = User::with('roles.permissions')->findOrFail($impersonationData['student_id']);

        return response()->json([
            'success' => true,
            'data' => [
                'impersonating' => true,
                'parent' => [
                    'id' => $parent->id,
                    'name' => $parent->name,
                ],
                'student' => $student,
                'started_at' => $impersonationData['started_at'],
            ],
        ]);
    }
}