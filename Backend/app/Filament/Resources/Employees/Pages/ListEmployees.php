<?php

namespace App\Filament\Resources\Employees\Pages;

use App\Filament\Concerns\InteractsWithCenterTeamDirectory;
use App\Filament\Resources\Employees\EmployeeResource;
use App\Models\Employee;
use App\Models\User;
use App\Services\OrganizationAccessService;
use App\Services\TeamCenterDirectory;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Url;

class ListEmployees extends ListRecords
{
    use InteractsWithCenterTeamDirectory;

    protected static string $resource = EmployeeResource::class;

    #[Url(as: 'view')]
    public string $teamLayout = 'list';

    public function mount(): void
    {
        parent::mount();
        $this->restoreTeamDirectoryState();
    }

    public static function authorizeResourceAccess(): void
    {
        abort_if(auth()->user()?->isAdmin() === true, 403);
        abort_unless(static::getResource()::canAccess(), 403);
    }

    public function getSubheading(): string|Htmlable|null
    {
        return 'Review each center, its Center Manager, and the rest of the team.';
    }

    public function setLayout(string $layout): void
    {
        if (! in_array($layout, ['list', 'hierarchy'], true)) {
            return;
        }

        $this->teamLayout = $layout;
    }

    public function content(Schema $schema): Schema
    {
        if ($this->teamLayout === 'hierarchy') {
            return $schema->components([
                View::make('filament.employees.hierarchy')
                    ->viewData(fn (): array => ['tree' => $this->hierarchyTree()]),
            ]);
        }

        return $schema->components([
            View::make('filament.employees.center-teams')
                ->viewData(fn (): array => ['directory' => $this->centerTeamCards()]),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('listView')
                ->label('List View')
                ->icon('heroicon-o-list-bullet')
                ->color(fn (): string => $this->teamLayout === 'list' ? 'primary' : 'gray')
                ->action(fn () => $this->setLayout('list')),
            Action::make('hierarchyView')
                ->label('Hierarchy View')
                ->icon('heroicon-o-rectangle-group')
                ->color(fn (): string => $this->teamLayout === 'hierarchy' ? 'primary' : 'gray')
                ->action(fn () => $this->setLayout('hierarchy')),
            CreateAction::make(),
            Action::make('createProjectManager')
                ->label('Add Project Manager')
                ->url(fn (): string => \App\Filament\Resources\OrgUsers\OrgUserResource::getUrl('create'))
                ->visible(fn (): bool => auth()->user() instanceof User
                    && app(OrganizationAccessService::class)->canManageProjectHeads(auth()->user())
                    && in_array(\App\Enums\UserRole::ProjectHead->value, app(OrganizationAccessService::class)->creatableOrgUserRoles(auth()->user()), true)),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function hierarchyTree(): array
    {
        $actor = auth()->user();
        if (! $actor instanceof User) {
            return [];
        }

        $access = app(OrganizationAccessService::class);
        $tree = [];
        foreach (app(TeamCenterDirectory::class)->grouped($actor) as $group) {
            $centerId = (int) $group['center']->id;
            $manager = collect($group['managers'] ?? [])
                ->filter(fn ($user): bool => $user instanceof User)
                ->map(fn (User $user): array => $this->managerCard($actor, $access, $user, $centerId))
                ->values()
                ->all();
            $employees = $group['employees']
                ->map(fn (Employee $employee): array => $this->employeeCard($actor, $access, $employee, $centerId))
                ->all();

            if ($manager === [] && $employees === []) {
                continue;
            }

            $tree[] = [
                'id' => (int) $group['center']->id,
                'name' => $group['center']->name,
                'managers' => $manager,
                'employees' => $employees,
            ];
        }

        return $tree;
    }
}
