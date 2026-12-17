<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Privacy Policy - SkillNexus</title>
    <style>
        body { margin: 0; background: #F8FAFC; color: #0F172A; font-family: Poppins, Segoe UI, sans-serif; }
        main { max-width: 46rem; margin: 0 auto; padding: 2rem 1.25rem 4rem; }
        h1, h2 { color: #0B2D6B; }
        a { color: #0D6EFD; }
        .banner { background: #e6f7f4; border: 1px solid #00C2A8; border-radius: 12px; padding: 0.9rem 1rem; }
    </style>
</head>
<body>
<main>
    <p class="banner">This is the SkillNexus privacy policy prepared with the application. It is not a statement that the page has been published on codevizor.com.</p>
    {!! $policy !!}
    <p><a href="{{ route('privacy.deletion') }}">Request account deletion</a></p>
</main>
</body>
</html>
