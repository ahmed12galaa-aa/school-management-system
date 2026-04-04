<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\SchoolClass;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;

class AttendanceController extends Controller
{
    /**
     * Mark attendance for students
     */
    public function markAttendance(Request $request)
    {
        try {
            $validated = $request->validate([
                'class_id' => 'required|exists:classes,id',
                'date' => 'required|date',
                'attendances' => 'required|array',
                'attendances.*.student_id' => 'required|exists:users,id',
                'attendances.*.status' => 'required|in:present,absent,late,excused',
                'attendances.*.notes' => 'nullable|string|max:500',
            ]);

            /** @var User $markedBy */
            $markedBy = Auth::user();
            $results = [];
            $errors = [];

            foreach ($validated['attendances'] as $attendanceData) {
                try {
                    // Check if attendance already exists
                    $existing = Attendance::where('student_id', $attendanceData['student_id'])
                        ->where('class_id', $validated['class_id'])
                        ->where('date', $validated['date'])
                        ->first();

                    if ($existing) {
                        // Update existing attendance
                        $existing->update([
                            'status' => $attendanceData['status'],
                            'notes' => $attendanceData['notes'] ?? null,
                            'marked_by' => $markedBy->id,
                        ]);
                        $results[] = $existing;
                    } else {
                        // Create new attendance
                        $attendance = Attendance::create([
                            'student_id' => $attendanceData['student_id'],
                            'class_id' => $validated['class_id'],
                            'date' => $validated['date'],
                            'status' => $attendanceData['status'],
                            'notes' => $attendanceData['notes'] ?? null,
                            'marked_by' => $markedBy->id,
                        ]);
                        $results[] = $attendance;
                    }
                } catch (\Exception $e) {
                    $errors[] = [
                        'student_id' => $attendanceData['student_id'],
                        'error' => $e->getMessage(),
                    ];
                }
            }

            Log::info('Attendance marked:', [
                'class_id' => $validated['class_id'],
                'date' => $validated['date'],
                'marked_by' => $markedBy->id,
                'count' => count($results),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Attendance marked successfully',
                'data' => [
                    'marked' => count($results),
                    'errors' => count($errors),
                    'results' => $results,
                    'error_details' => $errors,
                ],
            ], 201);
        } catch (\Exception $e) {
            Log::error('Attendance marking failed:', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to mark attendance: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get attendance for a class on a specific date
     */
   public function getClassAttendance(Request $request, $classId)
{
    try {
        $date = $request->input('date', now()->format('Y-m-d'));
        $perPage = $request->input('per_page', 30); // Default 30 students per page
        $perPage = min($perPage, 100); // Max 100 per page

        $class = SchoolClass::findOrFail($classId);

        // Get attendance records for this date
        $attendances = Attendance::where('class_id', $classId)
            ->where('date', $date)
            ->with(['student', 'markedBy'])
            ->get()
            ->keyBy('student_id');

        // Get paginated students
        $studentsQuery = $class->students();
        
        // Search by name
        if ($request->has('search')) {
            $search = $request->search;
            $studentsQuery->where('name', 'like', "%{$search}%");
        }

        $studentsPaginated = $studentsQuery->paginate($perPage);

        // Prepare student list with attendance status
        $studentAttendance = $studentsPaginated->getCollection()->map(function ($student) use ($attendances) {
            $attendance = $attendances->get($student->id);
            return [
                'student' => $student,
                'status' => $attendance ? $attendance->status : null,
                'notes' => $attendance ? $attendance->notes : null,
                'marked_by' => $attendance ? $attendance->markedBy : null,
                'marked_at' => $attendance ? $attendance->created_at : null,
            ];
        });

        // Calculate summary
        $summary = [
            'total' => $class->students->count(),
            'present' => $attendances->where('status', 'present')->count(),
            'absent' => $attendances->where('status', 'absent')->count(),
            'late' => $attendances->where('status', 'late')->count(),
            'excused' => $attendances->where('status', 'excused')->count(),
            'not_marked' => $class->students->count() - $attendances->count(),
        ];

        return response()->json([
            'success' => true,
            'data' => [
                'class' => $class,
                'date' => $date,
                'students' => $studentAttendance,
                'summary' => $summary,
                'pagination' => [
                    'current_page' => $studentsPaginated->currentPage(),
                    'last_page' => $studentsPaginated->lastPage(),
                    'per_page' => $studentsPaginated->perPage(),
                    'total' => $studentsPaginated->total(),
                    'from' => $studentsPaginated->firstItem(),
                    'to' => $studentsPaginated->lastItem(),
                ],
            ],
        ]);
    } catch (\Exception $e) {
        Log::error('Failed to fetch class attendance:', ['error' => $e->getMessage()]);
        return response()->json([
            'success' => false,
            'message' => 'Failed to fetch attendance',
        ], 500);
    }
}

    /**
     * Get attendance for a specific student
     */
    public function getStudentAttendance($studentId)
    {
        try {
            $student = User::findOrFail($studentId);

            // Get attendance records for current month
            $startDate = now()->startOfMonth()->format('Y-m-d');
            $endDate = now()->endOfMonth()->format('Y-m-d');

            $attendances = Attendance::where('student_id', $studentId)
                ->whereBetween('date', [$startDate, $endDate])
                ->with(['schoolClass', 'markedBy'])
                ->orderBy('date', 'desc')
                ->get();

            // Calculate statistics
            $stats = [
                'total_days' => $attendances->count(),
                'present' => $attendances->where('status', 'present')->count(),
                'absent' => $attendances->where('status', 'absent')->count(),
                'late' => $attendances->where('status', 'late')->count(),
                'excused' => $attendances->where('status', 'excused')->count(),
            ];

            $stats['attendance_rate'] = $stats['total_days'] > 0
                ? round(($stats['present'] / $stats['total_days']) * 100, 2)
                : 0;

            return response()->json([
                'success' => true,
                'data' => [
                    'student' => $student,
                    'period' => [
                        'start' => $startDate,
                        'end' => $endDate,
                    ],
                    'statistics' => $stats,
                    'records' => $attendances,
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch student attendance:', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch student attendance',
            ], 500);
        }
    }

    /**
     * Get my attendance (for logged-in student)
     */
    public function myAttendance()
    {
        try {
            /** @var User $user */
            $user = Auth::user();

            if (!$user->hasRole('student')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Only students can view their attendance',
                ], 403);
            }

            return $this->getStudentAttendance($user->id);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch your attendance',
            ], 500);
        }
    }

    /**
     * Get attendance calendar for student (monthly view)
     */
    public function getAttendanceCalendar(Request $request, $studentId)
    {
        try {
            $year = $request->input('year', now()->year);
            $month = $request->input('month', now()->month);

            $startDate = Carbon::create($year, $month, 1)->startOfMonth();
            $endDate = Carbon::create($year, $month, 1)->endOfMonth();

            $attendances = Attendance::where('student_id', $studentId)
                ->whereBetween('date', [$startDate->format('Y-m-d'), $endDate->format('Y-m-d')])
                ->get()
                ->keyBy(function ($item) {
                    return $item->date->format('Y-m-d');
                });

            // Create calendar array
            $calendar = [];
            $currentDate = $startDate->copy();

            while ($currentDate <= $endDate) {
                $dateKey = $currentDate->format('Y-m-d');
                $attendance = $attendances->get($dateKey);

                $calendar[] = [
                    'date' => $dateKey,
                    'day' => $currentDate->format('d'),
                    'day_name' => $currentDate->format('l'),
                    'is_weekend' => $currentDate->isWeekend(),
                    'status' => $attendance ? $attendance->status : null,
                    'notes' => $attendance ? $attendance->notes : null,
                ];

                $currentDate->addDay();
            }

            return response()->json([
                'success' => true,
                'data' => [
                    'year' => $year,
                    'month' => $month,
                    'month_name' => $startDate->format('F'),
                    'calendar' => $calendar,
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch attendance calendar:', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch attendance calendar',
            ], 500);
        }
    }

    /**
     * Get today's attendance summary for principal
     */
    public function todaySummary()
    {
        try {
            /** @var User $user */
            $user = Auth::user();
            $today = now()->format('Y-m-d');

            // Get managed grades for principal
            $managedGrades = $user->managedGrades()->pluck('grade_level');

            if ($managedGrades->isEmpty()) {
                return response()->json([
                    'success' => false,
                    'message' => 'No grades assigned to you',
                ], 403);
            }

            // Get classes for managed grades
            $classes = SchoolClass::whereIn('grade_level', $managedGrades)
                ->where('is_active', true)
                ->with(['students'])
                ->get();

            $summary = $classes->map(function ($class) use ($today) {
                $totalStudents = $class->students->count();
                $attendances = Attendance::where('class_id', $class->id)
                    ->where('date', $today)
                    ->get();

                $present = $attendances->where('status', 'present')->count();
                $absent = $attendances->where('status', 'absent')->count();

                return [
                    'class' => $class,
                    'total_students' => $totalStudents,
                    'present' => $present,
                    'absent' => $absent,
                    'not_marked' => $totalStudents - $attendances->count(),
                    'attendance_rate' => $totalStudents > 0 ? round(($present / $totalStudents) * 100, 2) : 0,
                ];
            });

            return response()->json([
                'success' => true,
                'data' => [
                    'date' => $today,
                    'classes' => $summary,
                    'total_summary' => [
                        'total_students' => $summary->sum('total_students'),
                        'present' => $summary->sum('present'),
                        'absent' => $summary->sum('absent'),
                        'not_marked' => $summary->sum('not_marked'),
                    ],
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch today attendance summary:', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch attendance summary',
            ], 500);
        }
    }

    /**
     * Get absent students for today
     */
    public function getAbsentToday()
    {
        try {
            $today = now()->format('Y-m-d');

            $absentStudents = Attendance::where('date', $today)
                ->where('status', 'absent')
                ->with(['student', 'schoolClass'])
                ->get();

            return response()->json([
                'success' => true,
                'data' => [
                    'date' => $today,
                    'count' => $absentStudents->count(),
                    'students' => $absentStudents,
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch absent students',
            ], 500);
        }
    }
}