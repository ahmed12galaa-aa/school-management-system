<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\RoleController;
use App\Http\Controllers\Api\PermissionController;
use App\Http\Controllers\Api\ParentStudentController;
use App\Http\Controllers\Api\RoleSwitchController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\RegistrationController;
use App\Http\Controllers\Api\QuickRegistrationController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\SubjectController;
use App\Http\Controllers\Api\ClassController;
use App\Http\Controllers\Api\ScheduleController;
use App\Http\Controllers\Api\EnrollmentController;
use App\Http\Controllers\Api\AttendanceController;
use App\Http\Controllers\Api\TeacherRegistrationController;
use App\Http\Controllers\Api\TeacherAssignmentController;

/*
|--------------------------------------------------------------------------
| Public Routes (No Authentication Required)
|--------------------------------------------------------------------------
*/

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

Route::get('/permissions', [PermissionController::class, 'index']);
Route::get('/permissions-categories', [PermissionController::class, 'categories']);
Route::get('/roles', [RoleController::class, 'index']);

Route::prefix('registration')->group(function () {
    Route::get('/validate/{token}', [RegistrationController::class, 'validateToken'])
        ->name('registration.validate');
    Route::post('/activate/{token}', [RegistrationController::class, 'activateAccount'])
        ->name('registration.activate');
});

/*
|--------------------------------------------------------------------------
| Protected Routes (Authentication Required)
|--------------------------------------------------------------------------
*/

Route::middleware('auth:sanctum')->group(function () {

    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/refresh', [AuthController::class, 'refresh']);

    Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');

    Route::prefix('roles')->group(function () {
        Route::get('/available', [RoleSwitchController::class, 'getAvailableRoles']);
        Route::post('/switch', [RoleSwitchController::class, 'switchRole']);
        Route::get('/current', [RoleSwitchController::class, 'getCurrentRole']);
    });

    Route::middleware('role:parent')->prefix('parent')->group(function () {
        Route::get('/my-children', [ParentStudentController::class, 'getMyChildren'])->name('parent.children');
        Route::get('/student/{id}/details', [ParentStudentController::class, 'getStudentDetails'])->name('parent.student.details');
        Route::post('/view-as-student', [ParentStudentController::class, 'viewAsStudent'])->name('parent.impersonate');
        Route::post('/exit-impersonation', [ParentStudentController::class, 'exitImpersonation'])->name('parent.exit.impersonation');
        Route::get('/impersonated-student-data', [ParentStudentController::class, 'getImpersonatedStudentData'])->name('parent.impersonated.data');
        Route::get('/dashboard', function () {
            return response()->json(['message' => 'Parent Dashboard']);
        })->name('parent.dashboard');
    });

    Route::middleware('role:student')->prefix('student')->group(function () {
        Route::get('/dashboard', function () {
            return response()->json(['message' => 'Student Dashboard']);
        })->name('student.dashboard');
    });

    Route::middleware('role:teacher')->prefix('teacher')->group(function () {
        Route::get('/dashboard', function () {
            return response()->json(['message' => 'Teacher Dashboard']);
        })->name('teacher.dashboard');
    });

    Route::get('/admin/dashboard', function () {
        return response()->json(['message' => 'Admin Dashboard']);
    })->middleware('role:admin')->name('admin.dashboard');

    /*
    |----------------------------------------------------------------------
    | Role Management
    |----------------------------------------------------------------------
    */
    Route::prefix('admin/roles')->middleware('permission:view-roles')->group(function () {
        Route::post('/', [RoleController::class, 'store'])->middleware('permission:create-role')->name('roles.store');
        Route::get('/{id}', [RoleController::class, 'show'])->name('roles.show');
        Route::match(['post', 'put'], '/{id}', [RoleController::class, 'update'])->middleware('permission:edit-role')->name('roles.update');
        Route::delete('/{id}', [RoleController::class, 'destroy'])->middleware('permission:delete-role')->name('roles.destroy');
        Route::post('/{id}/permissions', [RoleController::class, 'assignPermissions'])->middleware('permission:edit-role')->name('roles.permissions');
    });

    /*
    |----------------------------------------------------------------------
    | Permission Management
    |----------------------------------------------------------------------
    */
    Route::prefix('admin/permissions')->middleware('permission:manage-permissions')->group(function () {
        Route::post('/', [PermissionController::class, 'store'])->name('permissions.store');
        Route::get('/{id}', [PermissionController::class, 'show'])->name('permissions.show');
        Route::match(['post', 'put'], '/{id}', [PermissionController::class, 'update'])->name('permissions.update');
        Route::delete('/{id}', [PermissionController::class, 'destroy'])->name('permissions.destroy');
    });

    /*
    |----------------------------------------------------------------------
    | User Management
    |----------------------------------------------------------------------
    */
    Route::prefix('admin/users')->middleware('permission:view-users')->group(function () {
        Route::get('/', [UserController::class, 'index'])->name('admin.users.index');
        Route::post('/', [UserController::class, 'store'])->middleware('permission:create-user')->name('admin.users.store');
        Route::get('/{id}', [UserController::class, 'show'])->name('admin.users.show');
        Route::match(['post', 'put'], '/{id}', [UserController::class, 'update'])->middleware('permission:edit-user')->name('admin.users.update');
        Route::delete('/{id}', [UserController::class, 'destroy'])->middleware('permission:delete-user')->name('admin.users.destroy');
        Route::post('/{id}/roles', [UserController::class, 'assignRoles'])->middleware('permission:edit-user')->name('admin.users.roles');
        Route::post('/{id}/link-students', [UserController::class, 'linkParentToStudents'])->name('admin.users.link.students');
        Route::post('/{id}/link-children', [UserController::class, 'linkParentToStudents'])->name('admin.users.link.children');
        Route::get('/{id}/children', [UserController::class, 'getChildren'])->name('admin.users.children');
        Route::get('/students/all', [UserController::class, 'getStudents'])->name('admin.users.students');
        Route::post('/{id}/toggle-status', [UserController::class, 'toggleStatus'])->name('admin.users.toggle.status');
        Route::post('/{id}/generate-registration-link', [UserController::class, 'generateRegistrationLink'])->name('admin.users.generate.link');
    });

    Route::prefix('users')->middleware('permission:view-users')->group(function () {
        Route::get('/', [UserController::class, 'index'])->name('users.index');
        Route::post('/', [UserController::class, 'store'])->middleware('permission:create-user')->name('users.store');
        Route::get('/{id}', [UserController::class, 'show'])->name('users.show');
        Route::match(['post', 'put'], '/{id}', [UserController::class, 'update'])->middleware('permission:edit-user')->name('users.update');
        Route::delete('/{id}', [UserController::class, 'destroy'])->middleware('permission:delete-user')->name('users.destroy');
        Route::post('/{id}/roles', [UserController::class, 'assignRoles'])->middleware('permission:edit-user')->name('users.roles');
        Route::post('/{id}/link-students', [UserController::class, 'linkParentToStudents'])->name('users.link.students');
        Route::post('/{id}/link-children', [UserController::class, 'linkParentToStudents'])->name('users.link.children');
        Route::get('/{id}/children', [UserController::class, 'getChildren'])->name('users.children');
        Route::post('/{id}/toggle-status', [UserController::class, 'toggleStatus'])->name('users.toggle.status');
        Route::post('/{id}/generate-registration-link', [UserController::class, 'generateRegistrationLink'])->name('users.generate.link');
    });

    Route::get('/students', [UserController::class, 'getStudents'])
        ->middleware('permission:view-users')
        ->name('users.students.all');

    Route::prefix('parent-student')->middleware('role:admin')->group(function () {
        Route::post('/link', [ParentStudentController::class, 'linkParentToStudent'])->name('parent.student.link');
        Route::post('/unlink', [ParentStudentController::class, 'unlinkParentFromStudent'])->name('parent.student.unlink');
    });

    Route::post('/admin/quick-registration', [QuickRegistrationController::class, 'registerFamily'])
        ->middleware('permission:quick-registration')
        ->name('admin.quick.registration');

    /*
    |----------------------------------------------------------------------
    | Subject Routes
    |----------------------------------------------------------------------
    */
    Route::prefix('subjects')->middleware('permission:view-subjects')->group(function () {
        Route::get('/', [SubjectController::class, 'index'])->name('subjects.index');
        Route::get('/{id}', [SubjectController::class, 'show'])->name('subjects.show');
        Route::post('/', [SubjectController::class, 'store'])->middleware('permission:manage-subjects')->name('subjects.store');
        Route::put('/{id}', [SubjectController::class, 'update'])->middleware('permission:manage-subjects')->name('subjects.update');
        Route::delete('/{id}', [SubjectController::class, 'destroy'])->middleware('permission:manage-subjects')->name('subjects.destroy');
    });

    /*
    |----------------------------------------------------------------------
    | Class Routes
    |----------------------------------------------------------------------
    */
    Route::prefix('classes')->middleware('permission:view-classes')->group(function () {
        Route::get('/', [ClassController::class, 'index'])->name('classes.index');
        Route::get('/my-classes', [ClassController::class, 'myClasses'])->name('classes.my');
        Route::get('/{id}', [ClassController::class, 'show'])->name('classes.show');
        Route::get('/{id}/roster', [ClassController::class, 'roster'])->name('classes.roster');
        Route::post('/', [ClassController::class, 'store'])->middleware('permission:create-class')->name('classes.store');
        Route::put('/{id}', [ClassController::class, 'update'])->middleware('permission:edit-class')->name('classes.update');
        Route::delete('/{id}', [ClassController::class, 'destroy'])->middleware('permission:delete-class')->name('classes.destroy');
        Route::post('/{id}/assign-subject', [ClassController::class, 'assignSubject'])->middleware('permission:assign-teachers')->name('classes.assign.subject');
        Route::delete('/{classId}/subjects/{subjectId}', [ClassController::class, 'removeSubject'])->middleware('permission:assign-teachers')->name('classes.remove.subject');
    });

    /*
    |----------------------------------------------------------------------
    | Schedule Routes
    |----------------------------------------------------------------------
    */
    Route::prefix('schedules')->middleware('permission:view-schedule')->group(function () {
        Route::get('/today', [ScheduleController::class, 'todaySchedule'])->name('schedules.today');
        Route::get('/weekly', [ScheduleController::class, 'weeklySchedule'])->name('schedules.weekly');
        Route::get('/class/{classId}', [ScheduleController::class, 'getClassSchedule'])->name('schedules.class');
        Route::get('/periods', [ScheduleController::class, 'getPeriods'])->name('schedules.periods');
        Route::post('/', [ScheduleController::class, 'store'])->middleware('permission:manage-schedule')->name('schedules.store');
        Route::delete('/{id}', [ScheduleController::class, 'destroy'])->middleware('permission:manage-schedule')->name('schedules.destroy');
    });

    /*
    |----------------------------------------------------------------------
    | Enrollment Routes
    |----------------------------------------------------------------------
    */
    Route::prefix('enrollments')->group(function () {
        // View routes - requires view-enrollments
        Route::get('/grades', [EnrollmentController::class, 'getGrades'])
            ->middleware('permission:view-enrollments')
            ->name('enrollments.grades');

        Route::get('/grade/{gradeLevel}', [EnrollmentController::class, 'getEnrollmentsByGrade'])
            ->middleware('permission:view-enrollments')
            ->name('enrollments.by.grade');

        Route::get('/student/{studentId}', [EnrollmentController::class, 'getStudentEnrollments'])
            ->middleware('permission:view-enrollments')
            ->name('enrollments.student');

        // Action routes - requires enroll-students
        Route::get('/available/{gradeLevel}', [EnrollmentController::class, 'getAvailableStudents'])
            ->middleware('permission:enroll-students')
            ->name('enrollments.available');

        Route::post('/', [EnrollmentController::class, 'enrollStudent'])
            ->middleware('permission:enroll-students')
            ->name('enrollments.store');

        Route::post('/auto-enroll', [EnrollmentController::class, 'autoEnroll'])
            ->middleware('permission:enroll-students')
            ->name('enrollments.auto');

        Route::post('/transfer', [EnrollmentController::class, 'transferStudent'])
            ->middleware('permission:enroll-students')
            ->name('enrollments.transfer');

        Route::delete('/{id}', [EnrollmentController::class, 'unenrollStudent'])
            ->middleware('permission:enroll-students')
            ->name('enrollments.destroy');

        Route::put('/{id}/status', [EnrollmentController::class, 'updateStatus'])
            ->middleware('permission:enroll-students')
            ->name('enrollments.status');
    });

    /*
    |----------------------------------------------------------------------
    | Attendance Routes
    |----------------------------------------------------------------------
    */
    Route::prefix('attendance')->group(function () {
        Route::post('/mark', [AttendanceController::class, 'markAttendance'])
            ->middleware('permission:mark-attendance')
            ->name('attendance.mark');
        Route::get('/class/{classId}', [AttendanceController::class, 'getClassAttendance'])
            ->middleware('permission:view-attendance')
            ->name('attendance.class');
        Route::get('/student/{studentId}', [AttendanceController::class, 'getStudentAttendance'])
            ->middleware('permission:view-attendance')
            ->name('attendance.student');
        Route::get('/my-attendance', [AttendanceController::class, 'myAttendance'])
            ->name('attendance.my');
        Route::get('/calendar/{studentId}', [AttendanceController::class, 'getAttendanceCalendar'])
            ->middleware('permission:view-attendance')
            ->name('attendance.calendar');
        Route::get('/today-summary', [AttendanceController::class, 'todaySummary'])
            ->middleware('permission:manage-attendance')
            ->name('attendance.today.summary');
        Route::get('/absent-today', [AttendanceController::class, 'getAbsentToday'])
            ->middleware('permission:manage-attendance')
            ->name('attendance.absent.today');
    });

    /*
    |----------------------------------------------------------------------
    | Teacher Registration Routes
    |----------------------------------------------------------------------
    */
    Route::prefix('teachers')->group(function () {
        Route::get('/form-data', [TeacherRegistrationController::class, 'getFormData'])
            ->middleware('permission:view-classes')
            ->name('teachers.form-data');
        Route::get('/', [TeacherRegistrationController::class, 'getTeachers'])
            ->middleware('permission:view-teachers')
            ->name('teachers.index');
        Route::post('/register', [TeacherRegistrationController::class, 'registerTeacher'])
            ->middleware('permission:register-teacher')
            ->name('teachers.register');
        Route::post('/generate-email', [TeacherRegistrationController::class, 'generateEmail'])
            ->middleware('permission:register-teacher')
            ->name('teachers.generate-email');
    });

    /*
    |----------------------------------------------------------------------
    | Teacher Assignment Routes
    |----------------------------------------------------------------------
    */
    Route::prefix('teacher-assignments')->group(function () {
        Route::get('/form-data', [TeacherAssignmentController::class, 'getAssignmentFormData'])
            ->middleware('permission:view-teacher-assignments')
            ->name('teacher-assignments.form-data');
        Route::get('/', [TeacherAssignmentController::class, 'index'])
            ->middleware('permission:view-teacher-assignments')
            ->name('teacher-assignments.index');
        Route::get('/{id}', [TeacherAssignmentController::class, 'show'])
            ->middleware('permission:view-teacher-assignments')
            ->name('teacher-assignments.show');
        Route::post('/{id}/add', [TeacherAssignmentController::class, 'addAssignment'])
            ->middleware('permission:edit-teacher-assignments')
            ->name('teacher-assignments.add');
        Route::delete('/{id}/remove', [TeacherAssignmentController::class, 'removeAssignment'])
            ->middleware('permission:delete-teacher-assignments')
            ->name('teacher-assignments.remove');
    });

    /*
    |----------------------------------------------------------------------
    | Shared Routes
    |----------------------------------------------------------------------
    */
    Route::get('/my-children', [ParentStudentController::class, 'getMyChildren'])
        ->middleware('role:parent')
        ->name('shared.my.children');
    Route::get('/student/{id}/details', [ParentStudentController::class, 'getStudentDetails'])
        ->middleware('role:parent,admin')
        ->name('shared.student.details');
});

/*
|--------------------------------------------------------------------------
| Fallback Route
|--------------------------------------------------------------------------
*/
Route::fallback(function () {
    return response()->json([
        'success' => false,
        'message' => 'API endpoint not found',
    ], 404);
});