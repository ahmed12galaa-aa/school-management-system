<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Support\Str;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'last_login_at',
        'is_active',
        'registration_token',
        'token_expires_at',
        'token_used',
        'phone',
        'address',
        'emergency_contact',
        'grade_level',
        'blood_type',
        'date_of_birth',
        'gender',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'registration_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at'     => 'datetime',
            'token_expires_at'  => 'datetime',
            'date_of_birth'     => 'date',
            'password'          => 'hashed',
            'is_active'         => 'boolean',
            'token_used'        => 'boolean',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Role & Permission Methods
    |--------------------------------------------------------------------------
    */

    public function roles(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_user')->withTimestamps();
    }

    public function permissions()
    {
        return $this->roles()->with('permissions')->get()->pluck('permissions')->flatten()->unique('id');
    }

    public function hasRole($role): bool
    {
        if (is_string($role)) {
            return $this->roles->contains('slug', $role);
        }
        if (is_array($role)) {
            foreach ($role as $r) {
                if ($this->hasRole($r)) {
                    return true;
                }
            }
            return false;
        }
        return $this->roles->contains('id', $role->id);
    }

    public function hasPermission($permission): bool
    {
        if (is_string($permission)) {
            return $this->permissions()->contains('slug', $permission);
        }
        return $this->permissions()->contains('id', $permission->id);
    }

    public function hasAnyPermission(array $permissions): bool
    {
        foreach ($permissions as $permission) {
            if ($this->hasPermission($permission)) {
                return true;
            }
        }
        return false;
    }

    public function hasAllPermissions(array $permissions)
    {
        foreach ($permissions as $permission) {
            if (!$this->hasPermission($permission)) {
                return false;
            }
        }
        return true;
    }

    public function assignRole($role)
    {
        if (is_string($role)) {
            $role = Role::where('slug', $role)->firstOrFail();
        }
        return $this->roles()->syncWithoutDetaching([$role->id]);
    }

    public function removeRole($role)
    {
        if (is_string($role)) {
            $role = Role::where('slug', $role)->firstOrFail();
        }
        return $this->roles()->detach($role->id);
    }

    public function syncRoles(array $roleIds)
    {
        return $this->roles()->sync($roleIds);
    }

    public function isAdmin()
    {
        return $this->hasRole('admin');
    }

    public function updateLastLogin()
    {
        $this->update(['last_login_at' => now()]);
    }

    /*
    |--------------------------------------------------------------------------
    | Parent-Student Relationships
    |--------------------------------------------------------------------------
    */

    public function children()
    {
        return $this->belongsToMany(User::class, 'parent_student', 'parent_id', 'student_id')
            ->withPivot('relationship')
            ->withTimestamps();
    }

    public function parents()
    {
        return $this->belongsToMany(User::class, 'parent_student', 'student_id', 'parent_id')
            ->withPivot('relationship')
            ->withTimestamps();
    }

    public function isParent()
    {
        return $this->hasRole('parent') || $this->children()->exists();
    }

    public function hasChildren()
    {
        return $this->children()->count() > 0;
    }

    /**
     * Check if user is a student
     */
    public function isStudent()
    {
        return $this->hasRole('student');
    }

    /**
     * Check if user is a student with a grade level (1-12)
     */
    public function isStudentWithGrade()
    {
        return $this->isStudent() && $this->grade_level >= 1 && $this->grade_level <= 12;
    }

    /*
    |--------------------------------------------------------------------------
    | Registration Token Methods
    |--------------------------------------------------------------------------
    */

    /**
     * Generate a unique registration token for parent activation
     * Token is valid for 14 days and can only be used once
     */
    public function generateRegistrationToken()
    {
        $token = Str::random(32);

        $this->update([
            'registration_token' => $token,
            'token_expires_at'   => now()->addDays(14),
            'token_used'         => false,
        ]);

        return $token;
    }

    /**
     * Get the full registration URL
     */
    public function getRegistrationUrl()
    {
        if (!$this->registration_token) {
            return null;
        }

        return config('app.frontend_url') . '/activate/' . $this->registration_token;
    }

    /**
     * Check if registration token is valid
     */
    public function isTokenValid()
    {
        if (!$this->registration_token) {
            return false;
        }

        if ($this->token_used) {
            return false;
        }

        if ($this->token_expires_at && $this->token_expires_at->isPast()) {
            return false;
        }

        return true;
    }

    /**
     * Mark token as used (ONE-TIME USE ENFORCEMENT)
     */
    public function markTokenAsUsed()
    {
        $this->update([
            'token_used' => true,
        ]);
    }

    /**
     * Find user by valid registration token
     * Returns null if token is invalid, expired, or already used
     */
    public static function findByRegistrationToken($token)
    {
        $user = self::where('registration_token', $token)->first();

        if (!$user || !$user->isTokenValid()) {
            return null;
        }

        return $user;
    }

    /*
    |--------------------------------------------------------------------------
    | Profile Completion Methods
    |--------------------------------------------------------------------------
    */

    /**
     * Check if user has completed their profile
     */
    public function hasCompletedProfile()
    {
        return !empty($this->phone) || !empty($this->address);
    }

    /**
     * Get profile completion percentage
     */
    public function getProfileCompletionPercentage()
    {
        $fields    = ['name', 'email', 'phone', 'address', 'emergency_contact', 'blood_type', 'date_of_birth', 'gender'];
        $completed = 0;

        foreach ($fields as $field) {
            if (!empty($this->$field)) {
                $completed++;
            }
        }

        return round(($completed / count($fields)) * 100);
    }

    /*
    |--------------------------------------------------------------------------
    | Class & Attendance Relationships
    |--------------------------------------------------------------------------
    */

    /**
     * Classes this teacher teaches (via class_subjects)
     */
    public function teachingClasses()
    {
        return $this->hasMany(ClassSubject::class, 'teacher_id');
    }

    /**
     * All class_subject assignments where this user is the teacher
     * Used for filtering teachers by subject/grade
     */
    public function classSubjectsAsTeacher()
    {
        return $this->hasMany(ClassSubject::class, 'teacher_id');
    }

    /**
     * Classes this student is enrolled in
     */
    public function enrolledClasses()
    {
        return $this->belongsToMany(SchoolClass::class, 'class_enrollments', 'student_id', 'class_id')
            ->withPivot('enrollment_date', 'status')
            ->withTimestamps();
    }

    /**
     * Attendance records for this student
     */
    public function attendances()
    {
        return $this->hasMany(Attendance::class, 'student_id');
    }

    /**
     * Grades this principal manages
     */
    public function managedGrades()
    {
        return $this->hasMany(PrincipalGradeAssignment::class, 'principal_id');
    }

    /**
     * Attendance records marked by this user (teacher/principal)
     */
    public function markedAttendances()
    {
        return $this->hasMany(Attendance::class, 'marked_by');
    }
}