<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $record_type
 * @property string $record_key
 * @property array<string, scalar|null> $before
 * @property array<string, scalar|null> $after
 */
#[Fillable(['record_type', 'record_key', 'before', 'after'])]
class ChangesetItem extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['before' => 'array', 'after' => 'array'];
    }
}
