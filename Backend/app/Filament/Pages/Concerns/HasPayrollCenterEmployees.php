<?php

namespace App\Filament\Pages\Concerns;

trait HasPayrollCenterEmployees
{
    public function updatedCenterId($value): void
    {
        $this->employeeId = null;
        if (property_exists($this, 'correctionEmployeeId')) {
            $this->correctionEmployeeId = null;
        }
    }

    public function employeeSelectDisabled(): bool
    {
        return $this->centerId === null || $this->centerId === '';
    }
}