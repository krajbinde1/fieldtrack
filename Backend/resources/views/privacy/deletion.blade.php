@extends('privacy.layout')

@section('title', 'Account deletion')

@section('content')
    <h1>Account deletion request</h1>
    <p class="note">This form can be used without signing in. After an authorized deployment, its address is https://fieldtrack.paramsocialfoundation.org/privacy/account-deletion.</p>
    @if (! empty($submitted))
        <p>If the Login ID and the registered mobile number or email match a SkillNexus account, an administrator will review the request. This page does not show whether an account was found. Submitting the form does not deactivate the login and does not delete payroll, attendance, or financial records.</p>
        <p>Questions can be sent to {{ $brand['support_email'] }} or {{ $brand['support_phone'] }}.</p>
    @else
        <p>An administrator reviews a matched request. Approval deactivates the login and signs its devices out. That step is not completed deletion. Payroll, attendance, route, and financial records stay until the organization approves a later removal.</p>
        @if ($errors->any())
            <div class="errors">Enter the Login ID and the mobile number or email registered on that account.</div>
        @endif
        <form method="post" action="{{ route('privacy.deletion.store') }}">
            @csrf
            <label for="login_id">Login ID</label>
            <input id="login_id" name="login_id" value="{{ old('login_id') }}" required autocomplete="username">
            <label for="contact">Registered mobile number or email</label>
            <input id="contact" name="contact" value="{{ old('contact') }}" required autocomplete="off">
            <label for="statement">Note (optional)</label>
            <textarea id="statement" name="statement" rows="4">{{ old('statement') }}</textarea>
            <button type="submit">Submit request</button>
        </form>
    @endif
@endsection
