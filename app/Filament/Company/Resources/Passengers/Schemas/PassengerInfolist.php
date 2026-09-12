<?php

declare(strict_types=1);

namespace App\Filament\Company\Resources\Passengers\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class PassengerInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Passenger')
                ->columns(3)
                ->schema([
                    TextEntry::make('user.name')->label('Name'),
                    TextEntry::make('user.phone')->label('Phone')->placeholder('—'),
                    TextEntry::make('user.email')->label('Email')->placeholder('—'),
                    TextEntry::make('gender')->badge()->placeholder('—'),
                    TextEntry::make('date_of_birth')->label('Date of birth')->date()->placeholder('—'),
                    TextEntry::make('created_at')->label('Registered')->date('Y-m-d'),
                ]),
        ]);
    }
}
