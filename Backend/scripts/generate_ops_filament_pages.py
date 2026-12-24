from pathlib import Path

pages = [
    ("StudentBatchDashboard", "Student & Batch Management", "Student Dashboard", "student-batches", 0, "student"),
    ("StudentsPage", "Student & Batch Management", "Students", "student-batches/students", 1, "student"),
    ("BatchesPage", "Student & Batch Management", "Batches", "student-batches/batches", 2, "student"),
    ("StudentAttendancePage", "Student & Batch Management", "Student Attendance", "student-batches/attendance", 3, "student"),
    ("StudentEntitlementsPage", "Student & Batch Management", "Student Entitlements", "student-batches/entitlements", 4, "student"),
    ("StudentOjtPage", "Student & Batch Management", "On-the-Job Training", "student-batches/ojt", 5, "student"),
    ("StudentAssessmentPage", "Student & Batch Management", "Assessment & Certification", "student-batches/assessment", 6, "student"),
    ("StudentPlacementPage", "Student & Batch Management", "Placement & Retention", "student-batches/placement", 7, "student"),
    ("StudentReportsPage", "Student & Batch Management", "Student Reports", "student-batches/reports", 8, "student"),
    ("AssetDashboard", "Asset & Equipment Management", "Asset Dashboard", "assets", 0, "asset"),
    ("AssetRegisterPage", "Asset & Equipment Management", "Asset Register", "assets/register", 1, "asset"),
    ("AssetAllocationPage", "Asset & Equipment Management", "Asset Allocation", "assets/allocation", 2, "asset"),
    ("AssetTransferPage", "Asset & Equipment Management", "Asset Transfer", "assets/transfer", 3, "asset"),
    ("AssetRepairPage", "Asset & Equipment Management", "Repair & Maintenance", "assets/repair", 4, "asset"),
    ("AssetStockVerificationPage", "Asset & Equipment Management", "Stock Verification", "assets/verification", 5, "asset"),
    ("AssetReportsPage", "Asset & Equipment Management", "Asset Reports", "assets/reports", 6, "asset"),
]

root = Path(__file__).resolve().parents[1]
page_dir = root / "app" / "Filament" / "Pages"
view_dir = root / "resources" / "views" / "filament" / "pages"
page_dir.mkdir(parents=True, exist_ok=True)
view_dir.mkdir(parents=True, exist_ok=True)

for class_name, group, label, slug, sort, kind in pages:
    access = "StudentBatchAccessService" if kind == "student" else "AssetAccessService"
    service = "StudentBatchService" if kind == "student" else "AssetService"
    ns = "StudentBatch" if kind == "student" else "Assets"
    view = slug.replace("/", "-")
    php = f"""<?php

namespace App\\Filament\\Pages;

use App\\Models\\User;
use App\\Services\\{ns}\\{access};
use App\\Services\\{ns}\\{service};
use BackedEnum;
use Filament\\Pages\\Page;
use Filament\\Support\\Icons\\Heroicon;

class {class_name} extends Page
{{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|\\UnitEnum|null $navigationGroup = '{group}';

    protected static ?int $navigationSort = {sort};

    protected static ?string $navigationLabel = '{label}';

    protected static ?string $title = '{label}';

    protected static ?string $slug = '{slug}';

    protected string $view = 'filament.pages.{view}';

    public static function canAccess(): bool
    {{
        $user = auth()->user();

        return $user instanceof User && app({access}::class)->canViewModule($user) && ! $user->isFinanceTeam();
    }}

    /** @return array<string, mixed> */
    public function payload(): array
    {{
        $user = auth()->user();
        if (! $user instanceof User) {{
            return [];
        }}

        $service = app({service}::class);
        if (method_exists($service, 'dashboard')) {{
            return $service->dashboard($user);
        }}

        return [];
    }}
}}
"""
    (page_dir / f"{class_name}.php").write_text(php, encoding="utf-8")
    blade = f"""<x-filament-panels::page>
    @include('filament.partials.ops-theme')
    @php $data = $this->payload(); $metrics = $data['metrics'] ?? []; @endphp
    <div class="ops-wrap">
        <div class="ops-note">{label}. Assigned-centre permissions apply. Full names and stages wrap.</div>
        <div class="ops-kpis">
            @foreach ($metrics as $key => $value)
                <div class="ops-kpi"><span>{{{{ str_replace('_', ' ', $key) }}}}</span><strong>{{{{ is_scalar($value) ? $value : '—' }}}}</strong></div>
            @endforeach
        </div>
        @if (!empty($data['note']))
            <div class="ops-note">{{{{ $data['note'] }}}}</div>
        @endif
    </div>
</x-filament-panels::page>
"""
    (view_dir / f"{view}.blade.php").write_text(blade, encoding="utf-8")

print("generated", len(pages), "pages")
