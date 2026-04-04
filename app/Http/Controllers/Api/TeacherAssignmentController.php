<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Subject;
use App\Models\SchoolClass;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class TeacherAssignmentController extends Controller
{
    /**
     * Get all teachers with pagination and filters
     * Shows: name, email, subjects, grades they teach
     */
    public function index(Request $request)
    {
        try {
            $perPage    = min($request->input('per_page', 20), 100);
            $search     = $request->input('search', '');
            $subjectId  = $request->input('subject_id', '');
            $gradeLevel = $request->input('grade_level', '');

            $query = User::whereHas('roles', function ($q) {
                $q->where('slug', 'teacher');
            });

            // Search by name or email
            if ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('email', 'like', "%{$search}%");
                });
            }

            // Filter by subject
            if ($subjectId) {
                $query->whereHas('classSubjectsAsTeacher', function ($q) use ($subjectId) {
                    $q->where('subject_id', $subjectId);
                });
            }

            // Filter by grade
            if ($gradeLevel) {
                $query->whereHas('classSubjectsAsTeacher.schoolClass', function ($q) use ($gradeLevel) {
                    $q->where('grade_level', $gradeLevel);
                });
            }

            $teachers = $query->orderBy('name')->paginate($perPage);

            // Build summary for each teacher
            $teacherData = collect($teachers->items())->map(function ($teacher) {
                $assignments = DB::table('class_subjects')
                    ->join('subjects', 'class_subjects.subject_id', '=', 'subjects.id')
                    ->join('classes', 'class_subjects.class_id', '=', 'classes.id')
                    ->where('class_subjects.teacher_id', $teacher->id)
                    ->select(
                        'subjects.id as subject_id',
                        'subjects.name as subject_name',
                        'classes.id as class_id',
                        'classes.name as class_name',
                        'classes.grade_level'
                    )
                    ->orderBy('classes.grade_level')
                    ->orderBy('subjects.name')
                    ->get();

                // Group by subject + grade for display
                $subjectsSummary = $assignments->groupBy('subject_id')->map(function ($group) {
                    return [
                        'subject_id'   => $group->first()->subject_id,
                        'subject_name' => $group->first()->subject_name,
                        'grades'       => $group->pluck('grade_level')->unique()->sort()->values(),
                    ];
                })->values();

                $gradesSummary = $assignments->pluck('grade_level')->unique()->sort()->values();

                return [
                    'id'        => $teacher->id,
                    'name'      => $teacher->name,
                    'email'     => $teacher->email,
                    'phone'     => $teacher->phone,
                    'is_active' => $teacher->is_active,
                    'subjects'  => $subjectsSummary,
                    'grades'    => $gradesSummary,
                    'total_assignments' => $assignments->count(),
                ];
            });

            return response()->json([
                'success' => true,
                'data'    => $teacherData,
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
            Log::error('Get teachers list error:', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to load teachers.',
            ], 500);
        }
    }

    /**
     * Get single teacher full details + all assignments
     */
    public function show($id)
    {
        try {
            $teacher = User::whereHas('roles', function ($q) {
                $q->where('slug', 'teacher');
            })->findOrFail($id);

            $assignments = DB::table('class_subjects')
                ->join('subjects', 'class_subjects.subject_id', '=', 'subjects.id')
                ->join('classes', 'class_subjects.class_id', '=', 'classes.id')
                ->where('class_subjects.teacher_id', $teacher->id)
                ->select(
                    'class_subjects.id as assignment_id',
                    'subjects.id as subject_id',
                    'subjects.name as subject_name',
                    'subjects.code as subject_code',
                    'classes.id as class_id',
                    'classes.name as class_name',
                    'classes.grade_level',
                    'classes.capacity',
                    'classes.current_enrollment'
                )
                ->orderBy('classes.grade_level')
                ->orderBy('subjects.name')
                ->orderBy('classes.name')
                ->get();

            return response()->json([
                'success' => true,
                'data'    => [
                    'teacher' => [
                        'id'        => $teacher->id,
                        'name'      => $teacher->name,
                        'email'     => $teacher->email,
                        'phone'     => $teacher->phone,
                        'address'   => $teacher->address,
                        'is_active' => $teacher->is_active,
                    ],
                    'assignments' => $assignments,
                ],
            ]);

        } catch (\Exception $e) {
            Log::error('Get teacher details error:', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Teacher not found.',
            ], 404);
        }
    }

    /**
     * Add a single assignment to a teacher
     * { subject_id, class_id }
     */
    public function addAssignment(Request $request, $id)
    {
        $validated = $request->validate([
            'subject_id' => 'required|integer|exists:subjects,id',
            'class_id'   => 'required|integer|exists:classes,id',
        ]);

        try {
            $teacher = User::whereHas('roles', function ($q) {
                $q->where('slug', 'teacher');
            })->findOrFail($id);

            // Check if already assigned
            $exists = DB::table('class_subjects')
                ->where('class_id', $validated['class_id'])
                ->where('subject_id', $validated['subject_id'])
                ->exists();

            if ($exists) {
                // Update teacher for existing assignment
                DB::table('class_subjects')
                    ->where('class_id', $validated['class_id'])
                    ->where('subject_id', $validated['subject_id'])
                    ->update([
                        'teacher_id' => $teacher->id,
                        'updated_at' => now(),
                    ]);
            } else {
                // Create new assignment
                DB::table('class_subjects')->insert([
                    'class_id'   => $validated['class_id'],
                    'subject_id' => $validated['subject_id'],
                    'teacher_id' => $teacher->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            // Return updated assignment details
            $assignment = DB::table('class_subjects')
                ->join('subjects', 'class_subjects.subject_id', '=', 'subjects.id')
                ->join('classes', 'class_subjects.class_id', '=', 'classes.id')
                ->where('class_subjects.class_id', $validated['class_id'])
                ->where('class_subjects.subject_id', $validated['subject_id'])
                ->where('class_subjects.teacher_id', $teacher->id)
                ->select(
                    'class_subjects.id as assignment_id',
                    'subjects.id as subject_id',
                    'subjects.name as subject_name',
                    'subjects.code as subject_code',
                    'classes.id as class_id',
                    'classes.name as class_name',
                    'classes.grade_level'
                )
                ->first();

            return response()->json([
                'success' => true,
                'message' => 'Assignment added successfully.',
                'data'    => $assignment,
            ]);

        } catch (\Exception $e) {
            Log::error('Add assignment error:', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to add assignment.',
            ], 500);
        }
    }

    /**
     * Remove a single assignment from a teacher
     * Removes teacher from class_subject but keeps the class_subject row
     */
    public function removeAssignment(Request $request, $id)
    {
        $validated = $request->validate([
            'subject_id' => 'required|integer|exists:subjects,id',
            'class_id'   => 'required|integer|exists:classes,id',
        ]);

        try {
            $teacher = User::whereHas('roles', function ($q) {
                $q->where('slug', 'teacher');
            })->findOrFail($id);

            $deleted = DB::table('class_subjects')
                ->where('class_id', $validated['class_id'])
                ->where('subject_id', $validated['subject_id'])
                ->where('teacher_id', $teacher->id)
                ->delete();

            if (!$deleted) {
                return response()->json([
                    'success' => false,
                    'message' => 'Assignment not found for this teacher.',
                ], 404);
            }

            return response()->json([
                'success' => true,
                'message' => 'Assignment removed successfully.',
            ]);

        } catch (\Exception $e) {
            Log::error('Remove assignment error:', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to remove assignment.',
            ], 500);
        }
    }

    /**
     * Get form data for add assignment modal
     * Returns subjects + classes grouped by grade
     */
    public function getAssignmentFormData()
    {
        try {
            $subjects = Subject::orderBy('name')->get(['id', 'name', 'code']);

            $classes = SchoolClass::where('is_active', true)
                ->orderBy('grade_level')
                ->orderBy('name')
                ->get(['id', 'name', 'grade_level', 'capacity', 'current_enrollment'])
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

            $grades = SchoolClass::where('is_active', true)
                ->distinct()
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
            Log::error('Get assignment form data error:', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to load form data.',
            ], 500);
        }
    }
}