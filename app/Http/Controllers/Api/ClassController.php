<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SchoolClass;
use App\Models\ClassSubject;
use App\Models\User;
use App\Models\Subject;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ClassController extends Controller
{
    /**
     * Get all classes with pagination
     */
    public function index(Request $request)
    {
        try {
            $perPage = $request->input('per_page', 20); // Default 20 per page
            $perPage = min($perPage, 100); // Max 100 per page

            $query = SchoolClass::with(['classSubjects.subject', 'classSubjects.teacher']);

            // Filter by grade level
            if ($request->has('grade_level')) {
                $query->where('grade_level', $request->grade_level);
            }

            // Filter by academic year
            if ($request->has('academic_year')) {
                $query->where('academic_year', $request->academic_year);
            }

            // Filter by active status
            if ($request->has('is_active')) {
                $query->where('is_active', $request->is_active);
            }

            // Search by name
            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('section', 'like', "%{$search}%")
                      ->orWhere('room_number', 'like', "%{$search}%");
                });
            }

            $classes = $query->orderBy('grade_level')
                ->orderBy('section')
                ->paginate($perPage);

            return response()->json([
                'success' => true,
                'data' => $classes->items(),
                'pagination' => [
                    'current_page' => $classes->currentPage(),
                    'last_page' => $classes->lastPage(),
                    'per_page' => $classes->perPage(),
                    'total' => $classes->total(),
                    'from' => $classes->firstItem(),
                    'to' => $classes->lastItem(),
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch classes:', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch classes',
            ], 500);
        }
    }

    /**
     * Get classes for logged-in teacher
     */
    public function myClasses()
    {
        try {
            /** @var User $user */
            $user = Auth::user();

            $classes = ClassSubject::with(['schoolClass', 'subject'])
                ->where('teacher_id', $user->id)
                ->get()
                ->groupBy('class_id')
                ->map(function ($classSubjects) {
                    $firstClass = $classSubjects->first();
                    return [
                        'class' => $firstClass->schoolClass,
                        'subjects' => $classSubjects->map(function ($cs) {
                            return [
                                'id' => $cs->subject->id,
                                'name' => $cs->subject->name,
                                'code' => $cs->subject->code,
                                'color' => $cs->subject->color,
                            ];
                        })->values(),
                    ];
                })
                ->values();

            return response()->json([
                'success' => true,
                'data' => $classes,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch teacher classes:', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch your classes',
            ], 500);
        }
    }

    /**
     * Get single class with details
     */
    public function show($id)
    {
        try {
            $class = SchoolClass::with([
                'classSubjects.subject',
                'classSubjects.teacher',
                'classSubjects.schedules.period',
                'students',
            ])->findOrFail($id);

            return response()->json([
                'success' => true,
                'data' => $class,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Class not found',
            ], 404);
        }
    }

    /**
     * Create new class
     */
    public function store(Request $request)
    {
        try {
            $validated = $request->validate([
                'name' => 'required|string|max:255',
                'grade_level' => 'required|integer|min:1|max:12',
                'section' => 'nullable|string|max:50',
                'capacity' => 'required|integer|min:1|max:100',
                'room_number' => 'nullable|string|max:50',
                'academic_year' => 'nullable|string|max:20',
            ]);

            $class = SchoolClass::create($validated);

            Log::info('Class created:', ['class_id' => $class->id, 'user_id' => Auth::id()]);

            return response()->json([
                'success' => true,
                'message' => 'Class created successfully',
                'data' => $class,
            ], 201);
        } catch (\Exception $e) {
            Log::error('Class creation failed:', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to create class: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Update class
     */
    public function update(Request $request, $id)
    {
        try {
            $class = SchoolClass::findOrFail($id);

            $validated = $request->validate([
                'name' => 'required|string|max:255',
                'grade_level' => 'required|integer|min:1|max:12',
                'section' => 'nullable|string|max:50',
                'capacity' => 'required|integer|min:1|max:100',
                'room_number' => 'nullable|string|max:50',
                'academic_year' => 'nullable|string|max:20',
                'is_active' => 'boolean',
            ]);

            $class->update($validated);

            Log::info('Class updated:', ['class_id' => $class->id, 'user_id' => Auth::id()]);

            return response()->json([
                'success' => true,
                'message' => 'Class updated successfully',
                'data' => $class,
            ]);
        } catch (\Exception $e) {
            Log::error('Class update failed:', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to update class: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Delete class
     */
    public function destroy($id)
    {
        try {
            $class = SchoolClass::findOrFail($id);

            // Check if class has students
            if ($class->current_enrollment > 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot delete class with enrolled students',
                ], 400);
            }

            $class->delete();

            Log::info('Class deleted:', ['class_id' => $id, 'user_id' => Auth::id()]);

            return response()->json([
                'success' => true,
                'message' => 'Class deleted successfully',
            ]);
        } catch (\Exception $e) {
            Log::error('Class deletion failed:', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete class: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Assign subject and teacher to class
     */
    public function assignSubject(Request $request, $id)
    {
        try {
            $class = SchoolClass::findOrFail($id);

            $validated = $request->validate([
                'subject_id' => 'required|exists:subjects,id',
                'teacher_id' => 'required|exists:users,id',
            ]);

            // Verify teacher has teacher role
            $teacher = User::findOrFail($validated['teacher_id']);
            if (!$teacher->hasRole('teacher')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Selected user is not a teacher',
                ], 400);
            }

            // Check if subject already assigned to this class
            $existing = ClassSubject::where('class_id', $id)
                ->where('subject_id', $validated['subject_id'])
                ->first();

            if ($existing) {
                return response()->json([
                    'success' => false,
                    'message' => 'Subject already assigned to this class',
                ], 400);
            }

            $classSubject = ClassSubject::create([
                'class_id' => $id,
                'subject_id' => $validated['subject_id'],
                'teacher_id' => $validated['teacher_id'],
            ]);

            $classSubject->load(['subject', 'teacher']);

            Log::info('Subject assigned to class:', [
                'class_id' => $id,
                'subject_id' => $validated['subject_id'],
                'teacher_id' => $validated['teacher_id'],
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Subject assigned successfully',
                'data' => $classSubject,
            ], 201);
        } catch (\Exception $e) {
            Log::error('Subject assignment failed:', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to assign subject: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Remove subject from class
     */
    public function removeSubject($classId, $subjectId)
    {
        try {
            $classSubject = ClassSubject::where('class_id', $classId)
                ->where('subject_id', $subjectId)
                ->firstOrFail();

            $classSubject->delete();

            Log::info('Subject removed from class:', [
                'class_id' => $classId,
                'subject_id' => $subjectId,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Subject removed successfully',
            ]);
        } catch (\Exception $e) {
            Log::error('Subject removal failed:', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to remove subject: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get class roster (students) with pagination
     */
    public function roster(Request $request, $id)
    {
        try {
            $perPage = $request->input('per_page', 30);
            $perPage = min($perPage, 100);

            $class = SchoolClass::findOrFail($id);

            $studentsQuery = $class->students();

            // Search by name
            if ($request->has('search')) {
                $search = $request->search;
                $studentsQuery->where('name', 'like', "%{$search}%");
            }

            $students = $studentsQuery->orderBy('name')->paginate($perPage);

            return response()->json([
                'success' => true,
                'data' => [
                    'class' => $class,
                    'students' => $students->items(),
                    'total_students' => $class->students->count(),
                    'available_spots' => $class->availableSpots(),
                    'pagination' => [
                        'current_page' => $students->currentPage(),
                        'last_page' => $students->lastPage(),
                        'per_page' => $students->perPage(),
                        'total' => $students->total(),
                        'from' => $students->firstItem(),
                        'to' => $students->lastItem(),
                    ],
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch class roster',
            ], 500);
        }
    }
}