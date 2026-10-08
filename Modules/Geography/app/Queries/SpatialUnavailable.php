<?php

declare(strict_types=1);

namespace Modules\Geography\Queries;

use RuntimeException;

/**
 * Spatial search was asked for on a connection that cannot do it.
 *
 * Distinct from "nothing was found". A caller must be able to tell the two
 * apart: "no stations within 5 km" is an answer a passenger can act on,
 * "spatial search is not installed" is an operational fault they should never
 * be shown as an empty result.
 */
class SpatialUnavailable extends RuntimeException
{
}
