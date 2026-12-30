<?php

namespace App\Changesets;

use Brick\Math\BigDecimal;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;
use ValueError;

/**
 * Reads config/changesets.php: which records and fields may be proposed, and within what limits.
 *
 * @phpstan-type FieldRule array{rules: list<string>, max_change_percent?: int}
 * @phpstan-type RecordRule array{model: class-string<Model>, key: string, fields: array<string, FieldRule>}
 */
class RecordPolicy
{
    /** @return array<string, RecordRule> */
    public function records(): array
    {
        return config('changesets.records');
    }

    public function find(string $type, string $key, bool $lock = false): ?Model
    {
        $rule = $this->rule($type);

        return $rule['model']::query()
            ->where($rule['key'], $key)
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->first();
    }

    /**
     * Check proposed values against the allowlist, the rules and the numeric limits.
     *
     * @param  array<array-key, mixed>  $fields
     * @return array<string, scalar|null> the values as the model will store them
     */
    public function check(string $type, Model $record, array $fields): array
    {
        $allowed = $this->rule($type)['fields'];

        if ($unknown = array_diff(array_keys($fields), array_keys($allowed))) {
            throw new ChangesetRefused(sprintf(
                'Not editable on %s: %s. Editable fields: %s.',
                $type, implode(', ', $unknown), implode(', ', array_keys($allowed)),
            ));
        }

        $validator = Validator::make($fields, array_map(
            fn (array $field) => $field['rules'],
            array_intersect_key($allowed, $fields),
        ));

        if ($validator->fails()) {
            throw new ChangesetRefused(implode(' ', $validator->errors()->all()));
        }

        $values = [];

        foreach ($fields as $field => $value) {
            try {
                $values[$field] = FieldValues::read(FieldValues::fill(clone $record, [$field => $value]), $field);
            } catch (InvalidFormatException|ValueError) {
                // Not a date, or not a case of the enum, and the rules did not say so.
                throw new ChangesetRefused("{$field} does not accept this value.");
            }
        }

        foreach ($values as $field => $value) {
            $this->checkLimit($field, FieldValues::read($record, $field), $value, $allowed[$field]['max_change_percent'] ?? null);
        }

        return $values;
    }

    /**
     * @param  array<array-key, string>  $fields
     * @return array<string, scalar|null>
     */
    public function values(Model $record, array $fields): array
    {
        $values = [];

        foreach ($fields as $field) {
            $values[$field] = FieldValues::read($record, $field);
        }

        return $values;
    }

    private function checkLimit(string $field, mixed $before, mixed $after, ?int $percent): void
    {
        if ($percent === null || $before === $after) {
            return;
        }

        // Exact, because floats would refuse a move from 1.10 to 1.32 as more than 20%.
        $from = BigDecimal::of((string) ($before ?? 0));
        $move = BigDecimal::of((string) ($after ?? 0))->minus($from)->abs();

        if ($move->multipliedBy(100)->isGreaterThan($from->abs()->multipliedBy($percent))) {
            throw new ChangesetRefused(
                "{$field} may move at most {$percent}% in one change set (from {$before} to {$after} requested).",
            );
        }
    }

    /** @return RecordRule */
    private function rule(string $type): array
    {
        return $this->records()[$type] ?? throw new ChangesetRefused(sprintf(
            'Unknown record type "%s". Use one of: %s.', $type, implode(', ', array_keys($this->records())),
        ));
    }
}
