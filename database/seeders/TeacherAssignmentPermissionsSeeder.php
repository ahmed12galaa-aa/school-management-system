<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Support\Facades\DB;

class TeacherAssignmentPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            [
                'name'     => 'View Teacher Assignments',
                'slug'     => 'view-teacher-assignments',
                'category' => 'class_management',
            ],
            [
                'name'     => 'Edit Teacher Assignments',
                'slug'     => 'edit-teacher-assignments',
                'category' => 'class_management',
            ],
            [
                'name'     => 'Delete Teacher Assignments',
                'slug'     => 'delete-teacher-assignments',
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

        $allSlugs  = ['view-teacher-assignments', 'edit-teacher-assignments', 'delete-teacher-assignments'];
        $allPermIds = Permission::whereIn('slug', $allSlugs)->pluck('id');

        // Admin gets all
        if ($adminRole) {
            foreach ($allPermIds as $permId) {
                DB::table('permission_role')->updateOrInsert([
                    'role_id'       => $adminRole->id,
                    'permission_id' => $permId,
                ]);
            }
        }

        // Principal gets all
        if ($principalRole) {
            foreach ($allPermIds as $permId) {
                DB::table('permission_role')->updateOrInsert([
                    'role_id'       => $principalRole->id,
                    'permission_id' => $permId,
                ]);
            }
        }

        // Registrar gets view + edit only
        if ($registrarRole) {
            $registrarPerms = Permission::whereIn('slug', [
                'view-teacher-assignments',
                'edit-teacher-assignments',
            ])->pluck('id');

            foreach ($registrarPerms as $permId) {
                DB::table('permission_role')->updateOrInsert([
                    'role_id'       => $registrarRole->id,
                    'permission_id' => $permId,
                ]);
            }
        }

        $this->command->info('Teacher assignment permissions seeded successfully.');
    }
}