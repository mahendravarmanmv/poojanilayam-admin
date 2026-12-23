{{-- The priest's own page on the website: link to share, and its short address. --}}
@php
    $pageHandle = \App\Models\PriestPageLink::handleFor($pujari);
    $pageBase = rtrim((string) config('store.frontend_url'), '/') . '/';
    $pageUrl = $pageBase . $pageHandle;
    $pageIsPublic = $pujari->is_active && $pujari->verification_status === 'approved' && $pujari->profile_status !== 'incomplete';
@endphp
<div class="card border-0 shadow-sm rounded-4 mt-4" id="personal-page">
    <div class="card-header bg-body py-3">
        <h6 class="fw-bold mb-0"><i class="bi bi-globe2 me-2 text-primary"></i>Personal Page</h6>
    </div>
    <div class="card-body">
        @if (! $pageHandle)
            <p class="text-muted small mb-0">The priest gets a personal page to share as soon as they are approved.</p>
        @else
            @if ($pageIsPublic)
                <a href="{{ $pageUrl }}" target="_blank" rel="noopener" class="fw-semibold text-break d-block mb-3">{{ preg_replace('#^https?://#', '', $pageUrl) }}</a>
                <div class="d-flex flex-wrap gap-2 mb-4">
                    <button type="button" class="btn btn-sm btn-primary" data-copy-page="{{ $pageUrl }}"><i class="bi bi-copy me-1"></i><span aria-live="polite">Copy link</span></button>
                    <a href="https://wa.me/?text={{ rawurlencode('Namaste! This is your personal page on PoojaGo. Share it with your devotees: ' . $pageUrl) }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-success"><i class="bi bi-whatsapp me-1"></i>Send to priest</a>
                </div>
            @else
                <p class="small text-muted">Hidden for now: the page opens only while the priest is active and approved.</p>
            @endif

            <form action="{{ route('admin.verifications.pujaris.page.update', $pujari) }}" method="POST">
                @csrf
                @method('PUT')
                <label for="pageHandle" class="form-label small fw-semibold">Change the address</label>
                <div class="input-group has-validation">
                    <span class="input-group-text">/</span>
                    <input type="text" id="pageHandle" name="handle" value="{{ old('handle', $pageHandle) }}" maxlength="60" required
                           autocapitalize="none" autocomplete="off" spellcheck="false" aria-describedby="pageHandleHelp"
                           class="form-control @error('handle') is-invalid @enderror">
                    <button type="submit" class="btn btn-outline-primary">Save</button>
                    @error('handle')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div id="pageHandleHelp" class="form-text">English letters and numbers, no spaces. Links already shared keep working.</div>
            </form>
        @endif
    </div>
</div>

@push('scripts')
<script>
    document.querySelectorAll('[data-copy-page]').forEach(function (button) {
        button.addEventListener('click', function () {
            var label = button.querySelector('span');
            var done = function (text) {
                label.textContent = text;
                setTimeout(function () { label.textContent = 'Copy link'; }, 2000);
            };
            if (!navigator.clipboard) { done('Select the link above to copy'); return; }
            navigator.clipboard.writeText(button.dataset.copyPage).then(function () { done('Copied'); }, function () { done('Could not copy'); });
        });
    });
</script>
@endpush
