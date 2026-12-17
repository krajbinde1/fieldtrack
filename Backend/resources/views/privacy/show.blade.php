@extends('privacy.layout')

@section('title', 'Privacy policy')

@section('content')
    <p class="note">This page can be opened without signing in. After an authorized deployment, its address is https://fieldtrack.paramsocialfoundation.org/privacy.</p>
    {!! $policy !!}
@endsection
