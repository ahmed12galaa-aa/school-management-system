<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Role;

class RoleSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $roles = [
            [
                'name' => 'Admin',
                'slug' => 'admin',
                'description' => 'System administrator with full access',
            ],
            [
                'name' => 'Teacher',
                'slug' => 'teacher',
                'description' => 'Teacher who can manage classes, assignments, and grades',
            ],
            [
                'name' => 'Parent',
                'slug' => 'parent',
                'description' => 'Parent who can view their children\'s information',
            ],
            [
                'name' => 'Student',
                'slug' => 'student',
                'description' => 'Student who can view their classes and assignments',
            ],
        ];

        foreach ($roles as $roleData) {
            Role::firstOrCreate(
                ['slug' => $roleData['slug']],
                $roleData
            );
        }

        $this->command->info('✅ Roles seeded successfully!');
        $this->command->info('   - Admin');
        $this->command->info('   - Teacher');
        $this->command->info('   - Parent');
        $this->command->info('   - Student');
    }
}