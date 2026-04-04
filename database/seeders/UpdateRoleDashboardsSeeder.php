<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Role;

class UpdateRoleDashboardsSeeder extends Seeder
{
    public function run()
    {
        // Fixed dashboards for core roles
        $dashboards = [
            'admin' => '/admin/dashboard',
            'teacher' => '/teacher/dashboard',
            'parent' => '/parent/dashboard',
            'student' => '/student/dashboard',
        ];

        foreach ($dashboards as $slug => $route) {
            Role::where('slug', $slug)->update([
                'dashboard_route' => $route
            ]);
        }

        // All other roles (including future ones) default to admin dashboard
        Role::whereNotIn('slug', ['admin', 'teacher', 'parent', 'student'])
            ->update(['dashboard_route' => '/admin/dashboard']);

        $this->command->info('Dashboard routes updated successfully!');
    }
}