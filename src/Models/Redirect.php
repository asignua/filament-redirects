<?php

declare(strict_types=1);

namespace Asignua\FilamentRedirects\Models;

use Asignua\FilamentRedirects\Enums\RedirectCode;
use Asignua\FilamentRedirects\Relations\ModelKeyBelongsTo;
use Asignua\FilamentRedirects\Relations\ModelKeyMorphTo;
use Asignua\FilamentRedirects\Support\Keys;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * One redirect rule for one language. `old_path` / `to_path` are in the canon of
 * {@see \Asignua\FilamentRedirects\Support\RedirectPath}.
 *
 * No mass assignment: all writes go through
 * {@see \Asignua\FilamentRedirects\Repositories\RedirectRepository}, which normalises the
 * paths and guards loops. A field that is not assigned there is silently not saved.
 *
 * @property int          $id
 * @property string       $old_path
 * @property string       $to_path
 * @property string       $language
 * @property RedirectCode $code
 * @property int          $hits
 * @property Carbon|null  $last_hit_at
 * @property bool         $active
 * @property string|null  $entity_type
 * @property int|string|null $entity_id an int for integer keys, a UUID / ULID string as is
 * @property Carbon|null  $created_at
 * @property Carbon|null  $updated_at
 * @property Model|null   $entity
 */
class Redirect extends Model
{
    /** @var list<string> */
    protected $guarded = ['*'];

    public function getTable(): string
    {
        return (string) config('filament-redirects.tables.redirects', 'redirects');
    }

    /**
     * The record the redirect leads to (optional, set by `Redirects::entityUsing()`).
     *
     * @return MorphTo<Model, $this>
     */
    public function entity(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * `entity_id` reads back model-unaware ("42" → 42); the relation binds it in the key type of the record's model
     * (PostgreSQL does not compare a varchar key with an integer).
     *
     * @template TRelatedModel of Model
     * @template TDeclaringModel of Model
     *
     * @param Builder<TRelatedModel> $query
     * @param TDeclaringModel        $parent
     * @param string                 $foreignKey
     * @param string                 $ownerKey
     * @param string                 $type
     * @param string                 $relation
     *
     * @return ModelKeyMorphTo<TRelatedModel, TDeclaringModel>
     */
    protected function newMorphTo(Builder $query, Model $parent, $foreignKey, $ownerKey, $type, $relation)
    {
        return new ModelKeyMorphTo($query, $parent, $foreignKey, $ownerKey, $type, $relation);
    }

    /**
     * whereHasMorph('entity', …) builds a belongsTo() on `entity_id` per type: a string column against the record's
     * integer / uuid key, compared as text on PostgreSQL.
     *
     * @template TRelatedModel of Model
     * @template TDeclaringModel of Model
     *
     * @param Builder<TRelatedModel> $query
     * @param TDeclaringModel        $child
     * @param string                 $foreignKey
     * @param string                 $ownerKey
     * @param string                 $relation
     *
     * @return ModelKeyBelongsTo<TRelatedModel, TDeclaringModel>
     */
    protected function newBelongsTo(Builder $query, Model $child, $foreignKey, $ownerKey, $relation)
    {
        return (new ModelKeyBelongsTo($query, $child, $foreignKey, $ownerKey, $relation))->compareAsText($foreignKey === 'entity_id');
    }

    /**
     * The key of the record it leads to: an int for integer keys, a UUID / ULID string as is. Written as a string,
     * which fits the string column of 1.2 and the integer column of older installs alike.
     *
     * @return Attribute<int|string|null, int|string|null>
     */
    protected function entityId(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value): int|string|null => Keys::normalize($value),
            set: fn (int|string|null $value): ?string => Keys::column($value),
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'code' => RedirectCode::class,
            'hits' => 'integer',
            'last_hit_at' => 'datetime',
            'active' => 'boolean',
        ];
    }
}
