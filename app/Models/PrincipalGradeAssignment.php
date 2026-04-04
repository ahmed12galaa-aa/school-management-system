<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PrincipalGradeAssignment extends Model
{
    use HasFactory;

    protected $fillable = [
        'principal_id',
        'grade_level',
    ];

    /**
     * Get the principal
     */
    public function principal()
    {
        return $this->belongsTo(User::class, 'principal_id');
    }
}