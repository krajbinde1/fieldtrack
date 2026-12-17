<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Account deletion request - SkillNexus</title>
    <style>
        body { margin: 0; background: #F8FAFC; color: #0F172A; font-family: Poppins, Segoe UI, sans-serif; }
        main { max-width: 40rem; margin: 0 auto; padding: 2rem 1.25rem 4rem; }
        h1 { color: #0B2D6B; }
        label { display: block; margin: 1rem 0; }
        input, textarea { width: 100%; box-sizing: border-box; padding: 0.7rem; border: 1px solid #E2E8F0; border-radius: 8px; }
        button { background: #0B2D6B; color: white; border: 0; border-radius: 8px; padding: 0.8rem 1rem; font-weight: 600; }
        a { color: #0D6EFD; }
    </style>
</head>
<body>
<main>
    <h1>Request SkillNexus account deletion</h1>
    @if(!empty($submitted))
        <p>The request was submitted. An administrator reviews it. Payroll, attendance, route history, and financial records are not deleted automatically.</p>
    @else
        <p>Use the Login ID issued by your organization. Submitting this form does not immediately delete the login or historical workforce records.</p>
        <p>हा फॉर्म पाठवल्याने लॉगिन किंवा पगार, उपस्थिती आणि आर्थिक नोंदी लगेच हटत नाहीत.</p>
        <form method="post" action="{{ route('privacy.deletion.store') }}">
            @csrf
            <label>Login ID
                <input name="login_id" value="{{ old('login_id') }}" required maxlength="255">
            </label>
            <label>Note (optional)
                <textarea name="statement" maxlength="2000" rows="4">{{ old('statement') }}</textarea>
            </label>
            @if($errors->any())
                <p>{{ $errors->first() }}</p>
            @endif
            <button type="submit">Submit deletion request</button>
        </form>
    @endif
    <p><a href="{{ route('privacy.show') }}">Privacy Policy</a></p>
</main>
</body>
</html>
