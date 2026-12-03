<?php

declare(strict_types=1);

namespace Modules\\Organization\\Enums;

use Filament\\Support\\Contracts\\HasLabel;

enum MarketplaceApprovalStatus: string implements HasLabel
{
    case Draft = 'draft';
    case PendingReview = 'pending_review';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Suspended = 'suspended';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => __('Draft'),
            self::PendingReview => __('Pending review'),
            self::Approved => __('Approved'),
            self::Rejected => __('Rejected'),
            self::Suspended => __('Suspended'),
        };
    }
}
