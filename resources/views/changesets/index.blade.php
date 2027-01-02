<x-layout title="Change sets">
    <h1>Change sets</h1>
    <nav class="actions" aria-label="Filter">
        <a href="{{ route('changesets.index') }}" @if (! $waiting) aria-current="page" @endif>All</a>
        <a href="{{ route('changesets.index', ['waiting' => 1]) }}" @if ($waiting) aria-current="page" @endif>Waiting for review ({{ $waitingCount }})</a>
    </nav>
    @if ($changesets->isEmpty())
        <p>{{ $waiting ? 'Nothing is waiting for review.' : 'Nothing has been proposed yet.' }}</p>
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
                            <td><span class="status {{ $changeset->currentStatus()->value }}">{{ $changeset->currentStatus()->value }}</span></td>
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
