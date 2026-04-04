<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ClassSchedule extends Model
{
    use HasFactory;

    protected $fillable = [
        'class_subject_id',
        'period_id',
        'day_of_week',
    ];

    /**
     * Get the class-subject
     */
    public function classSubject()
    {
        return $this->belongsTo(ClassSubject::class);
    }

    /**
     * Get the period
     */
    public function period()
    {
        return $this->belongsTo(Period::class);
    }

    /**
     * Check if schedule is today
     */
    public function isToday()
    {
        return $this->day_of_week === now()->format('l');
    }
}