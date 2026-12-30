<?php

namespace App\Changesets;

use BackedEnum;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use LogicException;

/**
 * Moves values between a model and a change set.
 *
 * A change set is stored as JSON and compared later, so every value needs one
 * form that survives the trip: the same moment or amount always reads the same.
 */
class FieldValues
{
    public static function read(Model $record, string $field): string|int|float|bool|null
    {
        $value = $record->getAttribute($field);

        return match (true) {
            $value === null, is_scalar($value) && ! is_float($value) => $value,
            // JSON turns 12.0 into 12, which would look like a change.
            is_float($value) => $value === (float) (int) $value ? (int) $value : $value,
            $value instanceof BackedEnum => $value->value,
            $value instanceof DateTimeInterface => $value->format(self::isDate($record, $field) ? 'Y-m-d' : DATE_ATOM),
            default => throw new LogicException(sprintf(
                '%s::$%s cannot be part of a change set, because its cast returns %s.',
                $record::class, $field, get_debug_type($value),
            )),
        };
    }

    /**
     * Set values on a model without saving it.
     *
     * @param  array<array-key, mixed>  $values
     */
    public static function fill(Model $record, array $values): Model
    {
        foreach ($values as $field => $value) {
            // Eloquent stores the clock time of a date string and drops its offset,
            // so 10:00+05:00 would become 10:00 in the app's own time zone.
            if (is_string($value) && self::isDateTime($record, (string) $field)) {
                $values[$field] = Carbon::parse($value)->setTimezone(config('app.timezone'));
            }
        }

        return $record->forceFill($values);
    }

    private static function isDate(Model $record, string $field): bool
    {
        return in_array(self::cast($record, $field), ['date', 'immutable_date'], true);
    }

    private static function isDateTime(Model $record, string $field): bool
    {
        return in_array(self::cast($record, $field), ['datetime', 'immutable_datetime'], true)
            || in_array($field, $record->getDates(), true);
    }

    private static function cast(Model $record, string $field): string
    {
        return Str::before($record->getCasts()[$field] ?? '', ':');
    }
}
