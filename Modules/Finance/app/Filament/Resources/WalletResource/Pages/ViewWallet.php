<?php

declare(strict_types=1);

namespace Modules\Finance\Filament\Resources\WalletResource\Pages;

use Filament\Resources\Pages\ViewRecord;
use Modules\Finance\Filament\Resources\WalletResource;

class ViewWallet extends ViewRecord
{
    protected static string $resource = WalletResource::class;
}
