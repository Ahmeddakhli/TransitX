<?php

declare(strict_types=1);

namespace Modules\Finance\Filament\Resources\PaymentResource\Pages;

use Filament\Resources\Pages\ViewRecord;
use Modules\Finance\Filament\Resources\PaymentResource;

class ViewPayment extends ViewRecord
{
    protected static string $resource = PaymentResource::class;
}
