<?php

namespace Database\Seeders;

use App\Services\Inspection\InspectionMasterService;
use Illuminate\Database\Seeder;

class InspectionMasterSeeder extends Seeder
{
    public function run(): void
    {
        app(InspectionMasterService::class)->ensureSeeded();
    }
}
