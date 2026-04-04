<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('classes', function (Blueprint $table) {
            $table->id();
            $table->string('name'); // Grade 5-A, Grade 12-Science
            $table->integer('grade_level'); // 1-12
            $table->string('section')->nullable(); // A, B, C
            $table->integer('capacity')->default(30); // Max students
            $table->integer('current_enrollment')->default(0); // Current number of students
            $table->string('room_number')->nullable(); // Room 101, Lab 1
            $table->string('academic_year')->default('2024-2025');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('classes');
    }
};