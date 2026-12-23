@php
    $sidebarLogo = public_path('brand/skillnexus-logo-sidebar.png');
    $logoUrl = asset('brand/skillnexus-logo-sidebar.png');
    if (is_file($sidebarLogo)) {
        $logoUrl .= '?v='.filemtime($sidebarLogo);
    }
@endphp
<img
    class="sn-sidebar-logo"
    src="{{ $logoUrl }}"
    alt="{{ config('brand.product_name') }} logo"
>
