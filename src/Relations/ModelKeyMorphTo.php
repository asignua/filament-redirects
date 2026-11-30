<?php

declare(strict_types=1);

namespace Asignua\FilamentRedirects\Relations;

use Asignua\FilamentRedirects\Support\Keys;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * `entity()` of a redirect. The stored key reads back model-unaware ("42" → 42), so before it reaches the host
 * table it is turned into the host model's key type: "42" of a string-keyed model stays "42" (PostgreSQL does not
 * compare a varchar key with an integer), and a key that cannot be one of the model's finds nothing.
 *
 * @template TRelatedModel of Model
 * @template TDeclaringModel of Model
 *
 * @extends MorphTo<TRelatedModel, TDeclaringModel>
 */
class ModelKeyMorphTo extends MorphTo
{
    protected function getForeignKeyFrom(Model $model)
    {
        $key = parent::getForeignKeyFrom($model);

        return $key === null ? null : Keys::forModel($this->related, $key);
    }
}
