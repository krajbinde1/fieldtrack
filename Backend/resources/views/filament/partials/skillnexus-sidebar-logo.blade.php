@php
    $logoUrl = \App\Support\BrandAssets::sidebarLogoUrl();
@endphp
<img
    class="sn-sidebar-logo"
    src="{{ $logoUrl }}"
    alt="{{ config('brand.product_name') }} logo"
>
