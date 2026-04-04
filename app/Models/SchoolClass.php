<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SchoolClass extends Model
{
    use HasFactory;

    protected $table = 'classes';

    protected $fillable = [
        'name',
        'grade_level',
        'section',
        'capacity',
        'current_enrollment',
        'room_number',
        'academic_year',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /**
     * Get all subjects for this class
     */
    public function classSubjects()
    {
        return $this->hasMany(ClassSubject::class, 'class_id');
    }

    /**
     * Get all subjects taught in this class
     */
    public function subjects()
    {
        return $this->belongsToMany(Subject::class, 'class_subjects')
            ->withPivot('teacher_id')
            ->withTimestamps();
    }

    /**
     * Get all enrolled students
     */
    public function enrollments()
    {
        return $this->hasMany(ClassEnrollment::class, 'class_id');
    }

    /**
     * Get all students in this class
     */
    public function students()
    {
        return $this->belongsToMany(User::class, 'class_enrollments', 'class_id', 'student_id')
            ->withPivot('enrollment_date', 'status')
            ->withTimestamps();
    }

    /**
     * Get all attendance records for this class
     */
    public function attendances()
    {
        return $this->hasMany(Attendance::class, 'class_id');
    }

    /**
     * Check if class is full
     */
    public function isFull()
    {
        return $this->current_enrollment >= $this->capacity;
    }

    /**
     * Get available spots
     */
    public function availableSpots()
    {
        return $this->capacity - $this->current_enrollment;
    }
}