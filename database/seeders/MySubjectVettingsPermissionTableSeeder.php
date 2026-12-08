<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class MySubjectVettingsPermissionTableSeeder extends Seeder
{
    public function run(): void
    {
        // Clear Spatie's cached permissions before changing them
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $title = 'My Subject Vettings Management';

        $permissions = [
            'View my-subject-vettings',
            'Update my-subject-vettings',
        ];

        foreach ($permissions as $permission) {
            Permission::updateOrCreate(
                ['name' => $permission, 'guard_name' => 'web'],
                ['title' => $title]
            );
        }
    }
}
