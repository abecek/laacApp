<div>
    @if ($errors->any())
        <ul role="alert" class="space-y-2 rounded border border-red-700 bg-red-950/40 p-4 text-sm text-red-200">
            @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    @endif
    @if ($statusMessage ?? null)
        <p role="status" x-data x-init="$el.scrollIntoView({ behavior: 'smooth', block: 'nearest' })"
            class="mt-3 rounded border border-emerald-700 bg-emerald-950/30 p-4 text-emerald-200">
            {{ $statusMessage }}
        </p>
    @endif
</div>
