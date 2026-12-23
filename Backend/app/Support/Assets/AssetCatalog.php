<?php

namespace App\Support\Assets;

final class AssetCatalog
{
    /** @return list<array{code: string, name: string}> */
    public static function defaultCategories(): array
    {
        return [
            ['code' => 'IT', 'name' => 'IT Equipment'],
            ['code' => 'TAB', 'name' => 'Tablets'],
            ['code' => 'FUR', 'name' => 'Furniture & Fixtures'],
            ['code' => 'LAB', 'name' => 'Domain Lab Equipment'],
            ['code' => 'CCTV', 'name' => 'CCTV & Security'],
            ['code' => 'BIO', 'name' => 'Biometric Equipment'],
            ['code' => 'ELE', 'name' => 'Electrical Equipment'],
            ['code' => 'HST', 'name' => 'Hostel Assets'],
            ['code' => 'KIT', 'name' => 'Kitchen & Mess'],
            ['code' => 'SAF', 'name' => 'Safety Equipment'],
            ['code' => 'OTH', 'name' => 'Other Assets'],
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
