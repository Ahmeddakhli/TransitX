<?php

declare(strict_types=1);

namespace App\Filament\Company\Resources\Companies\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class CompanyForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required(),
                TextInput::make('name_ar'),
                TextInput::make('logo_path'),
                TextInput::make('commercial_registration'),
                TextInput::make('tax_number'),
            ]);
    }
}
