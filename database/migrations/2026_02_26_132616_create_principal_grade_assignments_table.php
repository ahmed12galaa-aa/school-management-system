<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('principal_grade_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('principal_id')->constrained('users')->onDelete('cascade');
            $table->integer('grade_level'); // 1-12
            $table->timestamps();

            // Prevent duplicate assignments
            $table->unique(['principal_id', 'grade_level']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('principal_grade_assignments');
    }
};