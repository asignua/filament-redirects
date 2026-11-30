<?php

declare(strict_types=1);

namespace Workbench\App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A demo destination keyed by a UUID.
 *
 * @property string $id
 * @property string $slug
 */
class Page extends Model
{
    use HasUuids;

    protected $guarded = [];
}
