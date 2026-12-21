<?php

namespace Database\Seeders;

use App\Enums\ExpenseClassification;
use App\Models\ExpenseCategoryCatalog;
use Illuminate\Database\Seeder;

class ExpenseCategoryCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $rows = [
            ['furniture', 'Furniture', ExpenseClassification::Asset],
            ['computer_it_equipment', 'Computer and IT Equipment', ExpenseClassification::Asset],
            ['machinery', 'Machinery', ExpenseClassification::Asset],
            ['electrical_equipment', 'Electrical Equipment', ExpenseClassification::Asset],
            ['equipment_furniture', 'Equipment & Furniture', ExpenseClassification::Asset],
            ['other_assets', 'Other Assets', ExpenseClassification::Asset],
            ['hostel_expenses', 'Hostel Expenses', ExpenseClassification::Operating],
            ['food_mess', 'Food Expenses', ExpenseClassification::Operating],
            ['electricity_utilities', 'Electricity', ExpenseClassification::Operating],
            ['building_rent', 'Rent', ExpenseClassification::Operating],
            ['travel_conveyance', 'Travelling', ExpenseClassification::Operating],
            ['office_expenses', 'Office Expenses', ExpenseClassification::Operating],
            ['miscellaneous_expenses', 'Other Operating Expenses', ExpenseClassification::Operating],
        ];

        $order = 0;
        foreach ($rows as [$code, $label, $classification]) {
            ExpenseCategoryCatalog::query()->updateOrCreate(
                ['code' => $code],
                [
                    'label' => $label,
                    'classification' => $classification,
                    'is_active' => true,
                    'sort_order' => $order++,
                ],
            );
        }
    }
}