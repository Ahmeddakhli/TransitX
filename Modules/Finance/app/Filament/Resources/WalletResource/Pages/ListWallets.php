<?php

declare(strict_types=1);

namespace Modules\Finance\Filament\Resources\WalletResource\Pages;

use Filament\Resources\Pages\ListRecords;
use Modules\Finance\Filament\Resources\WalletResource;

class ListWallets extends ListRecords
{
    protected static string $resource = WalletResource::class;
}
