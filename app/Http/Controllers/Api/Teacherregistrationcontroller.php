<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Role;
use App\Models\Subject;
use App\Models\SchoolClass;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rules\Password;

class TeacherRegistrationController extends Controller
{
    /**
     * Get all data needed for the registration form
     * Subjects, grades, classes grouped by grade
     */
    public function getFormData(Request $request)
    {
        try {
            // Get all subjects
            $subjects = Subject::orderBy('name')->get(['id', 'name', 'code']);

            // Get all classes grouped by grade
            $classes = SchoolClass::orderBy('grade_level')->orderBy('name')
                ->get(['id', 'name', 'grade_level', 'capacity'])
                ->groupBy('grade_level')
                ->map(function ($gradeClasses) {
                    return $gradeClasses->map(function ($class) {
                        return [
                            'id'          => $class->id,
                            'name'        => $class->name,
                            'grade_level' => $class->grade_level,
                            'capacity'    => $class->capacity,
                        ];
                    })->values();
                });

            // Get unique grade levels
            $grades = SchoolClass::distinct()
                ->orderBy('grade_level')
                ->pluck('grade_level');

            return response()->json([
                'success' => true,
                'data'    => [
                    'subjects' => $subjects,
                    'classes'  => $classes,
                    'grades'   => $grades,
                ],
            ]);

        } catch (\Exception $e) {
            Log::error('Get teacher form data error:', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to load form data.',
            ], 500);
        }
    }

    /**
     * Register a new teacher
     * Creates user, assigns teacher role, assigns subjects and classes
     */
    public function registerTeacher(Request $request)
    {
        $validated = $request->validate([
            // Personal info
            'first_name'       => 'required|string|max:100',
            'last_name'        => 'required|string|max:100',
            'email'            => 'required|email|unique:users,email|max:255',
            'password'         => [
                'required',
                'string',
                Password::min(8)->mixedCase()->numbers()->symbols(),
            ],
            'phone'            => 'nullable|string|max:20',
            'address'          => 'nullable|string|max:500',

            // Assignments — array of { subject_id, grade_level, class_ids[] }
            'assignments'                    => 'nullable|array',
            'assignments.*.subject_id'       => 'required_with:assignments|integer|exists:subjects,id',
            'assignments.*.grade_level'      => 'required_with:assignments|integer|min:1|max:12',
            'assignments.*.class_ids'        => 'required_with:assignments|array|min:1',
            'assignments.*.class_ids.*'      => 'integer|exists:classes,id',
        ]);

        DB::beginTransaction();

        try {
            // Get teacher role
            $teacherRole = Role::where('slug', 'teacher')->first();
            if (!$teacherRole) {
                return response()->json([
                    'success' => false,
                    'message' => 'Teacher role not found in system.',
                ], 500);
            }

            // Auto-generate email if needed (already validated unique above)
            $name = $validated['first_name'] . ' ' . $validated['last_name'];

            // Create teacher user
            $teacher = User::create([
                'name'             => $name,
                'email'            => $validated['email'],
                'password'         => Hash::make($validated['password']),
                'phone'            => $validated['phone'] ?? null,
                'address'          => $validated['address'] ?? null,
                'is_active'        => true,
                'email_verified_at' => now(),
            ]);

            // Assign teacher role
            $teacher->roles()->attach($teacherRole->id);

            $assignmentSummary = [];

            // Process assignments — subject + grade + classes
            if (!empty($validated['assignments'])) {
                foreach ($validated['assignments'] as $assignment) {
                    $subjectId  = $assignment['subject_id'];
                    $gradeLevel = $assignment['grade_level'];
                    $classIds   = $assignment['class_ids'];

                    $subject = Subject::find($subjectId);
                    $assignedClasses = [];

                    foreach ($classIds as $classId) {
                        $schoolClass = SchoolClass::find($classId);
                        if (!$schoolClass) continue;

                        // Verify class belongs to the specified grade
                        if ($schoolClass->grade_level != $gradeLevel) continue;

                        // Check if this subject is already assigned to this class
                        $alreadyAssigned = DB::table('class_subjects')
                            ->where('class_id', $classId)
                            ->where('subject_id', $subjectId)
                            ->exists();

                        if ($alreadyAssigned) {
                            // Update teacher for existing assignment
                            DB::table('class_subjects')
                                ->where('class_id', $classId)
                                ->where('subject_id', $subjectId)
                                ->update(['teacher_id' => $teacher->id]);
                        } else {
                            // Create new class_subject assignment
                            DB::table('class_subjects')->insert([
                                'class_id'   => $classId,
                                'subject_id' => $subjectId,
                                'teacher_id' => $teacher->id,
                                'created_at' => now(),
                                'updated_at' => now(),
                            ]);
                        }

                        $assignedClasses[] = [
                            'id'   => $schoolClass->id,
                            'name' => $schoolClass->name,
                        ];
                    }

                    if (!empty($assignedClasses)) {
                        $assignmentSummary[] = [
                            'subject'     => $subject->name,
                            'grade_level' => $gradeLevel,
                            'classes'     => $assignedClasses,
                        ];
                    }
                }
            }

            DB::commit();

            Log::info('Teacher registered successfully:', [
                'teacher_id'    => $teacher->id,
                'teacher_email' => $teacher->email,
                'assignments'   => count($assignmentSummary),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Teacher registered successfully!',
                'data'    => [
                    'teacher' => [
                        'id'    => $teacher->id,
                        'name'  => $teacher->name,
                        'email' => $teacher->email,
                        'phone' => $teacher->phone,
                    ],
                    'assignments' => $assignmentSummary,
                ],
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();

            Log::error('Teacher registration failed:', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to register teacher. Please try again.',
            ], 500);
        }
    }

    /**
     * Get all teachers with pagination
     */
    public function getTeachers(Request $request)
    {
        try {
            $perPage  = min($request->input('per_page', 20), 100);
            $search   = $request->input('search', '');

            $query = User::whereHas('roles', function ($q) {
                $q->where('slug', 'teacher');
            })->with(['roles']);

            if ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('email', 'like', "%{$search}%");
                });
            }

            $teachers = $query->orderBy('name')->paginate($perPage);

            return response()->json([
                'success' => true,
                'data'    => $teachers->items(),
                'pagination' => [
                    'current_page' => $teachers->currentPage(),
                    'last_page'    => $teachers->lastPage(),
                    'per_page'     => $teachers->perPage(),
                    'total'        => $teachers->total(),
                    'from'         => $teachers->firstItem(),
                    'to'           => $teachers->lastItem(),
                ],
            ]);

        } catch (\Exception $e) {
            Log::error('Get teachers error:', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to load teachers.',
            ], 500);
        }
    }

    /**
     * Auto-generate teacher email from name
     */
    public function generateEmail(Request $request)
    {
        $request->validate([
            'first_name' => 'required|string|max:100',
            'last_name'  => 'required|string|max:100',
        ]);

        $firstName = strtolower(trim($request->first_name));
        $lastName  = strtolower(trim($request->last_name));

        // Remove spaces and special chars
        $firstName = preg_replace('/[^a-z0-9]/', '', $firstName);
        $lastName  = preg_replace('/[^a-z0-9]/', '', $lastName);

        $baseEmail = $firstName . '.' . $lastName . '@school.com';

        // Check if email exists, add number if needed
        $email  = $baseEmail;
        $count  = 1;
        while (User::where('email', $email)->exists()) {
            $email = $firstName . '.' . $lastName . $count . '@school.com';
            $count++;
        }

        return response()->json([
            'success' => true,
            'data'    => ['email' => $email],
        ]);
    }
}