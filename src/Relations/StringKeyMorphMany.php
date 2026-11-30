<?php

declare(strict_types=1);

namespace Asignua\FilamentRedirects\Relations;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * A host model's relation to its redirects (`morphMany(Redirect::class, 'entity')`, see the README). Since 1.2
 * `entity_id` is a string (integer, UUID and ULID keys fit), so the host key is bound as a string: Laravel binds an
 * integer key as an int (lazy loading) and inlines it with `whereIntegerInRaw()` (eager loading), which PostgreSQL
 * refuses against a varchar column (`operator does not exist: character varying = integer`). A string binding also
 * works on an install whose `entity_id` is still an integer.
 *
 * @template TRelatedModel of Model
 * @template TDeclaringModel of Model
 *
 * @extends MorphMany<TRelatedModel, TDeclaringModel>
 */
class StringKeyMorphMany extends MorphMany
{
    public function getParentKey()
    {
        $key = parent::getParentKey();

        return is_int($key) ? (string) $key : $key;
    }

    /**
     * @param array<int, TDeclaringModel> $models
     * @param string|null                 $key
     *
     * @return array<int, mixed>
     */
    protected function getKeys(array $models, $key = null)
    {
        return array_map(static fn (mixed $value): mixed => is_int($value) ? (string) $value : $value, parent::getKeys($models, $key));
    }

    /**
     * @param string $key
     */
    protected function whereInMethod(Model $model, $key)
    {
        return 'whereIn';
    }

    /**
     * `has()` / `whereHas()` / `withCount()` compare the two key columns. PostgreSQL compares neither varchar with
     * bigint nor varchar with uuid, so both sides are compared as text there (it also covers an install whose column is
     * still an integer). Other databases convert on their own.
     *
     * @param Builder<TRelatedModel>   $query
     * @param Builder<TDeclaringModel> $parentQuery
     * @param mixed                    $columns
     *
     * @return Builder<TRelatedModel>
     */
    public function getRelationExistenceQuery(Builder $query, Builder $parentQuery, $columns = ['*'])
    {
        if ($query->getModel()->getConnection()->getDriverName() !== 'pgsql' || $query->getQuery()->from == $parentQuery->getQuery()->from) {
            return parent::getRelationExistenceQuery($query, $parentQuery, $columns);
        }

        $grammar = $query->getQuery()->getGrammar();
        $sql = 'cast('.$grammar->wrap($this->getQualifiedParentKeyName()).' as varchar) = cast('.$grammar->wrap($this->getExistenceCompareKey()).' as varchar)';

        return $query->select($columns)
            // Only quoted column names of the two models, no input.
            ->whereRaw($sql) // @phpstan-ignore argument.type
            ->where($query->qualifyColumn($this->getMorphType()), $this->morphClass);
    }
}
