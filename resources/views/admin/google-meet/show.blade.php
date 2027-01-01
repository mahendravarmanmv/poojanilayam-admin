@extends('admin.layouts.app')
@section('title', 'Google Meet')

@section('content')
@php $problem = \App\Services\Meetings\GoogleMeet::explain($connection?->last_error); @endphp
<x-page-head title="Google Meet" text="Makes a Google Meet link for every paid booking and emails it to the customer and the priest.">
    <x-slot:badge>
        @if ($connection)<x-status :tone="$connection->needsReconnect() ? 'danger' : 'success'">{{ $connection->needsReconnect() ? 'Connect again' : 'Connected' }}</x-status>
        @else<x-status tone="secondary">{{ $configured && $tablesExist ? 'Not connected' : 'Not set up' }}</x-status>@endif
    </x-slot:badge>
</x-page-head>

<div class="row"><div class="col-12 col-xl-8 d-flex flex-column gap-3">
    @if (! $tablesExist)
        <x-panel title="Not set up yet" icon="database">
            <p class="mb-0">The Google Meet tables are missing in the database. Run <span class="fw-semibold">google-meet.sql</span> first. Until then, bookings work as before, without links.</p>
        </x-panel>
    @elseif (! $configured)
        <x-panel title="Not set up yet" icon="key">
            <p>Add these two values to the .env file of the admin <span class="fw-semibold">and</span> of the website. Both sites need the same values. Until then, bookings work as before, without links.</p>
            <ul class="mb-0"><li class="text-break">GOOGLE_MEET_CLIENT_ID</li><li class="text-break">GOOGLE_MEET_CLIENT_SECRET</li></ul>
        </x-panel>
    @else
        <x-panel title="Google account" icon="camera-video">
            @if ($connection)
                <div class="row g-3 mb-4">
                    <x-detail class="col-12 col-sm-6" label="Connected as" :value="$connection->account_email" />
                    <x-detail class="col-12 col-sm-6" label="Connected on"><x-time :at="$connection->connected_at" /></x-detail>
                </div>
                @if ($problem)
                    <div class="alert alert-warning d-flex gap-3"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i><div>{{ $problem }}<div class="small">Last problem: <x-time :at="$connection->last_error_at" /></div></div></div>
                @endif
            @else
                <p>No account is connected, so bookings get no link. Connect the Google account that should own the meetings, and tick the box for Google Meet on Google's page.</p>
            @endif

            @if (session('test_link') && \App\Services\Meetings\GoogleMeet::isMeetLink(session('test_link')))
                <div class="bg-success-subtle rounded-3 p-3 mb-4">
                    <div class="fw-semibold">Test link</div>
                    <a href="{{ session('test_link') }}" class="text-break" target="_blank" rel="noopener noreferrer">{{ session('test_link') }}</a>
                </div>
            @endif

            <div class="d-flex flex-wrap gap-2">
                <form method="POST" action="{{ route('admin.google-meet.connect') }}">@csrf
                    <button class="btn {{ $connection && ! $connection->needsReconnect() ? 'btn-outline-primary' : 'btn-primary' }}">{{ $connection ? 'Connect again or change account' : 'Connect' }}</button>
                </form>
                @if ($connection)
                    <form method="POST" action="{{ route('admin.google-meet.test') }}">@csrf<button class="btn btn-primary">Create a test link</button></form>
                    <form method="POST" action="{{ route('admin.google-meet.disconnect') }}" data-confirm="Disconnect Google Meet? New bookings will get no link." data-confirm-tone="danger">@csrf @method('DELETE')<button class="btn btn-outline-danger">Disconnect</button></form>
                @endif
            </div>
        </x-panel>
    @endif

    <x-panel title="Callback address" icon="link-45deg">
        <p>Save this exact address in Google Cloud, under "Authorized redirect URIs" of the Google Meet client.</p>
        <div class="bg-body-tertiary rounded-3 p-3 fw-semibold text-break">{{ $callbackUrl }}</div>
    </x-panel>
</div></div>
@endsection
