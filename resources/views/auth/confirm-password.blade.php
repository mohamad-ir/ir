@extends('auth.layout')
@section('form')
    <h1 class="font-heading text-4xl font-medium text-ink">Confirm your password</h1>
    <p class="mt-2 text-muted">The consultation workspace contains confidential medical information. Please confirm your password to continue.</p>
    <form method="post" action="{{ route('password.confirm.store') }}" class="mt-8 space-y-5">
        @csrf
        <div>
            <label for="password" class="field-label">Password</label>
            <input id="password" type="password" name="password" required autofocus autocomplete="current-password" class="input">
            @error('password')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <button class="btn btn-primary btn-lg w-full">Confirm</button>
    </form>
    <p class="mt-8 text-center text-sm"><a href="{{ route('account.dashboard') }}" class="link">Back to my account</a></p>
@endsection
