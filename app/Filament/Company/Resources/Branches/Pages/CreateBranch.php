<?php

declare(strict_types=1);

namespace App\Filament\Company\Resources\Branches\Pages;

use App\Filament\Company\Resources\Branches\BranchResource;
use Filament\Resources\Pages\CreateRecord;

class CreateBranch extends CreateRecord
{
    protected static string $resource = BranchResource::class;
}
