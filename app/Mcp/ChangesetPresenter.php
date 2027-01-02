<?php

namespace App\Mcp;

use App\Models\Changeset;
use App\Models\ChangesetEvent;
use App\Models\ChangesetItem;

class ChangesetPresenter
{
    /** @return array<string, mixed> */
    public static function toArray(Changeset $changeset): array
    {
        return [
            'id' => $changeset->id,
            'status' => $changeset->currentStatus()->value,
            'reason' => $changeset->reason,
            'review_url' => route('changesets.show', $changeset),
            'expires_at' => $changeset->expires_at->toIso8601String(),
            'changes' => $changeset->items->map(fn (ChangesetItem $item) => [
                'type' => $item->record_type,
                'key' => $item->record_key,
                'before' => $item->before,
                'after' => $item->after,
            ])->all(),
            'history' => $changeset->events->map(fn (ChangesetEvent $event) => [
                'event' => $event->event,
                'at' => $event->created_at->toIso8601String(),
                'note' => $event->note,
            ])->all(),
        ];
    }
}
