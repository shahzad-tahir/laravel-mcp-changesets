@use(App\Changesets\ChangesetStatus)

<x-layout title="Change set">
    <p><span class="status {{ $status->value }}">{{ $status->value }}</span></p>
    <h1>{{ $changeset->reason }}</h1>
    <p class="muted">
        Proposed with {{ $changeset->proposer->name }}’s token, {{ $changeset->created_at->diffForHumans() }}.
        @if ($status === ChangesetStatus::Pending)
            Expires {{ $changeset->expires_at->diffForHumans() }}.
        @elseif ($status === ChangesetStatus::Expired)
            Nobody approved it in time. It has to be proposed again.
        @endif
    </p>

    @if ($moved)
        <div class="error">
            <p>The data has moved since this was proposed. Approving will write nothing and mark the change set stale.</p>
            <ul>
                @foreach ($moved as $difference)
                    <li>{{ $difference }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="scroll">
        <table>
            <thead><tr><th>Record</th><th>Field</th><th>Before</th><th>After</th></tr></thead>
            <tbody>
                @foreach ($changeset->items as $item)
                    @foreach ($item->after as $field => $after)
                        <tr>
                            <td>{{ $item->record_type }} <strong>{{ $item->record_key }}</strong></td>
                            <td><code>{{ $field }}</code></td>
                            <td><del>{{ json_encode($item->before[$field], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</del></td>
                            <td><ins>{{ json_encode($after, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</ins></td>
                        </tr>
                    @endforeach
                @endforeach
            </tbody>
        </table>
    </div>

    @if ($canReview && $status === ChangesetStatus::Pending)
        <div class="actions">
            <form method="post" action="{{ route('changesets.approve', $changeset) }}">
                @csrf
                <button>Approve and apply</button>
            </form>
            <form method="post" action="{{ route('changesets.reject', $changeset) }}">
                @csrf
                <input name="note" maxlength="500" aria-label="Reason for rejecting" placeholder="Reason (optional)">
                <button class="quiet">Reject</button>
            </form>
        </div>
    @elseif ($canReview && $status === ChangesetStatus::Applied)
        <form method="post" action="{{ route('changesets.revert', $changeset) }}" class="actions">
            @csrf
            <button class="quiet">Revert to the old values</button>
        </form>
    @elseif ($status === ChangesetStatus::Pending)
        <p class="muted">Another person has to review this one.</p>
    @endif

    <h2>History</h2>
    <ul>
        @foreach ($changeset->events as $event)
            <li>
                <strong>{{ $event->event }}</strong> by {{ $event->user->name }},
                <time datetime="{{ $event->created_at->toIso8601String() }}">{{ $event->created_at->format('j M Y, H:i T') }}</time>
                @if ($event->note)<br><span class="muted">{{ $event->note }}</span>@endif
            </li>
        @endforeach
    </ul>
</x-layout>
