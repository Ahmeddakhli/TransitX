<?php

declare(strict_types=1);

namespace App\Support\Maps;

use RuntimeException;

/**
 * A mapping capability was unavailable.
 *
 * Distinct from "the query returned nothing": an empty result is an answer,
 * this is the absence of one. Only this triggers fallback consideration.
 */
class MapProviderException extends RuntimeException
{
}
