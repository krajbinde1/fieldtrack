<?php

namespace App\Filament\Pages;

use App\Models\Center;
use App\Models\CenterWalletFundReturn;
use App\Models\User;
use App\Services\Wallets\WalletService;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;

class CenterWalletReturns extends Page
{
    protected static bool $shouldRegisterNavigation = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUturnLeft;

    protected static string|\UnitEnum|null $navigationGroup = 'Finance Management';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Fund Returns';

    protected static ?string $title = 'Fund Returns';

    protected static ?string $slug = 'center-wallets/returns';

    protected string $view = 'filament.pages.center-wallet-returns';

    public ?int $center_id = null;

    public ?string $amount = null;

    public ?string $return_date = null;

    public string $payment_mode = 'cash';

    public ?string $payment_reference = null;

    public ?string $remarks = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($user->isAdmin() || $user->isDirector() || $user->isCenterCoordinator() || $user->isCenterManager());
    }

    public function mount(): void
    {
        $this->return_date = now()->toDateString();
        $centers = $this->centers();
        $this->center_id = $centers[0]['id'] ?? null;
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    public function centers(): array
    {
        return app(WalletService::class)->visibleQuery(auth()->user())->get()
            ->map(fn ($wallet): array => ['id' => (int) $wallet->center_id, 'name' => (string) $wallet->center?->name])
            ->all();
    }

    /**
     * @return list<CenterWalletFundReturn>
     */
    public function returns(): array
    {
        $ids = app(WalletService::class)->visibleQuery(auth()->user())->pluck('center_id');

        return CenterWalletFundReturn::query()
            ->with(['center', 'requestedBy'])
            ->whereIn('center_id', $ids->isEmpty() ? [-1] : $ids)
            ->latest('id')
            ->limit(200)
            ->get()
            ->all();
    }

    public function submit(): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $user->isCenterManager(), 403);
        try {
            app(WalletService::class)->requestFundReturn($user, [
                'center_id' => $this->center_id,
                'amount' => $this->amount,
                'return_date' => $this->return_date,
                'payment_mode' => $this->payment_mode,
                'payment_reference' => $this->payment_reference,
                'remarks' => $this->remarks,
            ]);
        } catch (ValidationException $exception) {
            Notification::make()->title(collect($exception->errors())->flatten()->first() ?: 'Could not submit the return.')->danger()->send();

            return;
        }
        $this->amount = null;
        $this->payment_reference = null;
        $this->remarks = null;
        Notification::make()->title('Fund return submitted for Finance confirmation')->success()->send();
    }

    public function confirm(int $id): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $user->isAdmin(), 403);
        $return = CenterWalletFundReturn::query()->findOrFail($id);
        try {
            app(WalletService::class)->confirmFundReturn($user, $return);
        } catch (ValidationException $exception) {
            Notification::make()->title(collect($exception->errors())->flatten()->first() ?: 'Could not confirm the return.')->danger()->send();

            return;
        }
        Notification::make()->title('Fund return confirmed')->success()->send();
    }

    public function reject(int $id): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $user->isAdmin(), 403);
        $return = CenterWalletFundReturn::query()->findOrFail($id);
        try {
            app(WalletService::class)->rejectFundReturn($user, $return, 'Rejected from the fund return register.');
        } catch (ValidationException $exception) {
            Notification::make()->title(collect($exception->errors())->flatten()->first() ?: 'Could not reject the return.')->danger()->send();

            return;
        }
        Notification::make()->title('Fund return rejected')->success()->send();
    }
}
