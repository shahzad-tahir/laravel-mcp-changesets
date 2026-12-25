<?php

namespace App\Models;

use App\Changesets\ChangesetStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property int $proposed_by
 * @property ChangesetStatus $status
 * @property string $reason
 * @property CarbonImmutable $expires_at
 * @property-read User $proposer
 * @property-read Collection<int, ChangesetItem> $items
 * @property-read Collection<int, ChangesetEvent> $events
 */
#[Fillable(['proposed_by', 'status', 'reason', 'expires_at'])]
class Changeset extends Model
{
    use HasUlids;

    /** @return BelongsTo<User, $this> */
    public function proposer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proposed_by');
    }

    /** @return HasMany<ChangesetItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(ChangesetItem::class)->orderBy('record_type')->orderBy('record_key');
    }

    /** @return HasMany<ChangesetEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(ChangesetEvent::class)->orderBy('id');
    }

    public function record(User $actor, string $event, ?string $note = null): void
    {
        $this->events()->create(['user_id' => $actor->id, 'event' => $event, 'note' => $note]);
    }

    protected function casts(): array
    {
        return [
            'status' => ChangesetStatus::class,
            'expires_at' => 'immutable_datetime',
        ];
    }
}
