<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'SkillNexus ERP') — {{ $brand['product_name'] ?? 'SkillNexus ERP' }}</title>
    <link rel="icon" href="{{ asset('brand/favicon.ico') }}?v={{ is_file(public_path('brand/favicon.ico')) ? filemtime(public_path('brand/favicon.ico')) : '1' }}">
    <style>
        :root {
            --navy: {{ $brand['colors']['primary'] ?? '#0B2D6B' }};
            --blue: {{ $brand['colors']['secondary'] ?? '#0D6EFD' }};
            --teal: {{ $brand['colors']['accent'] ?? '#F97316' }};
            --ink: #142033;
            --muted: #5c6b80;
            --line: #d7e0ee;
            --paper: #f4f7fb;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            color: var(--ink);
            background: var(--paper);
            font-family: Poppins, "Segoe UI", sans-serif;
            line-height: 1.55;
        }
        header {
            background: var(--navy);
            color: #fff;
        }
        .bar {
            max-width: 920px;
            margin: 0 auto;
            padding: 20px 20px 18px;
            display: flex;
            gap: 14px;
            align-items: center;
        }
        .bar img { width: 44px; height: 44px; border-radius: 10px; background: #fff; }
        .bar strong { display: block; font-size: 1.15rem; }
        .bar span { display: block; color: #d5e4ff; font-size: 0.9rem; }
        .accent { height: 4px; background: linear-gradient(90deg, var(--blue), var(--teal)); }
        main { max-width: 920px; margin: 0 auto; padding: 24px 20px 48px; }
        .card {
            background: #fff;
            border: 1px solid var(--line);
            border-radius: 16px;
            padding: 22px 20px;
        }
        a { color: var(--blue); }
        h1 { font-size: 1.7rem; line-height: 1.25; margin: 0 0 8px; }
        h2 { font-size: 1.2rem; margin-top: 1.6rem; }
        label { display: block; font-weight: 650; margin: 14px 0 6px; }
        input, textarea {
            width: 100%;
            border: 1px solid var(--line);
            border-radius: 10px;
            padding: 12px;
            font: inherit;
        }
        button {
            margin-top: 16px;
            background: var(--navy);
            color: #fff;
            border: 0;
            border-radius: 10px;
            padding: 12px 16px;
            font: inherit;
            font-weight: 650;
            cursor: pointer;
        }
        .note { color: var(--muted); }
        .errors { color: #9b1c1c; background: #fde8e8; border-radius: 10px; padding: 10px 12px; }
        footer {
            border-top: 1px solid var(--line);
            color: var(--muted);
            font-size: 0.92rem;
        }
        .foot { max-width: 920px; margin: 0 auto; padding: 18px 20px 28px; }
        @media (max-width: 640px) {
            h1 { font-size: 1.4rem; }
            .card { padding: 16px 14px; }
            .bar { align-items: flex-start; }
        }
    </style>
</head>
<body>
    <header>
        <div class="bar">
            <img src="{{ asset('brand/skillnexus-icon.png') }}" alt="{{ $brand['product_name'] ?? 'SkillNexus ERP' }}">
            <div>
                <strong>{{ $brand['product_name'] ?? 'SkillNexus ERP' }}</strong>
                <span>{{ $brand['tagline'] ?? 'Everything in One Ecosystem' }}</span>
            </div>
        </div>
        <div class="accent"></div>
    </header>
    <main>
        <div class="card">
            @yield('content')
        </div>
    </main>
    <footer>
        <div class="foot">
            <div>{{ $brand['developer'] ?? 'Codevizor Technologies Pvt. Ltd.' }}</div>
            <div>{{ $brand['office_address'] ?? '' }}</div>
            <div>
                <a href="mailto:{{ $brand['support_email'] ?? 'support@codevizor.com' }}">{{ $brand['support_email'] ?? 'support@codevizor.com' }}</a>
                · {{ $brand['support_phone'] ?? '+91 9145433001' }}
            </div>
            <div><a href="{{ route('privacy.show') }}">Privacy policy</a> · <a href="{{ route('privacy.deletion') }}">Account deletion request</a></div>
        </div>
    </footer>
</body>
</html>
