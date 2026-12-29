{{-- Outside the pooja form: a form cannot hold another form --}}
<div class="modal fade" id="rejectPooja" tabindex="-1" aria-labelledby="rejectPoojaLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form action="{{ route('admin.poojas.reject', $pooja) }}" method="POST" class="modal-content">
            @csrf @method('PATCH')
            <div class="modal-header"><h2 class="modal-title h5" id="rejectPoojaLabel">Reject {{ $pooja->name }}?</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                <p>The pooja and the packages for it stay hidden. You can still approve it later.</p>
                <label for="reviewNote" class="form-label">Reason for the priest (optional)</label>
                <textarea id="reviewNote" name="review_note" rows="3" maxlength="500" class="form-control">{{ $pooja->review_note }}</textarea>
                <div class="form-text">The priest sees this when they open their private update link.</div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-danger">Reject</button></div>
        </form>
    </div>
</div>
<div class="modal fade" id="useExistingPooja" tabindex="-1" aria-labelledby="useExistingPoojaLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form action="{{ route('admin.poojas.use-existing', $pooja) }}" method="POST" class="modal-content">
            @csrf @method('PATCH')
            <div class="modal-header"><h2 class="modal-title h5" id="useExistingPoojaLabel">Use a pooja from the list</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                <p>The priest wrote "{{ $pooja->name }}". Choose the same pooja from the list. The priest's packages move to it unchanged and go live.</p>
                <label for="existingPooja" class="form-label">Pooja in the list</label>
                <select id="existingPooja" name="existing_id" class="form-select" required>
                    <option value="">Choose a pooja</option>
                    @foreach ($listed as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                </select>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Use this pooja</button></div>
        </form>
    </div>
</div>
