<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Permission;
use App\Models\Role;

class QuickRegistrationPermissionSeeder extends Seeder
{
    public function run()
    {
        // Create the permission
        $permission = Permission::firstOrCreate(
            ['slug' => 'quick-registration'],
            [
                'name' => 'Quick Family Registration',
                'description' => 'Can register parent and students together',
                'category' => 'registration',
            ]
        );

        // Create "Registrar" role if it doesn't exist
        $registrarRole = Role::firstOrCreate(
            ['slug' => 'registrar'],
            [
                'name' => 'Registrar',
                'description' => 'Handles family registration and enrollment',
                'dashboard_route' => '/admin/dashboard',
            ]
        );

        // Assign permission to Registrar role
        $registrarRole->permissions()->syncWithoutDetaching([$permission->id]);

        // Also assign to Admin role
        $adminRole = Role::where('slug', 'admin')->first();
        if ($adminRole) {
            $adminRole->permissions()->syncWithoutDetaching([$permission->id]);
        }

        $this->command->info('✅ Quick Registration permission created!');
        $this->command->info('✅ Registrar role created!');
        $this->command->info('✅ Permissions assigned to Admin and Registrar!');
    }
}