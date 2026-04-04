<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Permission;
use App\Models\Role;

class ClassManagementPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        // Create permissions
        $permissions = [
            // Class Management
            [
                'name' => 'View Classes',
                'slug' => 'view-classes',
                'description' => 'Can view all classes',
                'category' => 'class_management',
            ],
            [
                'name' => 'Create Class',
                'slug' => 'create-class',
                'description' => 'Can create new classes',
                'category' => 'class_management',
            ],
            [
                'name' => 'Edit Class',
                'slug' => 'edit-class',
                'description' => 'Can edit class details',
                'category' => 'class_management',
            ],
            [
                'name' => 'Delete Class',
                'slug' => 'delete-class',
                'description' => 'Can delete classes',
                'category' => 'class_management',
            ],
            [
                'name' => 'Assign Teachers',
                'slug' => 'assign-teachers',
                'description' => 'Can assign teachers to subjects',
                'category' => 'class_management',
            ],
            [
                'name' => 'Enroll Students',
                'slug' => 'enroll-students',
                'description' => 'Can enroll students in classes',
                'category' => 'class_management',
            ],
            
            // Schedule Management
            [
                'name' => 'View Schedule',
                'slug' => 'view-schedule',
                'description' => 'Can view class schedules',
                'category' => 'schedule_management',
            ],
            [
                'name' => 'Manage Schedule',
                'slug' => 'manage-schedule',
                'description' => 'Can create/edit class schedules',
                'category' => 'schedule_management',
            ],
            
            // Attendance Management
            [
                'name' => 'View Attendance',
                'slug' => 'view-attendance',
                'description' => 'Can view attendance records',
                'category' => 'attendance_management',
            ],
            [
                'name' => 'Mark Attendance',
                'slug' => 'mark-attendance',
                'description' => 'Can mark student attendance',
                'category' => 'attendance_management',
            ],
            [
                'name' => 'Manage Attendance',
                'slug' => 'manage-attendance',
                'description' => 'Can view and edit all attendance records',
                'category' => 'attendance_management',
            ],
            
            // Subject Management
            [
                'name' => 'View Subjects',
                'slug' => 'view-subjects',
                'description' => 'Can view all subjects',
                'category' => 'subject_management',
            ],
            [
                'name' => 'Manage Subjects',
                'slug' => 'manage-subjects',
                'description' => 'Can create/edit/delete subjects',
                'category' => 'subject_management',
            ],
        ];

        foreach ($permissions as $permissionData) {
            Permission::firstOrCreate(
                ['slug' => $permissionData['slug']],
                $permissionData
            );
        }

        // Assign permissions to roles
        $this->assignPermissionsToRoles();

        $this->command->info('✅ Class management permissions created!');
    }

    private function assignPermissionsToRoles()
    {
        // Get roles
        $admin = Role::where('slug', 'admin')->first();
        $principal = Role::where('slug', 'principal')->first();
        $teacher = Role::where('slug', 'teacher')->first();
        $student = Role::where('slug', 'student')->first();
        $parent = Role::where('slug', 'parent')->first();

        // Admin gets ALL permissions
        if ($admin) {
            $allPermissions = Permission::whereIn('category', [
                'class_management',
                'schedule_management',
                'attendance_management',
                'subject_management',
            ])->pluck('id');

            $admin->permissions()->syncWithoutDetaching($allPermissions);
        }

        // Principal gets most permissions (not delete-class)
        if ($principal) {
            $principalPermissions = Permission::whereIn('slug', [
                'view-classes',
                'create-class',
                'edit-class',
                'assign-teachers',
                'enroll-students',
                'view-schedule',
                'manage-schedule',
                'view-attendance',
                'mark-attendance',
                'manage-attendance',
                'view-subjects',
            ])->pluck('id');

            $principal->permissions()->syncWithoutDetaching($principalPermissions);
        }

        // Teacher gets view + marking permissions
        if ($teacher) {
            $teacherPermissions = Permission::whereIn('slug', [
                'view-classes',
                'view-schedule',
                'view-attendance',
                'mark-attendance',
                'view-subjects',
            ])->pluck('id');

            $teacher->permissions()->syncWithoutDetaching($teacherPermissions);
        }

        // Student gets view-only permissions
        if ($student) {
            $studentPermissions = Permission::whereIn('slug', [
                'view-schedule',
                'view-attendance', // Can view their own attendance
            ])->pluck('id');

            $student->permissions()->syncWithoutDetaching($studentPermissions);
        }

        // Parent gets view permissions for their children
        if ($parent) {
            $parentPermissions = Permission::whereIn('slug', [
                'view-schedule',
                'view-attendance', // Can view their children's attendance
            ])->pluck('id');

            $parent->permissions()->syncWithoutDetaching($parentPermissions);
        }

        $this->command->info('✅ Permissions assigned to roles!');
    }
}