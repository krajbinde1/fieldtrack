<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(DirectorSeeder::class);
        $this->call(MaharashtraGeoSeeder::class);
        $this->call(InspectionMasterSeeder::class);

        if (! app()->environment('production')) {
            $this->call(DemoOrganizationSeeder::class);
        }
    }
}
