@extends('admin.layouts.app')
@section('title', 'Ticket ' . $ticket->ticket_id)

@section('content')
@php
    $customer = $ticket->customerProfile?->user;
    $loose = $ticket->attachments->whereNull('support_ticket_message_id');
@endphp
<x-page-head :title="$ticket->subject" :text="'Ticket ' . $ticket->ticket_id" :back="route('admin.support.index')" back-text="All tickets">
    <x-slot:badge><x-status :value="$ticket->status" :tone="$ticket->status === 'open' ? 'warning' : ($ticket->status === 'closed' ? 'secondary' : null)">{{ $statuses[$ticket->status] ?? ucfirst($ticket->status) }}</x-status></x-slot:badge>
</x-page-head>

<div class="row g-3">
    <div class="col-12 col-lg-8 d-flex flex-column gap-3">
        <x-panel title="Conversation">
            <div class="d-flex flex-column gap-3">
                @if ($ticket->description && $ticket->messages->first()?->message !== $ticket->description)
                    <div class="bg-body-tertiary rounded-4 p-3 me-lg-5"><div class="small text-body-secondary mb-1"><strong class="text-body">{{ $customer?->name ?? 'Customer' }}</strong> <x-time :at="$ticket->created_at" /></div><div class="text-break">{!! nl2br(e($ticket->description)) !!}</div></div>
                @endif
                @foreach ($ticket->messages as $message)
                    @php $ours = $message->sender_type === 'admin'; @endphp
                    <div class="rounded-4 p-3 {{ $message->is_internal ? 'bg-warning-subtle ms-lg-5' : ($ours ? 'bg-primary-subtle ms-lg-5' : 'bg-body-tertiary me-lg-5') }}">
                        <div class="small text-body-secondary mb-1"><strong class="text-body">{{ $message->user?->name ?? ($ours ? 'Our team' : 'Customer') }}</strong> <x-time :at="$message->sent_at ?? $message->created_at" />@if ($message->is_internal) <span class="fw-semibold text-warning-emphasis"><i class="bi bi-lock-fill"></i> Private note</span>@endif</div>
                        <div class="text-break">{!! nl2br(e($message->message)) !!}</div>
                        @include('admin.support._files', ['list' => $ticket->attachments->where('support_ticket_message_id', $message->id)])
                    </div>
                @endforeach
                @if ($loose->isNotEmpty())<div><div class="small fw-semibold">Files sent with the ticket</div>@include('admin.support._files', ['list' => $loose])</div>@endif
            </div>
        </x-panel>
        <x-panel title="Reply">
            <form action="{{ route('admin.support.reply', $ticket) }}" method="POST">
                @csrf
                <label class="visually-hidden" for="message">Message</label>
                <textarea name="message" id="message" rows="4" maxlength="5000" class="form-control mb-3 @error('message') is-invalid @enderror" placeholder="Write to the customer">{{ old('message') }}</textarea>
                <div class="d-flex flex-wrap align-items-center gap-3">
                    <div class="d-flex align-items-center gap-2"><label class="text-nowrap" for="status">Status</label><select name="status" id="status" class="form-select">@foreach ($statuses as $key => $label)<option value="{{ $key }}" @selected(old('status', $ticket->status === 'open' ? 'in_progress' : $ticket->status) === $key)>{{ $label }}</option>@endforeach</select></div>
                    <div class="form-check mb-0"><input type="checkbox" class="form-check-input" name="is_internal" id="is_internal" value="1" @checked(old('is_internal'))><label class="form-check-label" for="is_internal">Private note, hidden from the customer</label></div>
                    <button type="submit" class="btn btn-primary ms-sm-auto"><i class="bi bi-send me-1"></i> Send</button>
                </div>
            </form>
        </x-panel>
    </div>
    <div class="col-12 col-lg-4 d-flex flex-column gap-3">
        <x-panel title="Customer">
            <div class="row g-3">
                <x-detail class="col-12" label="Name">@if ($customer)<a href="{{ route('admin.customers.show', $customer->id) }}">{{ $customer->name }}</a>@else-@endif</x-detail>
                <x-detail class="col-12" label="Email" :value="$customer?->email" />
                <x-detail class="col-6" label="Phone" :value="$customer?->mobile" />
                <x-detail class="col-6" label="Raised"><x-time :at="$ticket->created_at" format="d M Y" /></x-detail>
                <x-detail class="col-6" label="Type" :value="$ticket->category->name" />
                <x-detail class="col-6" label="Priority" :value="$ticket->priority->name" />
            </div>
        </x-panel>
        @if ($ticket->statusHistories->isNotEmpty())
            <x-panel title="History">
                <ul class="list-unstyled pg-timeline mb-0">
                    @foreach ($ticket->statusHistories as $step)
                        <li><div class="fw-semibold">{{ $statuses[$step->to_status] ?? \Illuminate\Support\Str::headline($step->to_status) }}</div><div class="small text-body-secondary"><x-time :at="$step->changed_at" />{{ $step->changedBy ? ', ' . $step->changedBy->name : '' }}</div></li>
                    @endforeach
                </ul>
            </x-panel>
        @endif
    </div>
</div>
@endsection
