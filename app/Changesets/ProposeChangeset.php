<?php

namespace App\Changesets;

use App\Models\Changeset;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ProposeChangeset
{
    public function __construct(private RecordPolicy $policy) {}

    /**
     * Store a change set for review. Catalog records are read here, never written.
     *
     * @param  list<array{type: string, key: string, fields: array<string, mixed>}>  $changes
     */
    public function __invoke(User $proposer, string $reason, array $changes, ?string $via = null): Changeset
    {
        $max = config('changesets.max_items');

        if ($changes === [] || count($changes) > $max) {
            throw new ChangesetRefused("A change set holds between 1 and {$max} records.");
        }

        $items = [];

        foreach ($changes as $change) {
            $label = "{$change['type']} {$change['key']}";

            if (isset($items[$label])) {
                throw new ChangesetRefused("{$label} appears twice. Put all of its fields in one entry.");
            }

            $items[$label] = $this->item($label, $change);
        }

        return DB::transaction(function () use ($proposer, $reason, $items, $via) {
            $changeset = Changeset::create([
                'proposed_by' => $proposer->id,
                'status' => ChangesetStatus::Pending,
                'reason' => $reason,
                'expires_at' => now()->addMinutes(config('changesets.expires_after_minutes')),
            ]);

            $changeset->items()->createMany(array_values($items));
            $changeset->record($proposer, 'proposed', $via === null ? null : "Token: {$via}");

            return $changeset;
        });
    }

    /**
     * @param  array{type: string, key: string, fields: array<string, mixed>}  $change
     * @return array{record_type: string, record_key: string, before: array<string, scalar|null>, after: array<string, scalar|null>}
     */
    private function item(string $label, array $change): array
    {
        $record = $this->policy->find($change['type'], $change['key'])
            ?? throw new ChangesetRefused("{$label} does not exist.");

        try {
            $after = $this->policy->check($change['type'], $record, $change['fields']);
        } catch (ChangesetRefused $refusal) {
            throw new ChangesetRefused("{$label}: {$refusal->getMessage()}", previous: $refusal);
        }

        $before = $this->policy->values($record, array_keys($after));
        $after = array_filter($after, fn ($value, $field) => $value !== $before[$field], ARRAY_FILTER_USE_BOTH);

        if ($after === []) {
            throw new ChangesetRefused("{$label} already has these values.");
        }

        return [
            'record_type' => $change['type'],
            'record_key' => $change['key'],
            'before' => array_intersect_key($before, $after),
            'after' => $after,
        ];
    }
}
