@extends('layouts.app')
@section('content')
    <div class="border-b border-line bg-surface">
        <div class="container-site flex flex-col gap-6 py-8 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-center gap-4">
                <x-avatar :user="auth()->user()" size="md" />
                <div>
                    <h1 class="font-heading text-3xl font-medium text-ink">{{ auth()->user()->displayName() }}</h1>
                    <p class="text-sm text-muted">{{ auth()->user()->careerStageLabel() }} @if(auth()->user()->institution) · {{ auth()->user()->institution }} @endif</p>
                </div>
            </div>
            <nav class="flex flex-wrap gap-1 rounded-full bg-subtle p-1 ring-1 ring-line" aria-label="Account">
                <a href="{{ route('account.dashboard') }}" class="rounded-full px-4 py-2 text-sm font-medium transition {{ request()->routeIs('account.dashboard') ? 'bg-surface text-ink shadow-sm' : 'text-muted hover:text-ink' }}">My learning</a>
                @php($consultMenu = \App\Support\ConsultationMenu::for(auth()->user()))
                @if ($consultMenu['consultations'])
                    <a href="{{ route('account.consultations.index') }}" class="relative rounded-full px-4 py-2 text-sm font-medium transition {{ request()->routeIs('account.consultations.*') ? 'bg-surface text-ink shadow-sm' : 'text-muted hover:text-ink' }}">Consultations @if ($consultMenu['unread'])<span class="ml-1 inline-grid min-w-5 place-items-center rounded-full bg-accent px-1.5 text-[0.7rem] font-semibold text-white" aria-label="{{ $consultMenu['unread'] }} with new activity">{{ $consultMenu['unread'] }}</span>@endif</a>
                @endif
                @if ($consultMenu['review'])
                    <a href="{{ route('account.review.index') }}" class="relative rounded-full px-4 py-2 text-sm font-medium transition {{ request()->routeIs('account.review.*') ? 'bg-surface text-ink shadow-sm' : 'text-muted hover:text-ink' }}">Review @if ($consultMenu['reviewUnread'])<span class="ml-1 inline-grid min-w-5 place-items-center rounded-full bg-highlight px-1.5 text-[0.7rem] font-semibold text-white" aria-label="{{ $consultMenu['reviewUnread'] }} with new activity">{{ $consultMenu['reviewUnread'] }}</span>@endif</a>
                @endif
                <a href="{{ route('account.billing') }}" class="rounded-full px-4 py-2 text-sm font-medium transition {{ request()->routeIs('account.billing') ? 'bg-surface text-ink shadow-sm' : 'text-muted hover:text-ink' }}">Billing</a>
                <a href="{{ route('account.profile') }}" class="rounded-full px-4 py-2 text-sm font-medium transition {{ request()->routeIs('account.profile') ? 'bg-surface text-ink shadow-sm' : 'text-muted hover:text-ink' }}">Settings</a>
                <form method="post" action="{{ route('logout') }}">@csrf<button class="rounded-full px-4 py-2 text-sm font-medium text-muted hover:text-ink">Sign out</button></form>
            </nav>
        </div>
    </div>
    <div class="container-site py-10 lg:py-12">
        @if (session('status'))
            <div class="mb-8 rounded-ui bg-accent/10 px-4 py-3 text-sm ring-1 ring-accent/20" role="status">{{ session('status') }}</div>
        @endif
        @if (session('error'))
            <div class="mb-8 rounded-ui bg-red-50 px-4 py-3 text-sm text-red-800 ring-1 ring-red-200" role="alert">{{ session('error') }}</div>
        @endif
        @if (! auth()->user()->hasVerifiedEmail())
            <div class="mb-8 flex flex-wrap items-center justify-between gap-3 rounded-ui bg-highlight/10 px-4 py-3 text-sm ring-1 ring-highlight/25">
                <span>Please verify your email address to secure your account.</span>
                <form method="post" action="{{ route('verification.send') }}">@csrf<button class="link">Resend link</button></form>
            </div>
        @endif
        @yield('account')
    </div>
@endsection
