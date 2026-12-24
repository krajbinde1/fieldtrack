<?php

namespace App\Support\Assets;

final class AssetCatalog
{
    /** @return list<array{code: string, name: string}> */
    public static function defaultCategories(): array
    {
        return [
            ['code' => 'IT', 'name' => 'IT & Computer Equipment'],
            ['code' => 'NET', 'name' => 'Networking & Internet'],
            ['code' => 'CCTV', 'name' => 'CCTV & Security Equipment'],
            ['code' => 'BIO', 'name' => 'Biometric Equipment'],
            ['code' => 'FUR', 'name' => 'Classroom Furniture'],
            ['code' => 'LAB', 'name' => 'Domain Lab Equipment'],
            ['code' => 'OFF', 'name' => 'Office Furniture & Equipment'],
            ['code' => 'ELE', 'name' => 'Electrical & Power Backup'],
            ['code' => 'HST', 'name' => 'Hostel Equipment'],
            ['code' => 'KIT', 'name' => 'Kitchen & Dining Equipment'],
            ['code' => 'WTR', 'name' => 'Water & Sanitation Equipment'],
            ['code' => 'SAF', 'name' => 'Fire & Safety Equipment'],
            ['code' => 'SPT', 'name' => 'Sports & Recreation Equipment'],
            ['code' => 'OTH', 'name' => 'Other Assets & Equipment'],
            ['code' => 'TAB', 'name' => 'Tablets'],
        ];
    }

    /** @return array<string, string> */
    public static function locationTypes(): array
    {
        return [
            'office' => 'Office',
            'classroom' => 'Classroom',
            'it_lab' => 'IT Lab',
            'domain_lab' => 'Domain Lab',
            'boys_hostel' => 'Boys Hostel',
            'girls_hostel' => 'Girls Hostel',
            'hostel_room' => 'Hostel Room',
            'kitchen' => 'Kitchen',
            'dining_hall' => 'Dining Hall',
            'store' => 'Store',
            'common_area' => 'Common Area',
        ];
    }

    /** @return array<string, string> */
    public static function sopForms(): array
    {
        return [
            'sf_4_2af' => 'SF 4.2AF – Training Centre Equipment',
            'sf_4_2ag' => 'SF 4.2AG – Residential Accommodation Equipment',
        ];
    }

    /** @return array<string, array{label: string, background: string, color: string}> */
    public static function conditions(): array
    {
        return [
            'working' => ['label' => 'Working', 'background' => '#DCEEE7', 'color' => '#327565'],
            'non_working' => ['label' => 'Non-Working', 'background' => '#F8E5E5', 'color' => '#A63E3E'],
            'under_repair' => ['label' => 'Under Repair', 'background' => '#F9ECD9', 'color' => '#99651F'],
        ];
    }

    /** @return array<string, array{label: string, background: string, color: string}> */
    public static function allocationStatuses(): array
    {
        return [
            'available' => ['label' => 'Available', 'background' => '#E8EDF0', 'color' => '#566773'],
            'allocated' => ['label' => 'Allocated', 'background' => '#E5EBF5', 'color' => '#435C85'],
        ];
    }

    /** @return array<string, array{label: string, background: string, color: string}> */
    public static function transferStatuses(): array
    {
        return [
            'none' => ['label' => 'No Transfer', 'background' => '#E8EDF0', 'color' => '#566773'],
            'requested' => ['label' => 'Transfer Requested', 'background' => '#EDE5F5', 'color' => '#70518E'],
            'approved' => ['label' => 'Approved', 'background' => '#EDE5F5', 'color' => '#70518E'],
            'dispatched' => ['label' => 'Dispatched', 'background' => '#EDE5F5', 'color' => '#70518E'],
            'in_transit' => ['label' => 'In Transit', 'background' => '#EDE5F5', 'color' => '#70518E'],
            'received' => ['label' => 'Received', 'background' => '#DCEEE7', 'color' => '#327565'],
            'rejected' => ['label' => 'Rejected', 'background' => '#F8E5E5', 'color' => '#A63E3E'],
            'cancelled' => ['label' => 'Cancelled', 'background' => '#E8EDF0', 'color' => '#566773'],
        ];
    }

    /** @return array<string, array{label: string, background: string, color: string}> */
    public static function lifecycles(): array
    {
        return [
            'active' => ['label' => 'Active', 'background' => '#DCEEE7', 'color' => '#327565'],
            'disposed' => ['label' => 'Disposed/Scrapped', 'background' => '#E8EDF0', 'color' => '#566773'],
        ];
    }
}
