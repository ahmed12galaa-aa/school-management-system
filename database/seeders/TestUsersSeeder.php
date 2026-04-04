<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\User;
use App\Models\Role;
use Illuminate\Support\Facades\Hash;

class TestUsersSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Get roles
        $adminRole = Role::where('slug', 'admin')->first();
        $teacherRole = Role::where('slug', 'teacher')->first();
        $parentRole = Role::where('slug', 'parent')->first();
        $studentRole = Role::where('slug', 'student')->first();

        // Admin User
        $admin = User::firstOrCreate(
            ['email' => 'admin@school.com'],
            [
                'name' => 'System Admin',
                'password' => Hash::make('password'),
                'is_active' => true,
            ]
        );
        if ($adminRole && !$admin->roles()->where('role_id', $adminRole->id)->exists()) {
            $admin->roles()->attach($adminRole->id);
        }
        $this->command->info('✅ Admin: admin@school.com / password');

        // Teacher User
        $teacher = User::firstOrCreate(
            ['email' => 'teacher@school.com'],
            [
                'name' => 'Ahmad Teacher',
                'password' => Hash::make('password'),
                'is_active' => true,
            ]
        );
        if ($teacherRole && !$teacher->roles()->where('role_id', $teacherRole->id)->exists()) {
            $teacher->roles()->attach($teacherRole->id);
        }
        $this->command->info('✅ Teacher: teacher@school.com / password');

        // Parent User - Fatima (has 2 children)
        $parent = User::firstOrCreate(
            ['email' => 'parent@school.com'],
            [
                'name' => 'Fatima Parent',
                'password' => Hash::make('password'),
                'is_active' => true,
            ]
        );
        if ($parentRole && !$parent->roles()->where('role_id', $parentRole->id)->exists()) {
            $parent->roles()->attach($parentRole->id);
        }
        $this->command->info('✅ Parent: parent@school.com / password');

        // Student 1 - Child of Fatima
        $student1 = User::firstOrCreate(
            ['email' => 'student@school.com'],
            [
                'name' => 'Mohammed Student',
                'password' => Hash::make('password'),
                'is_active' => true,
            ]
        );
        if ($studentRole && !$student1->roles()->where('role_id', $studentRole->id)->exists()) {
            $student1->roles()->attach($studentRole->id);
        }
        $this->command->info('✅ Student 1: student@school.com / password (Child of Fatima)');

        // Student 2 - Another child of Fatima
        $student2 = User::firstOrCreate(
            ['email' => 'student2@school.com'],
            [
                'name' => 'Noor Student',
                'password' => Hash::make('password'),
                'is_active' => true,
            ]
        );
        if ($studentRole && !$student2->roles()->where('role_id', $studentRole->id)->exists()) {
            $student2->roles()->attach($studentRole->id);
        }
        $this->command->info('✅ Student 2: student2@school.com / password (Child of Fatima)');

        // Create parent-student relationships (Fatima is parent of Mohammed and Noor)
        $parent->children()->syncWithoutDetaching([
            $student1->id => ['relationship' => 'mother'],
            $student2->id => ['relationship' => 'mother'],
        ]);

        // NEW: Multi-Role User (Parent + Teacher)
        $multiRole = User::firstOrCreate(
            ['email' => 'multi@school.com'],
            [
                'name' => 'Sara Multi-Role',
                'password' => Hash::make('password'),
                'is_active' => true,
            ]
        );

        // Assign BOTH parent and teacher roles
        if ($parentRole && !$multiRole->roles()->where('role_id', $parentRole->id)->exists()) {
            $multiRole->roles()->attach($parentRole->id);
        }
        if ($teacherRole && !$multiRole->roles()->where('role_id', $teacherRole->id)->exists()) {
            $multiRole->roles()->attach($teacherRole->id);
        }

        // Make Sara a parent of Mohammed (shared custody example)
        $multiRole->children()->syncWithoutDetaching([
            $student1->id => ['relationship' => 'guardian'],
        ]);

        $this->command->info('✅ Multi-Role: multi@school.com / password (Parent + Teacher, can see Mohammed)');

        $this->command->info('');
        $this->command->info('════════════════════════════════════════');
        $this->command->info('All test users created successfully!');
        $this->command->info('════════════════════════════════════════');
        $this->command->info('Login Credentials:');
        $this->command->info('────────────────────────────────────────');
        $this->command->info('👮 Admin:      admin@school.com / password');
        $this->command->info('📚 Teacher:    teacher@school.com / password');
        $this->command->info('👶 Parent:     parent@school.com / password (Fatima)');
        $this->command->info('     └─ Children: Mohammed & Noor');
        $this->command->info('👥 Multi-Role: multi@school.com / password (Sara)');
        $this->command->info('     └─ Roles: Parent + Teacher');
        $this->command->info('     └─ Child: Mohammed');
        $this->command->info('🎓 Student 1:  student@school.com / password (Mohammed)');
        $this->command->info('🎓 Student 2:  student2@school.com / password (Noor)');
        $this->command->info('════════════════════════════════════════');
        $this->command->info('');
        $this->command->info('🎯 Test Multi-Role Feature:');
        $this->command->info('   Login with multi@school.com');
        $this->command->info('   You will see a "Switch Role" dropdown');
        $this->command->info('   Toggle between Parent and Teacher dashboards');
    }
}