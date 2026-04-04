<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ClassSchedule;
use App\Models\ClassSubject;
use App\Models\Period;
use App\Models\SchoolClass;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;

class ScheduleController extends Controller
{
    /**
     * Get today's schedule for current user
     */
   public function todaySchedule()
{
    try {
        /** @var \App\Models\User $user */
        $user = Auth::user();
        $today = Carbon::now()->format('l'); // Monday, Tuesday, etc.

        if ($user->hasRole('teacher')) {
            return $this->getTodayScheduleForTeacher($user, $today);
        } elseif ($user->hasRole('student')) {
            return $this->getTodayScheduleForStudent($user, $today);
        }

        // For admin/other roles: return empty schedule
        return response()->json([
            'success' => true,
            'data' => [
                'today' => $today,
                'date' => Carbon::now()->format('Y-m-d'),
                'schedule' => [],
                'message' => 'No classes scheduled. Admins can view schedules through class management.',
            ],
        ]);
    } catch (\Exception $e) {
        Log::error('Failed to fetch today schedule:', ['error' => $e->getMessage()]);
        return response()->json([
            'success' => false,
            'message' => 'Failed to fetch schedule',
        ], 500);
    }
}
    /**
     * Get weekly schedule for current user
     */
    public function weeklySchedule()
{
    try {
        /** @var \App\Models\User $user */
        $user = Auth::user();

        if ($user->hasRole('teacher')) {
            return $this->getWeeklyScheduleForTeacher($user);
        } elseif ($user->hasRole('student')) {
            return $this->getWeeklyScheduleForStudent($user);
        }

        // For admin/other roles: return empty schedule or all schedules
        return response()->json([
            'success' => true,
            'data' => [
                'schedule' => [],
                'days' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'],
                'message' => 'No personal schedule. Admins can view schedules through class management.',
            ],
        ]);
    } catch (\Exception $e) {
        Log::error('Failed to fetch weekly schedule:', ['error' => $e->getMessage()]);
        return response()->json([
            'success' => false,
            'message' => 'Failed to fetch schedule',
        ], 500);
    }
}

    /**
     * Create schedule for a class-subject
     */
    public function store(Request $request)
    {
        try {
            $validated = $request->validate([
                'class_subject_id' => 'required|exists:class_subjects,id',
                'period_id' => 'required|exists:periods,id',
                'day_of_week' => 'required|in:Monday,Tuesday,Wednesday,Thursday,Friday,Saturday,Sunday',
            ]);

            // Check if schedule already exists
            $existing = ClassSchedule::where('class_subject_id', $validated['class_subject_id'])
                ->where('period_id', $validated['period_id'])
                ->where('day_of_week', $validated['day_of_week'])
                ->first();

            if ($existing) {
                return response()->json([
                    'success' => false,
                    'message' => 'Schedule already exists for this time slot',
                ], 400);
            }

            $schedule = ClassSchedule::create($validated);
            $schedule->load(['classSubject.subject', 'classSubject.teacher', 'classSubject.schoolClass', 'period']);

            Log::info('Schedule created:', ['schedule_id' => $schedule->id]);

            return response()->json([
                'success' => true,
                'message' => 'Schedule created successfully',
                'data' => $schedule,
            ], 201);
        } catch (\Exception $e) {
            Log::error('Schedule creation failed:', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to create schedule: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Delete schedule
     */
    public function destroy($id)
    {
        try {
            $schedule = ClassSchedule::findOrFail($id);
            $schedule->delete();

            Log::info('Schedule deleted:', ['schedule_id' => $id]);

            return response()->json([
                'success' => true,
                'message' => 'Schedule deleted successfully',
            ]);
        } catch (\Exception $e) {
            Log::error('Schedule deletion failed:', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete schedule',
            ], 500);
        }
    }

    /**
     * Get schedule for a specific class
     */
    public function getClassSchedule($classId)
    {
        try {
            $class = SchoolClass::findOrFail($classId);

            $schedules = ClassSchedule::whereHas('classSubject', function ($query) use ($classId) {
                $query->where('class_id', $classId);
            })
                ->with(['classSubject.subject', 'classSubject.teacher', 'period'])
                ->get()
                ->groupBy('day_of_week')
                ->map(function ($daySchedules) {
                    return $daySchedules->sortBy('period.start_time')->values();
                });

            return response()->json([
                'success' => true,
                'data' => [
                    'class' => $class,
                    'schedule' => $schedules,
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch class schedule:', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch class schedule',
            ], 500);
        }
    }

    /**
     * Get all periods
     */
    public function getPeriods()
    {
        try {
            $periods = Period::orderBy('start_time')->get();

            return response()->json([
                'success' => true,
                'data' => $periods,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch periods',
            ], 500);
        }
    }

    // ========== PRIVATE HELPER METHODS ==========

    private function getTodayScheduleForTeacher($user, $today)
    {
        $schedules = ClassSchedule::whereHas('classSubject', function ($query) use ($user) {
            $query->where('teacher_id', $user->id);
        })
            ->where('day_of_week', $today)
            ->with(['classSubject.schoolClass', 'classSubject.subject', 'period'])
            ->get()
            ->sortBy('period.start_time')
            ->values();

        return response()->json([
            'success' => true,
            'data' => [
                'today' => $today,
                'date' => Carbon::now()->format('Y-m-d'),
                'schedule' => $schedules,
            ],
        ]);
    }

    private function getTodayScheduleForStudent($user, $today)
    {
        // Get student's enrolled classes
        $enrolledClasses = $user->enrolledClasses()->pluck('classes.id');

        if ($enrolledClasses->isEmpty()) {
            return response()->json([
                'success' => true,
                'data' => [
                    'today' => $today,
                    'date' => Carbon::now()->format('Y-m-d'),
                    'schedule' => [],
                    'message' => 'You are not enrolled in any classes',
                ],
            ]);
        }

        $schedules = ClassSchedule::whereHas('classSubject', function ($query) use ($enrolledClasses) {
            $query->whereIn('class_id', $enrolledClasses);
        })
            ->where('day_of_week', $today)
            ->with(['classSubject.schoolClass', 'classSubject.subject', 'classSubject.teacher', 'period'])
            ->get()
            ->sortBy('period.start_time')
            ->values();

        return response()->json([
            'success' => true,
            'data' => [
                'today' => $today,
                'date' => Carbon::now()->format('Y-m-d'),
                'schedule' => $schedules,
            ],
        ]);
    }

    private function getWeeklyScheduleForTeacher($user)
    {
        $schedules = ClassSchedule::whereHas('classSubject', function ($query) use ($user) {
            $query->where('teacher_id', $user->id);
        })
            ->with(['classSubject.schoolClass', 'classSubject.subject', 'period'])
            ->get()
            ->groupBy('day_of_week')
            ->map(function ($daySchedules) {
                return $daySchedules->sortBy('period.start_time')->values();
            });

        return response()->json([
            'success' => true,
            'data' => [
                'schedule' => $schedules,
                'days' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'],
            ],
        ]);
    }

    private function getWeeklyScheduleForStudent($user)
    {
        $enrolledClasses = $user->enrolledClasses()->pluck('classes.id');

        if ($enrolledClasses->isEmpty()) {
            return response()->json([
                'success' => true,
                'data' => [
                    'schedule' => [],
                    'message' => 'You are not enrolled in any classes',
                ],
            ]);
        }

        $schedules = ClassSchedule::whereHas('classSubject', function ($query) use ($enrolledClasses) {
            $query->whereIn('class_id', $enrolledClasses);
        })
            ->with(['classSubject.schoolClass', 'classSubject.subject', 'classSubject.teacher', 'period'])
            ->get()
            ->groupBy('day_of_week')
            ->map(function ($daySchedules) {
                return $daySchedules->sortBy('period.start_time')->values();
            });

        return response()->json([
            'success' => true,
            'data' => [
                'schedule' => $schedules,
                'days' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'],
            ],
        ]);
    }
}