<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Base for all domain models: UUID primary keys, no mass-assignment
 * of primary keys or tenant ownership outside explicit fillable lists.
 */
abstract class BaseModel extends Model
{
    use HasUuids;
}
