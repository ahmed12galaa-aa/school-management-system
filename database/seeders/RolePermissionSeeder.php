<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Role;
use App\Models\Permission;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        // Create Permissions
        $permissions = [
            // User Management
            ['name' => 'View Users', 'slug' => 'view-users', 'category' => 'users', 'description' => 'Can view all users'],
            ['name' => 'Create User', 'slug' => 'create-user', 'category' => 'users', 'description' => 'Can create new users'],
            ['name' => 'Edit User', 'slug' => 'edit-user', 'category' => 'users', 'description' => 'Can edit user details'],
            ['name' => 'Delete User', 'slug' => 'delete-user', 'category' => 'users', 'description' => 'Can delete users'],

            // Student Management
            ['name' => 'View Students', 'slug' => 'view-students', 'category' => 'students', 'description' => 'Can view student list'],
            ['name' => 'Create Student', 'slug' => 'create-student', 'category' => 'students', 'description' => 'Can create new students'],
            ['name' => 'Edit Student', 'slug' => 'edit-student', 'category' => 'students', 'description' => 'Can edit student details'],
            ['name' => 'Delete Student', 'slug' => 'delete-student', 'category' => 'students', 'description' => 'Can delete students'],

            // Grade Management
            ['name' => 'View Grades', 'slug' => 'view-grades', 'category' => 'grades', 'description' => 'Can view grades'],
            ['name' => 'Manage Grades', 'slug' => 'manage-grades', 'category' => 'grades', 'description' => 'Can add/edit grades'],

            // Class Management
            ['name' => 'View Classes', 'slug' => 'view-classes', 'category' => 'classes', 'description' => 'Can view classes'],
            ['name' => 'Create Class', 'slug' => 'create-class', 'category' => 'classes', 'description' => 'Can create classes'],
            ['name' => 'Edit Class', 'slug' => 'edit-class', 'category' => 'classes', 'description' => 'Can edit classes'],
            ['name' => 'Delete Class', 'slug' => 'delete-class', 'category' => 'classes', 'description' => 'Can delete classes'],

            // Role & Permission Management
            ['name' => 'View Roles', 'slug' => 'view-roles', 'category' => 'roles', 'description' => 'Can view all roles'],
            ['name' => 'Create Role', 'slug' => 'create-role', 'category' => 'roles', 'description' => 'Can create new roles'],
            ['name' => 'Edit Role', 'slug' => 'edit-role', 'category' => 'roles', 'description' => 'Can edit roles'],
            ['name' => 'Delete Role', 'slug' => 'delete-role', 'category' => 'roles', 'description' => 'Can delete roles'],
            ['name' => 'Manage Permissions', 'slug' => 'manage-permissions', 'category' => 'roles', 'description' => 'Can assign permissions to roles'],

            // Reports
            ['name' => 'View Reports', 'slug' => 'view-reports', 'category' => 'reports', 'description' => 'Can view reports'],
            ['name' => 'Generate Reports', 'slug' => 'generate-reports', 'category' => 'reports', 'description' => 'Can generate reports'],

            // Settings
            ['name' => 'Manage Settings', 'slug' => 'manage-settings', 'category' => 'settings', 'description' => 'Can manage system settings'],
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(
                ['slug' => $permission['slug']],
                $permission
            );
        }

        // Create Roles
        $adminRole = Role::firstOrCreate(
            ['slug' => 'admin'],
            [
                'name' => 'Admin',
                'description' => 'System administrator with full access'
            ]
        );

        $teacherRole = Role::firstOrCreate(
            ['slug' => 'teacher'],
            [
                'name' => 'Teacher',
                'description' => 'Teacher with access to classes and grades'
            ]
        );

        $parentRole = Role::firstOrCreate(
            ['slug' => 'parent'],
            [
                'name' => 'Parent',
                'description' => 'Parent with access to their children\'s information'
            ]
        );

        $studentRole = Role::firstOrCreate(
            ['slug' => 'student'],
            [
                'name' => 'Student',
                'description' => 'Student with limited access'
            ]
        );

        // Assign ALL permissions to Admin
        $adminRole->syncPermissions(Permission::all()->pluck('id')->toArray());

        // Assign specific permissions to Teacher
        $teacherPermissions = Permission::whereIn('slug', [
            'view-students',
            'edit-student',
            'view-grades',
            'manage-grades',
            'view-classes',
            'view-reports',
        ])->pluck('id')->toArray();
        $teacherRole->syncPermissions($teacherPermissions);

        // Assign specific permissions to Parent
        $parentPermissions = Permission::whereIn('slug', [
            'view-students',
            'view-grades',
            'view-reports',
        ])->pluck('id')->toArray();
        $parentRole->syncPermissions($parentPermissions);

        // Assign specific permissions to Student
        $studentPermissions = Permission::whereIn('slug', [
            'view-grades',
            'view-classes',
        ])->pluck('id')->toArray();
        $studentRole->syncPermissions($studentPermissions);

        $this->command->info('Roles and Permissions seeded successfully!');
    }
}