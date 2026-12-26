<?php

namespace App\Changesets;

use App\Models\Changeset;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class WithdrawChangeset
{
    /**
     * Take back a pending change set, so that nobody approves a proposal its author gave up on.
     *
     * The row is locked as in ReviewChangeset, so a withdrawal and an approval
     * at the same moment are served one after the other.
     *
     * @throws ChangesetRefused when it is not the proposer's, or was already dealt with
     */
    public function __invoke(User $proposer, string $id, ?string $note = null): Changeset
    {
        return DB::transaction(function () use ($proposer, $id, $note) {
            $changeset = Changeset::query()->where('proposed_by', $proposer->id)->whereKey($id)->lockForUpdate()->first()
                ?? throw new ChangesetRefused('You have not proposed a change set with this id.');

            if ($changeset->status !== ChangesetStatus::Pending) {
                throw new ChangesetRefused("This change set is already {$changeset->status->value}.");
            }

            $changeset->update(['status' => ChangesetStatus::Withdrawn]);
            $changeset->record($proposer, ChangesetStatus::Withdrawn->value, $note);

            return $changeset;
        });
    }
}
