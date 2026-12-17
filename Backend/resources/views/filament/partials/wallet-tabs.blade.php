@include('filament.partials.wallet-page-styles')
@php
    $walletTabs = [
        ['label' => 'Overview', 'page' => \App\Filament\Pages\CenterWalletOverview::class],
        ['label' => 'Add Funds', 'page' => \App\Filament\Pages\AddCenterWalletFunds::class],
        ['label' => 'Fund Transfer History', 'page' => \App\Filament\Pages\CenterWalletTransfers::class],
        ['label' => 'Fund Returns', 'page' => \App\Filament\Pages\CenterWalletReturns::class],
        ['label' => 'Wallet Ledger', 'page' => \App\Filament\Pages\CenterWalletLedger::class],
        ['label' => 'Wallet Reports', 'page' => \App\Filament\Pages\CenterWalletReports::class],
    ];
@endphp
<nav class="ft-wallet-tabs" aria-label="Center Wallet">
    @foreach ($walletTabs as $tab)
        @continue(! $tab['page']::canAccess())
        <a href="{{ $tab['page']::getUrl() }}" @class(['is-active' => request()->routeIs($tab['page']::getRouteName())])>{{ $tab['label'] }}</a>
    @endforeach
</nav>
