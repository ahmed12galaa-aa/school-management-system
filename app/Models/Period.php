<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Period extends Model
{
    use HasFactory;

    protected $fillable = [
        'period_number',
        'start_time',
        'end_time',
        'is_break',
        'label',
    ];

    protected $casts = [
        'is_break' => 'boolean',
        'start_time' => 'datetime:H:i',
        'end_time' => 'datetime:H:i',
    ];

    /**
     * Get all schedules for this period
     */
    public function schedules()
    {
        return $this->hasMany(ClassSchedule::class);
    }
}