<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    /**
     * Seed the RBAC roles defined in the SIMHIT blueprint.
     */
    public function run(): void
    {
        foreach (Role::definitions() as $name => $definition) {
            Role::updateOrCreate(['name' => $name], $definition);
        }
    }
}
