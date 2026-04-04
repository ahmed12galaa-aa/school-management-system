<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Support\Facades\DB;

class TeacherRegistrationPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            [
                'name'     => 'Register Teacher',
                'slug'     => 'register-teacher',
                'category' => 'registration',
            ],
            [
                'name'     => 'Assign Teacher Grades',
                'slug'     => 'assign-teacher-grades',
                'category' => 'class_management',
            ],
            [
                'name'     => 'View Teachers',
                'slug'     => 'view-teachers',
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

        $allSlugs   = ['register-teacher', 'assign-teacher-grades', 'view-teachers'];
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

        // Registrar gets register-teacher and view-teachers only
        if ($registrarRole) {
            $registrarPerms = Permission::whereIn('slug', [
                'register-teacher',
                'view-teachers',
            ])->pluck('id');

            foreach ($registrarPerms as $permId) {
                DB::table('permission_role')->updateOrInsert([
                    'role_id'       => $registrarRole->id,
                    'permission_id' => $permId,
                ]);
            }
        }

        $this->command->info('Teacher registration permissions seeded successfully.');
    }
}