<?php

namespace App\Services\Inspection;

use App\Models\Center;
use App\Models\InspectionParameter;
use App\Models\InspectionRelaxation;
use App\Support\Inspection\InspectionCatalog;
use Illuminate\Validation\ValidationException;

final class InspectionMeasurementService
{
    /**
     * @param  array<string, mixed>  $values
     * @return array{status: string, required_value: ?float, actual_value: ?float, shortfall: ?float, fulfillment_percentage: ?float, unit: ?string, values: array<string, mixed>}
     */
    public function evaluate(InspectionParameter $parameter, Center $center, array $values, ?string $manualStatus = null): array
    {
        $required = $this->requiredValue($parameter, $center);
        if ($required === null && isset($values['required']) && is_numeric($values['required'])) {
            $required = (float) $values['required'];
        }
        $actual = $this->actualValue($parameter, $values);
        $unit = $parameter->measurement_unit;
        $comparator = $parameter->comparator ?: 'minimum';

        if ($actual !== null && $actual < 0) {
            throw ValidationException::withMessages(['actual' => 'Negative and invalid measurement values are not allowed.']);
        }

        foreach (['length', 'width', 'height', 'available_quantity', 'functional_quantity', 'actual'] as $field) {
            if (isset($values[$field]) && is_numeric($values[$field]) && (float) $values[$field] < 0) {
                throw ValidationException::withMessages([$field => 'Negative and invalid measurement values are not allowed.']);
            }
        }

        if (! $parameter->isMeasurable()) {
            $status = InspectionCatalog::normalizeStatus($manualStatus);
            if (! in_array($status, ['yes', 'no', 'not_verified'], true) && $manualStatus !== null) {
                $status = InspectionCatalog::normalizeStatus($manualStatus);
            }

            return [
                'status' => $manualStatus === null ? 'not_verified' : (in_array($status, ['yes', 'no'], true) ? $status : InspectionCatalog::normalizeStatus($manualStatus)),
                'required_value' => $required,
                'actual_value' => $actual,
                'shortfall' => null,
                'fulfillment_percentage' => null,
                'unit' => $unit,
                'values' => $values,
            ];
        }

        if ($required === null) {
            $normalized = InspectionCatalog::normalizeStatus($manualStatus);
            $status = in_array($normalized, ['yes', 'no', 'partially_available'], true) ? $normalized : 'not_verified';

            return [
                'status' => $status,
                'required_value' => null,
                'actual_value' => $actual,
                'shortfall' => null,
                'fulfillment_percentage' => null,
                'unit' => $unit,
                'values' => $values + ['standard_pending_confirmation' => true],
            ];
        }

        if ($actual === null) {
            return [
                'status' => 'not_verified',
                'required_value' => $required,
                'actual_value' => null,
                'shortfall' => null,
                'fulfillment_percentage' => null,
                'unit' => $unit,
                'values' => $values,
            ];
        }

        $status = $this->compare($comparator, $actual, $required, $parameter);
        if (in_array($manualStatus, ['yes', 'compliant'], true) && $status !== 'yes') {
            throw ValidationException::withMessages(['status' => 'YES cannot be selected when the actual quantity is below the required standard.']);
        }

        $shortfall = max(0, $required - $actual);
        $fulfillment = $required > 0 ? round(min(100, ($actual / $required) * 100), 2) : null;

        return [
            'status' => $status,
            'required_value' => $required,
            'actual_value' => $actual,
            'shortfall' => $shortfall,
            'fulfillment_percentage' => $fulfillment,
            'unit' => $unit,
            'values' => $values,
        ];
    }

    public function requiredValue(InspectionParameter $parameter, Center $center): ?float
    {
        $relaxation = InspectionRelaxation::query()
            ->where('center_id', $center->id)
            ->where(function ($query) use ($parameter): void {
                $query->where('inspection_parameter_id', $parameter->id)
                    ->orWhere('parameter_code', $parameter->code);
            })
            ->latest('id')
            ->first();
        if ($relaxation && $relaxation->relaxed_standard !== null) {
            return (float) $relaxation->relaxed_standard;
        }

        $capacity = (int) ($center->approved_capacity ?: 0);
        $rule = $parameter->calculation_rule;

        if (in_array($rule, ['classroom_min_sqft', 'classroom_area', 'lab_min_sqft', 'capacity_x_10_sqft'], true)) {
            return (float) max(200, $capacity > 0 ? $capacity * 10 : 200);
        }

        if ($rule === 'room_area_div_25') {
            return 25.0;
        }

        if ($rule === 'pending_standard') {
            return null;
        }

        if (in_array($rule, ['approved_capacity', 'capacity'], true) && $capacity > 0) {
            return (float) $capacity;
        }

        if ($rule === 'minimum' && $parameter->required_measurement !== null) {
            $base = (float) $parameter->required_measurement;
            if (in_array($parameter->measurement_unit, ['sq_ft'], true) && $capacity > 0 && str_contains((string) $parameter->required_standard, '10 sq. ft.')) {
                return max($base, $capacity * 10);
            }

            return $base;
        }

        if ($parameter->required_quantity !== null) {
            return (float) $parameter->required_quantity;
        }

        if ($parameter->required_measurement !== null) {
            return (float) $parameter->required_measurement;
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function actualValue(InspectionParameter $parameter, array $values): ?float
    {
        if (isset($values['actual']) && is_numeric($values['actual'])) {
            return (float) $values['actual'];
        }

        $areaRule = in_array($parameter->calculation_rule, ['classroom_min_sqft', 'classroom_area', 'lab_min_sqft'], true)
            || in_array($parameter->measurement_unit, ['sq_ft', 'sq. ft.'], true);
        if ($areaRule && isset($values['length'], $values['width']) && is_numeric($values['length']) && is_numeric($values['width']) && empty($values['irregular_room'])) {
            return (float) $values['length'] * (float) $values['width'];
        }

        if (($parameter->calculation_rule === 'functional_minimum' || isset($values['functional_quantity'])) && isset($values['functional_quantity']) && is_numeric($values['functional_quantity'])) {
            return (float) $values['functional_quantity'];
        }

        foreach (['actual_quantity', 'actual_area', 'available_quantity'] as $field) {
            if (isset($values[$field]) && is_numeric($values[$field])) {
                return (float) $values[$field];
            }
        }

        return null;
    }

    private function compare(string $comparator, float $actual, float $required, InspectionParameter $parameter): string
    {
        if ($comparator === 'maximum') {
            if ($actual <= $required) {
                return 'yes';
            }

            return $actual > 0 ? 'no' : 'not_verified';
        }

        if ($actual >= $required) {
            return 'yes';
        }

        if ($actual > 0) {
            return 'partially_available';
        }

        return 'no';
    }
}
