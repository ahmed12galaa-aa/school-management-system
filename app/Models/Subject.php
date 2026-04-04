<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Subject extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'code',
        'description',
        'color',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /**
     * Get all class subjects (classes teaching this subject)
     */
    public function classSubjects()
    {
        return $this->hasMany(ClassSubject::class);
    }

    /**
     * Get all classes teaching this subject
     */
    public function classes()
    {
        return $this->belongsToMany(SchoolClass::class, 'class_subjects')
            ->withPivot('teacher_id')
            ->withTimestamps();
    }
}