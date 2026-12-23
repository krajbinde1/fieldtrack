<?php

namespace App\Services\Inspection;

use App\Models\InspectionDocumentType;
use App\Models\InspectionParameter;
use App\Models\InspectionSection;
use App\Models\InspectionTemplate;
use App\Models\InspectionTemplateVersion;
use App\Support\Inspection\InspectionCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class InspectionMasterService
{
    public function ensureSeeded(): void
    {
        DB::transaction(function (): void {
            $checklistA = InspectionTemplate::query()->firstOrCreate(
                ['code' => InspectionCatalog::CHECKLIST_A],
                [
                    'name' => 'Checklist A',
                    'full_name' => 'Internal Quality Inspection',
                    'scoring_mode' => 'internal_100_mark',
                    'master_data_ready' => false,
                ],
            );
            InspectionTemplateVersion::query()->firstOrCreate(
                ['inspection_template_id' => $checklistA->id, 'version' => 'A-1.0'],
                ['status' => 'awaiting_master_data', 'effective_from' => now(), 'snapshot' => ['questions' => []]],
            );

            $master = InspectionCatalog::checklistB();
            $checklistB = InspectionTemplate::query()->updateOrCreate(
                ['code' => InspectionCatalog::CHECKLIST_B],
                [
                    'name' => 'Regular Centre Inspection',
                    'full_name' => $master['full_name'] ?? 'DDU-GKY 2.0 Maharashtra Compliance Inspection',
                    'scoring_mode' => 'internal_compliance_percentage',
                    'master_data_ready' => true,
                ],
            );
            $version = InspectionTemplateVersion::query()->firstOrCreate(
                ['inspection_template_id' => $checklistB->id, 'version' => InspectionCatalog::VERSION_B],
                ['status' => 'active', 'effective_from' => now(), 'snapshot' => $master],
            );

            if ($version->parameters()->count() === 0) {
                $this->seedParameters($version, $master, InspectionCatalog::TYPE_REGULAR);
            } else {
                $this->enableUnifiedChecklistB($version);
                $this->enrichExistingParameters($version, InspectionCatalog::TYPE_REGULAR);
            }

            $ptr = InspectionCatalog::preTraining();
            $templateR = InspectionTemplate::query()->updateOrCreate(
                ['code' => InspectionCatalog::CHECKLIST_PTR],
                [
                    'name' => 'Pre-Training Readiness',
                    'full_name' => 'Pre-Training Readiness',
                    'scoring_mode' => 'internal_compliance_percentage',
                    'master_data_ready' => true,
                ],
            );
            $ptrVersion = InspectionTemplateVersion::query()->firstOrCreate(
                ['inspection_template_id' => $templateR->id, 'version' => InspectionCatalog::VERSION_PTR],
                ['status' => 'active', 'effective_from' => now(), 'snapshot' => $ptr],
            );
            if ($ptrVersion->parameters()->count() === 0) {
                $this->seedParameters($ptrVersion, $ptr, InspectionCatalog::TYPE_PRE_TRAINING);
            } else {
                $this->enrichExistingParameters($ptrVersion, InspectionCatalog::TYPE_PRE_TRAINING, $ptr);
                $this->syncMissingParameters($ptrVersion, $ptr, InspectionCatalog::TYPE_PRE_TRAINING);
            }

            foreach ($master['documents'] ?? [] as $document) {
                InspectionDocumentType::query()->updateOrCreate(
                    ['code' => $document['code']],
                    [
                        'name_mr' => $document['name_mr'],
                        'name_en' => $document['name_en'],
                        'label_mr' => $document['label_mr'],
                        'label_en' => $document['label_en'],
                        'sf_reference' => $document['sf_reference'],
                        'source_status' => $document['source_status'],
                        'sort_order' => $document['sort_order'],
                    ],
                );
            }
        });
    }

    public function activeVersion(string $checklist): InspectionTemplateVersion
    {
        $this->ensureSeeded();
        $template = InspectionTemplate::query()->where('code', $checklist)->firstOrFail();

        return $template->versions()->orderByDesc('id')->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $master
     */
    private function seedParameters(InspectionTemplateVersion $version, array $master, string $inspectionType): void
    {
        $sections = [];
        foreach ($master['sections'] ?? [] as $index => $section) {
            $sections[$section['code']] = InspectionSection::query()->create([
                'inspection_template_version_id' => $version->id,
                'code' => $section['code'],
                'name_mr' => $section['name_mr'],
                'name_en' => $section['name_en'],
                'source_clause' => $section['source_clause'] ?? null,
                'default_scope' => $section['default_scope'] ?? null,
                'sort_order' => $index + 1,
            ]);
        }

        foreach ($master['parameters'] ?? [] as $parameter) {
            $section = $sections[$parameter['section_code']] ?? null;
            if (! $section instanceof InspectionSection) {
                continue;
            }
            InspectionParameter::query()->create($this->parameterAttributes($version, $section, $parameter, $inspectionType));
        }

        $version->forceFill(['snapshot' => $master])->save();
    }

    private function enableUnifiedChecklistB(InspectionTemplateVersion $version): void
    {
        InspectionParameter::query()
            ->where('inspection_template_version_id', $version->id)
            ->where('enabled', false)
            ->update(['enabled' => true]);

        $master = InspectionCatalog::checklistB();
        if ($master !== []) {
            $version->forceFill(['snapshot' => $master])->save();
        }
    }

    /**
     * @param  array<string, mixed>|null  $master
     */
    private function enrichExistingParameters(InspectionTemplateVersion $version, string $inspectionType, ?array $master = null): void
    {
        if (! Schema::hasColumn('inspection_parameters', 'description_en')) {
            return;
        }

        $master ??= $inspectionType === InspectionCatalog::TYPE_PRE_TRAINING
            ? InspectionCatalog::preTraining()
            : InspectionCatalog::checklistB();
        $byCode = collect($master['parameters'] ?? [])->keyBy('code');

        InspectionParameter::query()
            ->where('inspection_template_version_id', $version->id)
            ->get()
            ->each(function (InspectionParameter $parameter) use ($byCode, $inspectionType): void {
                $source = $byCode->get($parameter->code, []);
                $description = $source['description_en']
                    ?? $source['question_en']
                    ?? $parameter->question_en;
                $standard = $source['required_standard']
                    ?? (($parameter->source_clause ? $parameter->source_clause.'. ' : '').($parameter->question_en ?: $parameter->question_mr));
                $parameter->forceFill([
                    'description_mr' => $source['description_mr'] ?? $parameter->description_mr ?? $parameter->question_mr,
                    'description_en' => $parameter->description_en ?: $description,
                    'required_standard' => $parameter->required_standard ?: $standard,
                    'measurement_unit' => $source['measurement_unit'] ?? $parameter->measurement_unit,
                    'calculation_rule' => $source['calculation_rule'] ?? $parameter->calculation_rule ?? (in_array($parameter->answer_type, ['quantity', 'measurement'], true) ? 'minimum' : 'qualitative'),
                    'comparator' => $source['comparator'] ?? $parameter->comparator ?? 'minimum',
                    'required_measurement' => $source['required_measurement'] ?? $parameter->required_measurement,
                    'applicability_criteria' => $source['applicability_criteria'] ?? $parameter->applicability_criteria ?? $parameter->applicability_rule,
                    'mandatory_readiness' => (bool) ($source['mandatory_readiness'] ?? $parameter->mandatory_readiness),
                    'master_version' => $source['master_version'] ?? $parameter->master_version ?? ($inspectionType === InspectionCatalog::TYPE_PRE_TRAINING ? InspectionCatalog::VERSION_PTR : InspectionCatalog::VERSION_B),
                    'inspection_type' => $inspectionType,
                    'requirement_level' => $source['requirement_level'] ?? $parameter->requirement_level ?? 'centre',
                    'source_page' => $source['source_page'] ?? $parameter->source_page,
                ])->save();
            });
    }

    /**
     * @param  array<string, mixed>  $parameter
     * @return array<string, mixed>
     */
    private function parameterAttributes(InspectionTemplateVersion $version, InspectionSection $section, array $parameter, string $inspectionType): array
    {
        $attributes = [
            'inspection_template_version_id' => $version->id,
            'inspection_section_id' => $section->id,
            'code' => $parameter['code'],
            'question_mr' => $parameter['question_mr'],
            'question_en' => $parameter['question_en'],
            'scope' => $parameter['scope'],
            'applicability_rule' => $parameter['applicability_rule'],
            'answer_type' => $parameter['answer_type'],
            'evidence_requirement' => $parameter['evidence_requirement'] ?? null,
            'required_quantity' => $parameter['required_quantity'] ?? null,
            'due_date_rule' => $parameter['due_date_rule'] ?? null,
            'source_status' => $parameter['source_status'],
            'source_document' => $parameter['source_document'] ?? null,
            'source_clause' => $parameter['source_clause'] ?? null,
            'notification_number' => $parameter['notification_number'] ?? null,
            'notification_date' => $parameter['notification_date'] ?? null,
            'source_url' => $parameter['source_url'] ?? null,
            'effective_date' => $parameter['effective_date'] ?? null,
            'verification_status' => $parameter['verification_status'] ?? null,
            'enabled' => true,
            'sort_order' => $parameter['sort_order'] ?? 0,
        ];

        if (Schema::hasColumn('inspection_parameters', 'description_en')) {
            $attributes += [
                'description_mr' => $parameter['description_mr'] ?? $parameter['question_mr'],
                'description_en' => $parameter['description_en'] ?? $parameter['question_en'],
                'required_standard' => $parameter['required_standard'] ?? (($parameter['source_clause'] ?? '').' '.($parameter['question_en'] ?? '')),
                'measurement_unit' => $parameter['measurement_unit'] ?? null,
                'calculation_rule' => $parameter['calculation_rule'] ?? (in_array($parameter['answer_type'], ['quantity', 'measurement'], true) ? 'minimum' : 'qualitative'),
                'comparator' => $parameter['comparator'] ?? 'minimum',
                'required_measurement' => $parameter['required_measurement'] ?? null,
                'applicability_criteria' => $parameter['applicability_criteria'] ?? $parameter['applicability_rule'],
                'mandatory_readiness' => (bool) ($parameter['mandatory_readiness'] ?? false),
                'master_version' => $parameter['master_version'] ?? ($inspectionType === InspectionCatalog::TYPE_PRE_TRAINING ? InspectionCatalog::VERSION_PTR : InspectionCatalog::VERSION_B),
                'inspection_type' => $inspectionType,
                'requirement_level' => $parameter['requirement_level'] ?? 'centre',
                'source_page' => $parameter['source_page'] ?? null,
            ];
        }

        return $attributes;
    }

    /**
     * @param  array<string, mixed>  $master
     */
    private function syncMissingParameters(InspectionTemplateVersion $version, array $master, string $inspectionType): void
    {
        $existing = $version->parameters()->pluck('code')->all();
        $missing = collect($master['parameters'] ?? [])->reject(fn (array $row) => in_array($row['code'], $existing, true));
        if ($missing->isEmpty()) {
            $version->forceFill(['snapshot' => $master])->save();

            return;
        }

        $sections = $version->sections()->get()->keyBy('code');
        foreach ($missing as $parameter) {
            $section = $sections->get($parameter['section_code']);
            if (! $section instanceof InspectionSection) {
                continue;
            }
            InspectionParameter::query()->create($this->parameterAttributes($version, $section, $parameter, $inspectionType));
        }

        $version->forceFill(['snapshot' => $master])->save();
    }
}
