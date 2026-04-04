<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ClassEnrollment;
use App\Models\SchoolClass;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class EnrollmentController extends Controller
{
    /**
     * Enroll a student in a class
     */
    public function enrollStudent(Request $request)
    {
        try {
            $validated = $request->validate([
                'student_id'      => 'required|exists:users,id',
                'class_id'        => 'required|exists:classes,id',
                'enrollment_date' => 'nullable|date',
            ]);

            $student = User::findOrFail($validated['student_id']);
            if (!$student->hasRole('student')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Selected user is not a student',
                ], 400);
            }

            $class = SchoolClass::findOrFail($validated['class_id']);
            if ($class->isFull()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Class is full. Capacity: ' . $class->capacity,
                ], 400);
            }

            $existing = ClassEnrollment::where('student_id', $validated['student_id'])
                ->where('class_id', $validated['class_id'])
                ->first();

            if ($existing) {
                return response()->json([
                    'success' => false,
                    'message' => 'Student is already enrolled in this class',
                ], 400);
            }

            DB::beginTransaction();

            $enrollment = ClassEnrollment::create([
                'student_id'      => $validated['student_id'],
                'class_id'        => $validated['class_id'],
                'enrollment_date' => $validated['enrollment_date'] ?? now(),
                'status'          => 'active',
            ]);

            $class->increment('current_enrollment');

            DB::commit();

            $enrollment->load(['student', 'schoolClass']);

            Log::info('Student enrolled:', [
                'student_id'  => $validated['student_id'],
                'class_id'    => $validated['class_id'],
                'enrolled_by' => Auth::id(),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Student enrolled successfully',
                'data'    => $enrollment,
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Enrollment failed:', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to enroll student: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Auto-enroll student based on grade level
     */
    public function autoEnroll(Request $request)
    {
        try {
            $validated = $request->validate([
                'student_id' => 'required|exists:users,id',
            ]);

            $student = User::findOrFail($validated['student_id']);

            if (!$student->hasRole('student')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Selected user is not a student',
                ], 400);
            }

            if (!$student->grade_level) {
                return response()->json([
                    'success' => false,
                    'message' => 'Student does not have a grade level assigned',
                ], 400);
            }

            $availableClass = SchoolClass::where('grade_level', $student->grade_level)
                ->where('is_active', true)
                ->whereColumn('current_enrollment', '<', 'capacity')
                ->orderBy('section')
                ->first();

            if (!$availableClass) {
                return response()->json([
                    'success' => false,
                    'message' => 'No available classes for Grade ' . $student->grade_level,
                ], 404);
            }

            $existingEnrollment = ClassEnrollment::where('student_id', $student->id)
                ->whereHas('schoolClass', function ($query) use ($student) {
                    $query->where('grade_level', $student->grade_level);
                })
                ->where('status', 'active')
                ->first();

            if ($existingEnrollment) {
                return response()->json([
                    'success' => false,
                    'message' => 'Student is already enrolled in ' . $existingEnrollment->schoolClass->name,
                ], 400);
            }

            DB::beginTransaction();

            $enrollment = ClassEnrollment::create([
                'student_id'      => $student->id,
                'class_id'        => $availableClass->id,
                'enrollment_date' => now(),
                'status'          => 'active',
            ]);

            $availableClass->increment('current_enrollment');

            DB::commit();

            $enrollment->load(['student', 'schoolClass']);

            return response()->json([
                'success' => true,
                'message' => 'Student enrolled in ' . $availableClass->name,
                'data'    => $enrollment,
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Auto-enrollment failed:', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to auto-enroll student: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Remove student from class — goes back to unassigned pool
     */
    public function unenrollStudent($enrollmentId)
    {
        try {
            $enrollment = ClassEnrollment::findOrFail($enrollmentId);

            DB::beginTransaction();

            $enrollment->schoolClass->decrement('current_enrollment');
            $enrollment->delete();

            DB::commit();

            Log::info('Student unenrolled:', [
                'enrollment_id' => $enrollmentId,
                'unenrolled_by' => Auth::id(),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Student removed from class successfully',
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Unenrollment failed:', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to remove student from class',
            ], 500);
        }
    }

    /**
     * Update enrollment status (withdrawn, transferred to another school, etc.)
     */
    public function updateStatus(Request $request, $enrollmentId)
    {
        try {
            $enrollment = ClassEnrollment::findOrFail($enrollmentId);

            $validated = $request->validate([
                'status' => 'required|in:active,inactive,transferred,graduated,withdrawn',
                'reason' => 'nullable|string|max:500',
            ]);

            // If marking as inactive/withdrawn/transferred — decrement class count
            if (
                in_array($validated['status'], ['inactive', 'withdrawn', 'transferred', 'graduated'])
                && $enrollment->status === 'active'
            ) {
                $enrollment->schoolClass->decrement('current_enrollment');
            }

            // If re-activating — increment class count
            if ($validated['status'] === 'active' && $enrollment->status !== 'active') {
                if ($enrollment->schoolClass->isFull()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Cannot reactivate — class is full.',
                    ], 400);
                }
                $enrollment->schoolClass->increment('current_enrollment');
            }

            $enrollment->update(['status' => $validated['status']]);

            Log::info('Enrollment status updated:', [
                'enrollment_id' => $enrollmentId,
                'new_status'    => $validated['status'],
                'reason'        => $validated['reason'] ?? null,
                'updated_by'    => Auth::id(),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Enrollment status updated successfully',
                'data'    => $enrollment,
            ]);

        } catch (\Exception $e) {
            Log::error('Enrollment status update failed:', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to update enrollment status',
            ], 500);
        }
    }

    /**
     * Transfer student from one class to another atomically
     * Checks capacity of target class before transferring
     */
    public function transferStudent(Request $request)
    {
        try {
            $validated = $request->validate([
                'student_id'    => 'required|exists:users,id',
                'from_class_id' => 'required|exists:classes,id',
                'to_class_id'   => 'required|exists:classes,id|different:from_class_id',
                'reason'        => 'nullable|string|max:500',
            ]);

            // Check target class capacity
            $targetClass = SchoolClass::findOrFail($validated['to_class_id']);
            if ($targetClass->isFull()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot transfer — ' . $targetClass->name . ' is full. Capacity: ' . $targetClass->capacity,
                ], 400);
            }

            // Find existing enrollment
            $enrollment = ClassEnrollment::where('student_id', $validated['student_id'])
                ->where('class_id', $validated['from_class_id'])
                ->where('status', 'active')
                ->first();

            if (!$enrollment) {
                return response()->json([
                    'success' => false,
                    'message' => 'Active enrollment not found for this student in the selected class.',
                ], 404);
            }

            // Check not already enrolled in target
            $alreadyInTarget = ClassEnrollment::where('student_id', $validated['student_id'])
                ->where('class_id', $validated['to_class_id'])
                ->where('status', 'active')
                ->exists();

            if ($alreadyInTarget) {
                return response()->json([
                    'success' => false,
                    'message' => 'Student is already enrolled in the target class.',
                ], 400);
            }

            DB::beginTransaction();

            // Remove from current class
            $fromClass = SchoolClass::findOrFail($validated['from_class_id']);
            $fromClass->decrement('current_enrollment');
            $enrollment->delete();

            // Enroll in new class
            $newEnrollment = ClassEnrollment::create([
                'student_id'      => $validated['student_id'],
                'class_id'        => $validated['to_class_id'],
                'enrollment_date' => now(),
                'status'          => 'active',
            ]);

            $targetClass->increment('current_enrollment');

            DB::commit();

            $newEnrollment->load(['student', 'schoolClass']);

            Log::info('Student transferred:', [
                'student_id'    => $validated['student_id'],
                'from_class_id' => $validated['from_class_id'],
                'to_class_id'   => $validated['to_class_id'],
                'reason'        => $validated['reason'] ?? null,
                'transferred_by' => Auth::id(),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Student transferred to ' . $targetClass->name . ' successfully.',
                'data'    => $newEnrollment,
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Transfer failed:', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to transfer student: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get all classes for a grade with enrollment counts and student lists
     */
    public function getEnrollmentsByGrade(Request $request, $gradeLevel)
    {
        try {
            $perPage = min($request->input('per_page', 30), 100);
            $search  = $request->input('search', '');

            $classes = SchoolClass::where('grade_level', $gradeLevel)
                ->where('is_active', true)
                ->orderBy('name')
                ->get();

            $classData = $classes->map(function ($class) use ($search, $perPage) {
                $studentsQuery = ClassEnrollment::where('class_id', $class->id)
                    ->whereIn('status', ['active', 'inactive', 'transferred', 'withdrawn', 'graduated'])
                    ->with('student');

                if ($search) {
                    $studentsQuery->whereHas('student', function ($q) use ($search) {
                        $q->where('name', 'like', "%{$search}%")
                          ->orWhere('email', 'like', "%{$search}%");
                    });
                }

                $enrollments = $studentsQuery->get()->map(function ($e) {
                    return [
                        'enrollment_id' => $e->id,
                        'student_id'    => $e->student->id,
                        'name'          => $e->student->name,
                        'email'         => $e->student->email,
                        'status'        => $e->status,
                        'enrolled_at'   => $e->enrollment_date,
                    ];
                });

                $capacityPercentage = $class->capacity > 0
                    ? round(($class->current_enrollment / $class->capacity) * 100)
                    : 0;

                return [
                    'class_id'            => $class->id,
                    'class_name'          => $class->name,
                    'grade_level'         => $class->grade_level,
                    'capacity'            => $class->capacity,
                    'current_enrollment'  => $class->current_enrollment,
                    'capacity_percentage' => $capacityPercentage,
                    'is_full'             => $class->isFull(),
                    'students'            => $enrollments,
                ];
            });

            return response()->json([
                'success' => true,
                'data'    => $classData,
            ]);

        } catch (\Exception $e) {
            Log::error('Get enrollments by grade error:', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to load enrollments.',
            ], 500);
        }
    }

    /**
     * Get available students for enrollment (not enrolled in this grade)
     */
    public function getAvailableStudents($gradeLevel)
    {
        try {
            $students = User::whereHas('roles', function ($query) {
                $query->where('slug', 'student');
            })
                ->where('grade_level', $gradeLevel)
                ->whereDoesntHave('enrolledClasses', function ($query) use ($gradeLevel) {
                    $query->where('grade_level', $gradeLevel)
                          ->wherePivot('status', 'active');
                })
                ->orderBy('name')
                ->get(['id', 'name', 'email', 'grade_level']);

            return response()->json([
                'success' => true,
                'data'    => $students,
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to fetch available students:', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch available students',
            ], 500);
        }
    }

    /**
     * Get student's enrollment history
     */
    public function getStudentEnrollments($studentId)
    {
        try {
            $enrollments = ClassEnrollment::where('student_id', $studentId)
                ->with('schoolClass')
                ->orderBy('enrollment_date', 'desc')
                ->get();

            return response()->json([
                'success' => true,
                'data'    => $enrollments,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch enrollment history',
            ], 500);
        }
    }

    /**
     * Get all available grades that have classes
     */
    public function getGrades()
    {
        try {
            $grades = SchoolClass::where('is_active', true)
                ->distinct()
                ->orderBy('grade_level')
                ->pluck('grade_level');

            return response()->json([
                'success' => true,
                'data'    => $grades,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch grades',
            ], 500);
        }
    }
}