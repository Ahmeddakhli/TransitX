<?php

declare(strict_types=1);

namespace Modules\Organization\Enums;

use Filament\Support\Contracts\HasLabel;

enum TenantStatus: string implements HasLabel
{
    case Active = 'active';
    case Suspended = 'suspended';
    case Trial = 'trial';

    /** Shown in the platform panel's selects and badges. */
    public function getLabel(): string
    {
        return match ($this) {
            self::Active => __('Active'),
            self::Suspended => __('Suspended'),
            self::Trial => __('Trial'),
        };
    }

    public function isOperational(): bool
    {
        return $this !== self::Suspended;
    }
}
