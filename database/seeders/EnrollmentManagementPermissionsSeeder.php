<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Support\Facades\DB;

class EnrollmentManagementPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            [
                'name'     => 'View Enrollments',
                'slug'     => 'view-enrollments',
                'category' => 'class_management',
            ],
        ];

        foreach ($permissions as $permData) {
            Permission::firstOrCreate(
                ['slug' => $permData['slug']],
                $permData
            );
        }

        $adminRole     = Role::where('slug', 'admin')->first();
        $principalRole = Role::where('slug', 'principal')->first();
        $registrarRole = Role::where('slug', 'registrar')->first();

        $permId = Permission::where('slug', 'view-enrollments')->first()?->id;

        if (!$permId) return;

        foreach ([$adminRole, $principalRole, $registrarRole] as $role) {
            if ($role) {
                DB::table('permission_role')->updateOrInsert([
                    'role_id'       => $role->id,
                    'permission_id' => $permId,
                ]);
            }
        }

        $this->command->info('Enrollment management permissions seeded successfully.');
    }
}