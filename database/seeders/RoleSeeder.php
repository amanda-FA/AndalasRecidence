<?php

namespace Database\Seeders;

use App\Models\Role;
use Database\Seeders\Support\WorkbookSeedData;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    public function run(WorkbookSeedData $source): void
    {
        foreach ($source->rows('role') as $row) {
            $role = Role::firstOrCreate($row);
            $source->remember('role', $row['nama_role'], $role->id_role);
        }
    }
}
