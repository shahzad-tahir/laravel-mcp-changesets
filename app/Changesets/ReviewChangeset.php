<?php

namespace App\Changesets;

use App\Models\Changeset;
use App\Models\ChangesetItem;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * The human side. No MCP tool calls this class.
 *
 * Every method locks the change set first, so two reviewers acting at once are
 * served one after the other and the second one sees the new status.
 */
class ReviewChangeset
{
    public function __construct(private RecordPolicy $policy) {}

    /**
     * Apply the change set if every record still looks the way the reviewer saw it.
     * One moved record marks the whole set stale, and nothing is written.
     */
    public function approve(string $id, User $reviewer): Changeset
    {
        return DB::transaction(function () use ($id, $reviewer) {
            $changeset = $this->lock($id, $reviewer, ChangesetStatus::Pending);

            if ($changeset->expires_at->isPast()) {
                return $this->close($changeset, ChangesetStatus::Expired, $reviewer);
            }

            try {
                $records = $this->lockUnchanged($changeset, 'before');

                foreach ($changeset->items as $i => $item) {
                    $this->policy->check($item->record_type, $records[$i], $item->after);
                }
            } catch (ChangesetRefused $refusal) {
                return $this->close($changeset, ChangesetStatus::Stale, $reviewer, $refusal->getMessage());
            }

            $this->write($changeset, $records, 'after');

            return $this->close($changeset, ChangesetStatus::Applied, $reviewer);
        });
    }

    public function reject(string $id, User $reviewer, ?string $note = null): Changeset
    {
        return DB::transaction(fn () => $this->close(
            $this->lock($id, $reviewer, ChangesetStatus::Pending),
            ChangesetStatus::Rejected,
            $reviewer,
            $note,
        ));
    }

    /**
     * Put the old values back, unless somebody edited those fields since.
     *
     * @throws ChangesetRefused when a later edit would be overwritten
     */
    public function revert(string $id, User $reviewer): Changeset
    {
        return DB::transaction(function () use ($id, $reviewer) {
            $changeset = $this->lock($id, $reviewer, ChangesetStatus::Applied);

            $this->write($changeset, $this->lockUnchanged($changeset, 'after'), 'before');

            return $this->close($changeset, ChangesetStatus::Reverted, $reviewer);
        });
    }

    /**
     * What has moved since the proposal, for the review page. Takes no locks, so
     * approve() still compares everything again before it writes.
     *
     * @return list<string>
     */
    public function moved(Changeset $changeset): array
    {
        $moved = [];

        foreach ($changeset->items as $item) {
            try {
                array_push($moved, ...$this->differences($item, $this->find($item), 'before'));
            } catch (ChangesetRefused $refusal) {
                $moved[] = $refusal->getMessage();
            }
        }

        return $moved;
    }

    /** @throws AuthorizationException */
    private function lock(string $id, User $reviewer, ChangesetStatus $expected): Changeset
    {
        $changeset = Changeset::query()->lockForUpdate()->findOrFail($id);

        Gate::forUser($reviewer)->authorize('review', $changeset);

        if ($changeset->status !== $expected) {
            throw new ChangesetRefused("This change set is already {$changeset->status->value}.");
        }

        return $changeset;
    }

    /**
     * Lock the target records and compare them with one side of the diff.
     *
     * Items come sorted by type and key, so overlapping change sets take
     * their locks in the same order and cannot deadlock each other.
     *
     * @param  'before'|'after'  $side
     * @return array<int, Model>
     */
    private function lockUnchanged(Changeset $changeset, string $side): array
    {
        $records = [];

        foreach ($changeset->items as $item) {
            $records[] = $record = $this->find($item, lock: true);

            if ($differences = $this->differences($item, $record, $side)) {
                throw new ChangesetRefused($differences[0]);
            }
        }

        return $records;
    }

    private function find(ChangesetItem $item, bool $lock = false): Model
    {
        return $this->policy->find($item->record_type, $item->record_key, $lock)
            ?? throw new ChangesetRefused("{$this->label($item)} no longer exists.");
    }

    /**
     * @param  'before'|'after'  $side
     * @return list<string>
     */
    private function differences(ChangesetItem $item, Model $record, string $side): array
    {
        $differences = [];

        foreach ($item->{$side} as $field => $expected) {
            $current = FieldValues::read($record, $field);

            if ($current !== $expected) {
                $differences[] = sprintf(
                    '%s: %s is now %s, not %s.',
                    $this->label($item), $field, json_encode($current), json_encode($expected),
                );
            }
        }

        return $differences;
    }

    /**
     * @param  array<int, Model>  $records
     * @param  'before'|'after'  $side
     */
    private function write(Changeset $changeset, array $records, string $side): void
    {
        foreach ($changeset->items as $i => $item) {
            // Fields were checked against the allowlist when the change set was stored.
            FieldValues::fill($records[$i], $item->{$side})->save();
        }
    }

    private function close(Changeset $changeset, ChangesetStatus $status, User $reviewer, ?string $note = null): Changeset
    {
        $changeset->update(['status' => $status]);
        $changeset->record($reviewer, $status->value, $note);

        return $changeset;
    }

    private function label(ChangesetItem $item): string
    {
        return "{$item->record_type} {$item->record_key}";
    }
}
