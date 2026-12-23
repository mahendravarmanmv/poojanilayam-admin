@if ($list->isNotEmpty())
    <div class="d-flex flex-wrap gap-2 mt-2">
        @foreach ($list as $file)
            @if ($files[$file->id] ?? false)
                <a href="{{ route('admin.support.attachment', $file) }}" class="btn btn-sm btn-light border text-truncate mw-100"><i class="bi bi-paperclip"></i> {{ $file->file_name }}</a>
            @else
                <span class="small text-body-secondary"><i class="bi bi-paperclip"></i> {{ $file->file_name }} (file not found on the server)</span>
            @endif
        @endforeach
    </div>
@endif
