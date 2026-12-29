@php
    $tabs = \App\Filament\Support\AdminModuleTabs::current();
@endphp
@if ($tabs !== [])
    <nav class="sn-admin-tabs" aria-label="Section tabs">
        @foreach ($tabs as $tab)
            <a href="{{ $tab['url'] }}" class="{{ $tab['active'] ? 'is-active' : '' }}">{{ $tab['label'] }}</a>
        @endforeach
    </nav>
@endif
