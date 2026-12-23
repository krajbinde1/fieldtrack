<?php

namespace App\Services\Inspection;

use App\Models\Inspection;
use App\Support\Inspection\InspectionCatalog;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

final class InspectionPdfService
{
    public function __construct(
        private readonly InspectionScoringService $scoring,
    ) {}

    public function download(Inspection $inspection, string $type = 'centre'): Response
    {
        $inspection->load(['center.scheme', 'inspector', 'answers.parameter.section', 'answers.batch', 'correctiveActions', 'version', 'scores', 'documentVerifications.type', 'documentVerifications.verifier', 'evidence']);
        $scores = $inspection->status === 'submitted'
            ? $this->scoring->frozenScores($inspection)
            : $this->scoring->scoreInspection($inspection);
        $fontRegular = str_replace('\\', '/', resource_path('fonts/NotoSansDevanagari-Regular.ttf'));
        $fontBold = str_replace('\\', '/', resource_path('fonts/NotoSansDevanagari-Bold.ttf'));

        $pdf = Pdf::loadView('inspection.report', [
            'inspection' => $inspection,
            'scores' => $scores,
            'type' => $type,
            'answers' => InspectionCatalog::answerStatuses(),
            'centreStages' => InspectionCatalog::centreStages(),
            'batchStages' => InspectionCatalog::batchStages(),
            'fontRegular' => $fontRegular,
            'fontBold' => $fontBold,
            'logo' => public_path('brand/skillnexus-logo.png'),
        ])->setPaper('a4');

        $name = ($inspection->reference_number ?: 'inspection').'-'.$type.'.pdf';

        return $pdf->download($name);
    }
}
