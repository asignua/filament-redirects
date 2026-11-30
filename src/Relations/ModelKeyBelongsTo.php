<?php

declare(strict_types=1);

namespace Asignua\FilamentRedirects\Relations;

use Asignua\FilamentRedirects\Support\Keys;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The relation `whereHasMorph('entity', …)` builds per type. The stored key reads back model-unaware ("42" → 42), so
 * before it reaches the record's table it is turned into the record model's key type, and `entity_id` (a string
 * column) is compared as text with the record's key on PostgreSQL.
 *
 * @template TRelatedModel of Model
 * @template TDeclaringModel of Model
 *
 * @extends BelongsTo<TRelatedModel, TDeclaringModel>
 */
class ModelKeyBelongsTo extends BelongsTo
{
    protected bool $compareAsText = false;

    /**
     * Compare the two key columns as text on PostgreSQL in `has()` / `whereHas()` / `withCount()`: for a string column
     * that holds keys of any type (an integer, a UUID) against the related model's own key column.
     *
     * @return $this
     */
    public function compareAsText(bool $state = true): static
    {
        $this->compareAsText = $state;

        return $this;
    }

    protected function getForeignKeyFrom(Model $model)
    {
        $key = parent::getForeignKeyFrom($model);

        return $key === null ? null : Keys::forModel($this->related, $key);
    }

    /**
     * PostgreSQL compares neither varchar with bigint nor varchar with uuid, so with {@see self::compareAsText()} both
     * sides are compared as text there (it also covers an install whose column is still an integer). Other databases
     * convert on their own.
     *
     * @param Builder<TRelatedModel>   $query
     * @param Builder<TDeclaringModel> $parentQuery
     * @param mixed                    $columns
     *
     * @return Builder<TRelatedModel>
     */
    public function getRelationExistenceQuery(Builder $query, Builder $parentQuery, $columns = ['*'])
    {
        if (!$this->compareAsText || $query->getModel()->getConnection()->getDriverName() !== 'pgsql' || $parentQuery->getQuery()->from == $query->getQuery()->from) {
            return parent::getRelationExistenceQuery($query, $parentQuery, $columns);
        }

        $grammar = $query->getQuery()->getGrammar();
        $sql = 'cast('.$grammar->wrap($this->getQualifiedForeignKeyName()).' as varchar) = cast('.$grammar->wrap($query->qualifyColumn($this->ownerKey)).' as varchar)';

        // Only quoted column names of the two models, no input.
        return $query->select($columns)->whereRaw($sql); // @phpstan-ignore argument.type
    }
}
