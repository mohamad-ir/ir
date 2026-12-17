@extends('emails.layout', ['title' => $headline])
@section('body')
    <p>Hello,</p>
    <p>{{ $text }}</p>
    @include('emails.partials-button', ['url' => $url, 'label' => $button])
    <p style="font-size:13px;color:#7a7f87">For your privacy this email does not include any case details. Please sign in to {{ setting('site.name') }} to read them. Reference: {{ $reference }}.</p>
@endsection
@section('footer')
    <p style="margin:0">{{ setting('site.name') }} · {{ url('/') }}</p>
@endsection
