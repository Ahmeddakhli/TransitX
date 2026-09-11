<?php

declare(strict_types=1);

namespace Modules\Finance\Filament\Resources\CouponResource\Pages;

use Filament\Resources\Pages\CreateRecord;
use Modules\Finance\Filament\Resources\CouponResource;

class CreateCoupon extends CreateRecord
{
    protected static string $resource = CouponResource::class;
}
