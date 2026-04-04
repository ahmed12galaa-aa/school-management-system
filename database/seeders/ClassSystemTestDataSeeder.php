<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Period;
use App\Models\Subject;
use App\Models\SchoolClass;
use App\Models\User;
use App\Models\Role;

class ClassSystemTestDataSeeder extends Seeder
{
    public function run(): void
    {
        $this->command->info('🕐 Creating periods...');
        $this->createPeriods();

        $this->command->info('📚 Creating subjects...');
        $this->createSubjects();

        $this->command->info('🏫 Creating classes...');
        $this->createClasses();

        $this->command->info('👨‍🏫 Creating sample teachers...');
        $this->createTeachers();

        $this->command->info('✅ Test data created successfully!');
    }

    private function createPeriods()
    {
        $periods = [
            ['period_number' => 1, 'start_time' => '08:00', 'end_time' => '09:00', 'is_break' => false, 'label' => 'Period 1'],
            ['period_number' => 2, 'start_time' => '09:00', 'end_time' => '10:00', 'is_break' => false, 'label' => 'Period 2'],
            ['period_number' => 3, 'start_time' => '10:00', 'end_time' => '11:00', 'is_break' => false, 'label' => 'Period 3'],
            ['period_number' => null, 'start_time' => '11:00', 'end_time' => '11:30', 'is_break' => true, 'label' => 'Morning Break'],
            ['period_number' => 4, 'start_time' => '11:30', 'end_time' => '12:30', 'is_break' => false, 'label' => 'Period 4'],
            ['period_number' => 5, 'start_time' => '12:30', 'end_time' => '13:30', 'is_break' => false, 'label' => 'Period 5'],
        ];

        foreach ($periods as $period) {
            Period::firstOrCreate(
                ['period_number' => $period['period_number'], 'start_time' => $period['start_time']],
                $period
            );
        }

        $this->command->info('   ✓ Created ' . count($periods) . ' periods');
    }

    private function createSubjects()
    {
        $subjects = [
            ['name' => 'Mathematics', 'code' => 'MATH', 'description' => 'Mathematics subject', 'color' => '#667eea'],
            ['name' => 'English Language', 'code' => 'ENG', 'description' => 'English Language Arts', 'color' => '#48bb78'],
            ['name' => 'Science', 'code' => 'SCI', 'description' => 'General Science', 'color' => '#ed8936'],
            ['name' => 'Social Studies', 'code' => 'SOC', 'description' => 'Social Studies', 'color' => '#38b2ac'],
            ['name' => 'Arabic', 'code' => 'ARA', 'description' => 'Arabic Language', 'color' => '#f56565'],
            ['name' => 'Physical Education', 'code' => 'PE', 'description' => 'Physical Education', 'color' => '#9f7aea'],
            ['name' => 'Art', 'code' => 'ART', 'description' => 'Art and Design', 'color' => '#ed64a6'],
            ['name' => 'Music', 'code' => 'MUS', 'description' => 'Music', 'color' => '#4299e1'],
        ];

        foreach ($subjects as $subject) {
            Subject::firstOrCreate(
                ['code' => $subject['code']],
                $subject
            );
        }

        $this->command->info('   ✓ Created ' . count($subjects) . ' subjects');
    }

    private function createClasses()
    {
        $classes = [
            // Grade 5
            ['name' => 'Grade 5-A', 'grade_level' => 5, 'section' => 'A', 'capacity' => 30, 'room_number' => 'Room 101'],
            ['name' => 'Grade 5-B', 'grade_level' => 5, 'section' => 'B', 'capacity' => 30, 'room_number' => 'Room 102'],
            ['name' => 'Grade 5-C', 'grade_level' => 5, 'section' => 'C', 'capacity' => 30, 'room_number' => 'Room 103'],
            
            // Grade 6
            ['name' => 'Grade 6-A', 'grade_level' => 6, 'section' => 'A', 'capacity' => 30, 'room_number' => 'Room 201'],
            ['name' => 'Grade 6-B', 'grade_level' => 6, 'section' => 'B', 'capacity' => 30, 'room_number' => 'Room 202'],
            
            // Grade 10
            ['name' => 'Grade 10-A', 'grade_level' => 10, 'section' => 'A', 'capacity' => 25, 'room_number' => 'Room 301'],
            ['name' => 'Grade 10-B', 'grade_level' => 10, 'section' => 'B', 'capacity' => 25, 'room_number' => 'Room 302'],
            
            // Grade 12
            ['name' => 'Grade 12-Science', 'grade_level' => 12, 'section' => 'Science', 'capacity' => 20, 'room_number' => 'Lab 1'],
            ['name' => 'Grade 12-Arts', 'grade_level' => 12, 'section' => 'Arts', 'capacity' => 20, 'room_number' => 'Room 401'],
        ];

        foreach ($classes as $classData) {
            SchoolClass::firstOrCreate(
                ['name' => $classData['name']],
                $classData
            );
        }

        $this->command->info('   ✓ Created ' . count($classes) . ' classes');
    }

    private function createTeachers()
    {
        $teacherRole = Role::where('slug', 'teacher')->first();

        if (!$teacherRole) {
            $this->command->warn('   ⚠ Teacher role not found, skipping teacher creation');
            return;
        }

        $teachers = [
            ['name' => 'Mr. Ahmed Hassan', 'email' => 'ahmed.teacher@school.com'],
            ['name' => 'Ms. Sarah Ali', 'email' => 'sarah.teacher@school.com'],
            ['name' => 'Mr. Mohamed Khalil', 'email' => 'mohamed.teacher@school.com'],
            ['name' => 'Ms. Fatima Omar', 'email' => 'fatima.teacher@school.com'],
            ['name' => 'Mr. Khaled Youssef', 'email' => 'khaled.teacher@school.com'],
        ];

        foreach ($teachers as $teacherData) {
            $teacher = User::firstOrCreate(
                ['email' => $teacherData['email']],
                [
                    'name' => $teacherData['name'],
                    'password' => bcrypt('password123'),
                    'is_active' => true,
                ]
            );

            // Assign teacher role
            $teacher->roles()->syncWithoutDetaching([$teacherRole->id]);
        }

        $this->command->info('   ✓ Created ' . count($teachers) . ' teachers');
        $this->command->info('   📧 Teacher login: ahmed.teacher@school.com / password123');
    }
}