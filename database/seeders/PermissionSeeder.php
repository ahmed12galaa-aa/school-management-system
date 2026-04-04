<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Permission;
use App\Models\Role;

class PermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Define permissions by category
        $permissions = [
            // User Management
            [
                'name' => 'View Users',
                'slug' => 'view_users',
                'category' => 'User Management',
            ],
            [
                'name' => 'Create Users',
                'slug' => 'create_users',
                'category' => 'User Management',
            ],
            [
                'name' => 'Edit Users',
                'slug' => 'edit_users',
                'category' => 'User Management',
            ],
            [
                'name' => 'Delete Users',
                'slug' => 'delete_users',
                'category' => 'User Management',
            ],

            // Role Management
            [
                'name' => 'View Roles',
                'slug' => 'view_roles',
                'category' => 'Role Management',
            ],
            [
                'name' => 'Create Roles',
                'slug' => 'create_roles',
                'category' => 'Role Management',
            ],
            [
                'name' => 'Edit Roles',
                'slug' => 'edit_roles',
                'category' => 'Role Management',
            ],
            [
                'name' => 'Delete Roles',
                'slug' => 'delete_roles',
                'category' => 'Role Management',
            ],

            // Class Management
            [
                'name' => 'View Classes',
                'slug' => 'view_classes',
                'category' => 'Class Management',
            ],
            [
                'name' => 'Create Classes',
                'slug' => 'create_classes',
                'category' => 'Class Management',
            ],
            [
                'name' => 'Edit Classes',
                'slug' => 'edit_classes',
                'category' => 'Class Management',
            ],
            [
                'name' => 'Delete Classes',
                'slug' => 'delete_classes',
                'category' => 'Class Management',
            ],

            // Assignment Management
            [
                'name' => 'View Assignments',
                'slug' => 'view_assignments',
                'category' => 'Assignment Management',
            ],
            [
                'name' => 'Create Assignments',
                'slug' => 'create_assignments',
                'category' => 'Assignment Management',
            ],
            [
                'name' => 'Edit Assignments',
                'slug' => 'edit_assignments',
                'category' => 'Assignment Management',
            ],
            [
                'name' => 'Delete Assignments',
                'slug' => 'delete_assignments',
                'category' => 'Assignment Management',
            ],

            // Grade Management
            [
                'name' => 'View Grades',
                'slug' => 'view_grades',
                'category' => 'Grade Management',
            ],
            [
                'name' => 'Edit Grades',
                'slug' => 'edit_grades',
                'category' => 'Grade Management',
            ],

            // Parent Management
            [
                'name' => 'View Own Children',
                'slug' => 'view_own_children',
                'category' => 'Parent Management',
            ],
            [
                'name' => 'View Children Grades',
                'slug' => 'view_children_grades',
                'category' => 'Parent Management',
            ],
            [
                'name' => 'View Children Assignments',
                'slug' => 'view_children_assignments',
                'category' => 'Parent Management',
            ],
        ];

        // Create permissions
        foreach ($permissions as $permissionData) {
            Permission::firstOrCreate(
                ['slug' => $permissionData['slug']],
                $permissionData
            );
        }

        $this->command->info('✅ Permissions created successfully!');

        // Assign permissions to roles
        $this->assignPermissionsToRoles();
    }

    /**
     * Assign permissions to roles
     */
    private function assignPermissionsToRoles()
    {
        // Get roles
        $adminRole = Role::where('slug', 'admin')->first();
        $teacherRole = Role::where('slug', 'teacher')->first();
        $parentRole = Role::where('slug', 'parent')->first();
        $studentRole = Role::where('slug', 'student')->first();

        if (!$adminRole || !$teacherRole || !$parentRole || !$studentRole) {
            $this->command->error('⚠️  Roles not found. Run RoleSeeder first!');
            return;
        }

        // Admin gets ALL permissions
        $allPermissions = Permission::all()->pluck('id')->toArray();
        $adminRole->permissions()->sync($allPermissions);
        $this->command->info('✅ Admin role: ALL permissions assigned');

        // Teacher permissions
        $teacherPermissions = Permission::whereIn('slug', [
            'view_classes',
            'create_classes',
            'edit_classes',
            'view_assignments',
            'create_assignments',
            'edit_assignments',
            'view_grades',
            'edit_grades',
        ])->pluck('id')->toArray();
        $teacherRole->permissions()->sync($teacherPermissions);
        $this->command->info('✅ Teacher role: ' . count($teacherPermissions) . ' permissions assigned');

        // Parent permissions
        $parentPermissions = Permission::whereIn('slug', [
            'view_own_children',
            'view_children_grades',
            'view_children_assignments',
        ])->pluck('id')->toArray();
        $parentRole->permissions()->sync($parentPermissions);
        $this->command->info('✅ Parent role: ' . count($parentPermissions) . ' permissions assigned');

        // Student permissions
        $studentPermissions = Permission::whereIn('slug', [
            'view_classes',
            'view_assignments',
            'view_grades',
        ])->pluck('id')->toArray();
        $studentRole->permissions()->sync($studentPermissions);
        $this->command->info('✅ Student role: ' . count($studentPermissions) . ' permissions assigned');

        $this->command->info('');
        $this->command->info('════════════════════════════════════════');
        $this->command->info('All permissions assigned successfully!');
        $this->command->info('════════════════════════════════════════');
    }
}