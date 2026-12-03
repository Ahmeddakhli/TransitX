<?php

declare(strict_types=1);

namespace Modules\Booking\Enums;

enum BoardingIntent: string
{
    case Board = 'board';
    case Alight = 'alight';
}
