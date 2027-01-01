<?php

namespace App\Filament\Pages;

use App\Enums\WalletEntryType;
use App\Enums\WalletTransactionType;
use App\Models\User;
use App\Services\Wallets\WalletService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class CenterWalletLedger extends Page
{
    protected static bool $shouldRegisterNavigation = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static string|\UnitEnum|null $navigationGroup = 'Finance Management';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Wallet Ledger';

    protected static ?string $title = 'Wallet Ledger';

    protected static ?string $slug = 'center-wallets/ledger';

    protected string $view = 'filament.pages.center-wallet-ledger';

    public ?int $centerId = null;

    public ?string $financialYear = null;

    public ?string $from = null;

    public ?string $to = null;

    public ?string $transactionType = null;

    public ?string $entryType = null;

    public ?string $reference = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($user->isAdmin() || $user->isDirector() || $user->isCenterCoordinator() || $user->isCenterManager() || $user->isFinanceTeam());
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->centerId = request()->integer('center') ?: null;
        $this->financialYear = request('financial_year');
        $this->from = request('from');
        $this->to = request('to');
        $this->transactionType = request('transaction_type');
        $this->entryType = request('entry_type');
        $this->reference = request('reference');
    }

    /**
     * @return list<array{id: int, label: string}>
     */
    public function centers(): array
    {
        return app(WalletService::class)->visibleQuery(auth()->user())
            ->get()
            ->map(fn ($wallet): array => [
                'id' => (int) $wallet->center_id,
                'label' => trim(($wallet->center?->scheme?->name ? $wallet->center->scheme->name.' — ' : '').($wallet->center?->name ?? 'Center')),
            ])
            ->all();
    }

    /**
     * @return array<string, string>
     */
    public function typeOptions(): array
    {
        return WalletTransactionType::options();
    }

    /**
     * @return array<string, string>
     */
    public function entryOptions(): array
    {
        return [
            WalletEntryType::Credit->value => 'Credit',
            WalletEntryType::Debit->value => 'Debit',
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function ledger(): ?array
    {
        if ($this->centerId === null) {
            return null;
        }

        $ledger = app(WalletService::class)->ledger(auth()->user(), (int) $this->centerId, [
            'financial_year' => $this->financialYear,
            'from' => $this->from,
            'to' => $this->to,
            'transaction_type' => $this->transactionType,
            'entry_type' => $this->entryType,
            'reference' => $this->reference,
            'paginate' => false,
        ]);
        unset($ledger['all_rows']);
        $summary = app(WalletService::class)->summary(app(WalletService::class)->ensureForCenter((int) $this->centerId));
        $ledger['available_balance'] = $summary['available_balance'];

        return $ledger;
    }
}
