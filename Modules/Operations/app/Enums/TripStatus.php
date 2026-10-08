<?php

declare(strict_types=1);

namespace Modules\Operations\Enums;

enum TripStatus: string
{
    case Scheduled = 'scheduled';
    case Boarding = 'boarding';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case Delayed = 'delayed';

    private const TRANSITIONS = [
        'scheduled' => ['boarding', 'cancelled', 'delayed'],
        'boarding' => ['in_progress', 'cancelled'],
        'in_progress' => ['completed', 'cancelled'],
        'delayed' => ['boarding', 'cancelled', 'scheduled'],
        'completed' => [],
        'cancelled' => [],
    ];

    public function canTransitionTo(self $target): bool
    {
        return in_array($target->value, self::TRANSITIONS[$this->value], true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Scheduled => __('Scheduled'),
            self::Boarding => __('Boarding'),
            self::InProgress => __('In Progress'),
            self::Completed => __('Completed'),
            self::Cancelled => __('Cancelled'),
            self::Delayed => __('Delayed'),
        };
    }
}
