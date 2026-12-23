<?php

namespace App\Http\Controllers;

use App\Models\Inspection;
use App\Models\User;
use App\Services\Inspection\InspectionAccessService;
use App\Services\Inspection\InspectionPdfService;
use Illuminate\Http\Request;

class InspectionReportController extends Controller
{
    public function pdf(Request $request, Inspection $inspection, InspectionAccessService $access, InspectionPdfService $pdf)
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $access->assertCanViewInspection($user, $inspection);
        abort_unless($access->canViewReports($user), 403);

        return $pdf->download($inspection, (string) $request->query('type', 'centre'));
    }
}
