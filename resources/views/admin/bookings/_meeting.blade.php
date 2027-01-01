{{-- Google Meet link of one booking. $meetingBooking: a pooja or priest booking; $meetingAction: where the button posts. --}}
@php
    use App\Services\Meetings\BookingMeetings;
    $meeting = BookingMeetings::find($meetingBooking);
    $meetActive = BookingMeetings::active();
    $meet = BookingMeetings::details($meetingBooking);
    $canMake = $meetActive && $meetingBooking->booking_date && BookingMeetings::isOpen($meetingBooking) && BookingMeetings::needsLink($meetingBooking) && BookingMeetings::startsAt($meetingBooking)->addHours(3)->isFuture();
@endphp
@if ($meeting || $canMake)
    <x-panel title="Google Meet" icon="camera-video">
        @if ($meeting)
            <div class="mb-3">
                <x-status :tone="['ready' => 'success', 'pending' => 'warning'][$meeting->status] ?? 'secondary'">{{ ['ready' => 'Link ready', 'pending' => 'Waiting for the link'][$meeting->status] ?? 'Cancelled' }}</x-status>
            </div>
            @if ($meet && $meet['url'])
                <p class="mb-3"><a href="{{ $meet['url'] }}" class="fw-semibold text-break" target="_blank" rel="noopener noreferrer">{{ $meet['url'] }}</a></p>
            @endif
            @if ($meeting->status === 'pending' && $meeting->last_error)
                <p class="small">{{ \App\Services\Meetings\GoogleMeet::explain($meeting->last_error) }} Tries so far: {{ $meeting->attempts }}.</p>
            @endif
            @if ($meeting->status === 'ready')
                <div class="row g-3 mb-3">
                    <x-detail class="col-6" label="Customer">@if ($meeting->customer_emailed_at)Emailed <x-time :at="$meeting->customer_emailed_at" />@else Not emailed yet @endif</x-detail>
                    <x-detail class="col-6" label="Priest">@if ($meeting->priest_emailed_at)Emailed <x-time :at="$meeting->priest_emailed_at" />@else{{ $meeting->pujari_profile_id ? 'Not emailed yet' : 'No priest yet' }}@endif</x-detail>
                </div>
            @endif
        @else
            <p>This booking has no Google Meet link yet.</p>
        @endif
        @if ($canMake)
            <form method="POST" action="{{ $meetingAction }}" data-confirm="Email the Google Meet link to the customer and the priest?" data-confirm-tone="primary">
                @csrf
                <button class="btn btn-outline-primary w-100">{{ $meet && $meet['url'] ? 'Email the link again' : 'Create link and email it' }}</button>
            </form>
        @endif
    </x-panel>
@endif
