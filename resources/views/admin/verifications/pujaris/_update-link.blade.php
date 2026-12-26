{{-- Private link for the priest to add or correct their own details. --}}
@if (\App\Models\PriestUpdate::available())
    @php
        $missing = array_map(fn ($key) => \App\Models\PriestUpdate::DETAILS[$key], \App\Models\PriestUpdate::missing($pujari));
        $token = session('priest_update_token');
        $mobile = preg_replace('/\D/', '', (string) $pujari->user?->mobile);
    @endphp
    <div class="card border-0 shadow-sm rounded-4 mt-4" id="update-link-card">
        {{-- Starts a little above the card, so the sticky top bar does not cover its title --}}
        <span id="update-link" class="position-absolute bottom-100 pt-5 pb-4 pe-none"></span>
        <div class="card-header"><h2 class="h5 mb-0"><i class="bi bi-link-45deg me-2 text-primary"></i>Update link</h2></div>
        <div class="card-body">
            <p class="small">{{ $missing ? 'Still missing: ' . implode(', ', $missing) . '.' : 'All details are filled in.' }}</p>
            @if ($token)
                @php
                    $link = rtrim((string) config('store.frontend_url'), '/') . '/priest-update/' . $token;
                    $message = "Namaste {$pujari->display_name},\nThis is your private PoojaGo link to update your details"
                        . ($missing ? ' (still missing: ' . mb_strtolower(implode(', ', $missing)) . ')' : '')
                        . ":\n{$link}\n\nIt works for " . \App\Models\PriestUpdate::LINK_DAYS . ' days. Please open it with your registered mobile number, and do not forward it.';
                @endphp
                <label for="updateLinkField" class="form-label">Send this link to the priest now</label>
                <input type="text" id="updateLinkField" class="form-control mb-2" value="{{ $link }}" readonly>
                <div class="d-flex flex-wrap gap-2 mb-2">
                    <a href="https://wa.me/{{ strlen($mobile) === 10 ? '91' . $mobile : ltrim($mobile, '0') }}?text={{ rawurlencode($message) }}" target="_blank" rel="noopener" class="btn btn-sm btn-success"><i class="bi bi-whatsapp me-1"></i>Send on WhatsApp</a>
                    <button type="button" class="btn btn-sm btn-outline-primary" data-copy-page="{{ $link }}"><i class="bi bi-copy me-1"></i><span aria-live="polite">Copy link</span></button>
                </div>
                <p class="form-text">For safety the link is shown only this once. If you lose it, make a new one.</p>
            @endif
            @if ($priestUpdate?->linkWorks())
                <p class="small mb-3">Link works until <x-time :at="$priestUpdate->expires_at" class="fw-semibold" />. {{ $priestUpdate->opened_at ? 'The priest has opened it.' : 'Not opened yet.' }}</p>
            @elseif ($priestUpdate?->token_hash && $priestUpdate->attempts >= \App\Models\PriestUpdate::MAX_ATTEMPTS)
                <p class="small text-danger-emphasis mb-3">The link was stopped after {{ \App\Models\PriestUpdate::MAX_ATTEMPTS }} wrong mobile numbers. Make a new one.</p>
            @elseif ($priestUpdate?->token_hash)
                <p class="small text-body-secondary mb-3">The last link has ended.</p>
            @else
                <p class="small text-body-secondary mb-3">The priest edits their own details, and you accept them here before the website changes.</p>
            @endif
            <div class="d-flex flex-wrap gap-2">
                <form action="{{ route('admin.verifications.pujaris.update-link.store', $pujari) }}" method="POST" @if ($priestUpdate?->linkWorks()) data-confirm="Make a new link? The link you sent before stops working." data-confirm-yes="Make new link" data-confirm-tone="primary" @endif>
                    @csrf
                    <button type="submit" class="btn btn-sm {{ $priestUpdate?->linkWorks() ? 'btn-outline-primary' : 'btn-primary' }}">{{ $priestUpdate?->linkWorks() ? 'Make a new link' : 'Make a link' }}</button>
                </form>
                @if ($priestUpdate?->linkWorks())
                    <form action="{{ route('admin.verifications.pujaris.update-link.destroy', $pujari) }}" method="POST" data-confirm="Cancel this link? The priest can no longer open it." data-confirm-yes="Cancel link">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-outline-danger">Cancel link</button>
                    </form>
                @endif
            </div>
        </div>
    </div>
@endif
