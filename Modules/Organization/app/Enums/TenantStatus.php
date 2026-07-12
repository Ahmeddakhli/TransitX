<?php

declare(strict_types=1);

namespace Modules\Organization\Enums;

enum TenantStatus: string
{
    case Active = 'active';
    case Suspended = 'suspended';
    case Trial = 'trial';

    public function isOperational(): bool
    {
        return $this !== self::Suspended;
    }
}
