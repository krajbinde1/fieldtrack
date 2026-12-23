<?php

namespace App\Services\Inspection;

use App\Models\InspectionDocumentType;
use App\Models\InspectionParameter;
use App\Models\InspectionSection;
use App\Models\InspectionTemplate;
use App\Models\InspectionTemplateVersion;
use App\Support\Inspection\InspectionCatalog;
use Illuminate\Support\Facades\DB;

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
                    'name' => 'Checklist B',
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
                $this->seedChecklistB($version, $master);
            } else {
                $this->enableUnifiedChecklistB($version);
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
    private function seedChecklistB(InspectionTemplateVersion $version, array $master): void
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
            InspectionParameter::query()->create([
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
            ]);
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
}
