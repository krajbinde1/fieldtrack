<?php

namespace App\Http\Controllers;

use App\Filament\Pages\ManageCenterIncomes;
use App\Models\CenterIncome;
use App\Models\User;
use App\Services\Finance\CenterIncomeAttachmentService;
use App\Services\OrganizationAccessService;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CenterIncomeDocumentController extends Controller
{
    public function __construct(
        private readonly CenterIncomeAttachmentService $attachments,
        private readonly OrganizationAccessService $access,
    ) {}

    public function preview(Request $request, CenterIncome $income, string $document): StreamedResponse
    {
        $this->authorizeDocument($request, $income);

        return $this->attachments->stream($income, $document, false);
    }

    public function download(Request $request, CenterIncome $income, string $document): StreamedResponse
    {
        $this->authorizeDocument($request, $income);

        return $this->attachments->stream($income, $document, true);
    }

    private function authorizeDocument(Request $request, CenterIncome $income): void
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        abort_unless($user->canAccessPanel(Filament::getPanel('admin')), 403);
        abort_unless(ManageCenterIncomes::canAccess(), 403);
        abort_unless($this->access->centerQuery($user)->whereKey((int) $income->center_id)->exists(), 403);
    }
}
