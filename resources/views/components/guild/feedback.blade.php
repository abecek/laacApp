<div>
    @if ($errors->any())
        <ul role="alert" class="laac-feedback laac-state-danger space-y-2 text-sm">
            @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    @endif
    @if ($statusMessage ?? null)
        <p role="status" x-data x-init="$el.scrollIntoView({ behavior: 'smooth', block: 'nearest' })"
            class="laac-feedback laac-state-success mt-3">
            {{ $statusMessage }}
        </p>
    @endif
</div>
