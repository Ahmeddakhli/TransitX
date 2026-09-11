<?php

declare(strict_types=1);

namespace Modules\Finance\Filament\Resources\CouponResource\Pages;

use Filament\Resources\Pages\EditRecord;
use Modules\Finance\Filament\Resources\CouponResource;

class EditCoupon extends EditRecord
{
    protected static string $resource = CouponResource::class;
}
