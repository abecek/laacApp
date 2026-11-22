<div class="overflow-x-auto">
    @if ($events === [])
        <p>No ownership events are available for this house.</p>
    @else
        <table class="w-full text-left text-sm">
            <thead><tr><th>Revision</th><th>Previous GUID</th><th>Current GUID</th><th>Change</th><th>Recorded (UTC)</th></tr></thead>
            <tbody>
                @foreach ($events as $event)
                    <tr class="border-t border-gray-500/30">
                        <td class="py-2">{{ $event['revision'] }}</td>
                        <td>{{ $event['previous'] ?? '—' }}</td>
                        <td>{{ $event['owner'] ?? '—' }}</td>
                        <td>{{ $event['representative'] ? 'Guild representative' : 'Ownership' }}</td>
                        <td>{{ gmdate('Y-m-d H:i', $event['at']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>
