<?php

declare(strict_types=1);

namespace App\Support\Maps;

use RuntimeException;

/**
 * Every configured provider failed, or the only one failed and no fallback is
 * permitted.
 *
 * This is the controlled failure state. A caller catching it should tell the
 * user the map service is unavailable — never substitute a straight line for a
 * road route, and never present a stale result as a fresh one.
 */
class MapUnavailable extends RuntimeException
{
}
