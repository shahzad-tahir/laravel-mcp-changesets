<x-layout title="Change sets">
    <h1>Change sets</h1>
    @if ($changesets->isEmpty())
        <p>Nothing has been proposed yet.</p>
    @else
        <div class="scroll">
            <table>
                <thead><tr><th>Reason</th><th>Records</th><th>Proposed for</th><th>Status</th></tr></thead>
                <tbody>
                    @foreach ($changesets as $changeset)
                        <tr>
                            <td><a href="{{ route('changesets.show', $changeset) }}">{{ $changeset->reason }}</a></td>
                            <td>{{ $changeset->items_count }}</td>
                            <td>{{ $changeset->proposer->name }}</td>
                            <td><span class="status {{ $changeset->status->value }}">{{ $changeset->status->value }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <nav class="actions" aria-label="Pages">
            @if ($changesets->previousPageUrl())<a href="{{ $changesets->previousPageUrl() }}" rel="prev">Newer</a>@endif
            @if ($changesets->nextPageUrl())<a href="{{ $changesets->nextPageUrl() }}" rel="next">Older</a>@endif
        </nav>
    @endif
</x-layout>
