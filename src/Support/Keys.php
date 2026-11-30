<?php

declare(strict_types=1);

namespace Asignua\FilamentRedirects\Support;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Keys of host records (the entity a redirect leads to) are integers, UUIDs, ULIDs or any short string. A database can
 * hand an integer key back as "42", and PHP turns the array key "42" into 42, so keys are compared as strings, and a
 * string becomes an int only when it is the canonical form of one ("42", not "042") — or, with forModel(), only when
 * the model has an integer key.
 */
final class Keys
{
    /**
     * Two keys name the same record.
     */
    public static function same(int|string|null $a, int|string|null $b): bool
    {
        return $a !== null && $b !== null && (string) $a === (string) $b;
    }

    /**
     * A key as read back from a column, without knowing the model: an int for the canonical form of a non-negative
     * integer within PHP_INT_MAX ("42", "0"), any other non-empty string ("000123", "-5", a UUID / ULID, a number too
     * big for an int) as is; null for a negative int and anything else. To look a record up, use the model-aware
     * forModel(): "42" of a string-keyed model must stay "42".
     */
    public static function normalize(mixed $id): int|string|null
    {
        if (is_int($id)) {
            return $id >= 0 ? $id : null;
        }

        if (!is_string($id)) {
            return null;
        }

        $id = trim($id);

        if ($id === '' || strlen($id) > 64) {
            return null;
        }

        return self::integer($id) ?? $id;
    }

    /**
     * A key that fits the model (a string is trimmed first): for an integer key an int (an int, or the canonical form
     * of a non-negative integer within PHP_INT_MAX), for a string key the key as a string (never cast, so "000123" and
     * "42" stay what they are, at most 64 characters) — and, for a HasUuids / HasUlids key, only a UUID / ULID, in
     * lower case (as PostgreSQL hands a uuid back and HasUlids writes one); null when it cannot be one.
     *
     * @param class-string<Model>|Model $model
     */
    public static function forModel(Model|string $model, mixed $id): int|string|null
    {
        $model = is_string($model) ? new $model : $model;

        if (is_string($id)) {
            $id = trim($id);
        }

        if (in_array($model->getKeyType(), ['int', 'integer'], true)) {
            $id = self::integer($id);

            return $id !== null && $id >= 0 ? $id : null;
        }

        if (is_int($id)) {
            $id = (string) $id;
        }

        if (!is_string($id) || $id === '' || strlen($id) > 64) {
            return null;
        }

        // A HasUuids / HasUlids key takes only a UUID / ULID: PostgreSQL refuses anything else for a native uuid column
        // (an error, not "no record").
        if (in_array($model->getKeyName(), $model->uniqueIds(), true)) {
            $traits = class_uses_recursive($model);

            if (isset($traits[HasUuids::class])) {
                return Str::isUuid($id) ? strtolower($id) : null;
            }

            if (isset($traits[HasUlids::class])) {
                return Str::isUlid($id) ? strtolower($id) : null;
            }
        }

        return $id;
    }

    /**
     * The key as it is written to a key column: a string, which fits an integer, a UUID / ULID and a string column
     * alike (PostgreSQL refuses to compare a varchar column with an integer).
     */
    public static function column(int|string|null $id): ?string
    {
        return $id === null ? null : (string) $id;
    }

    /**
     * An int, or the canonical form of a non-negative integer that fits one; null otherwise.
     */
    private static function integer(mixed $id): ?int
    {
        if (is_int($id)) {
            return $id;
        }

        if (!is_string($id) || preg_match('/^(0|[1-9]\d*)$/', $id) !== 1) {
            return null;
        }

        $int = filter_var($id, FILTER_VALIDATE_INT);

        return $int === false ? null : $int;
    }
}
