<?php

declare(strict_types=1);

namespace Modules\Website\Filament\Resources;

use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Modules\Website\Filament\Resources\CharterRequestResource\Pages\EditCharterRequest;
use Modules\Website\Filament\Resources\CharterRequestResource\Pages\ListCharterRequests;
use Modules\Website\Filament\Resources\CharterRequestResource\Pages\ViewCharterRequest;
use Modules\Website\Filament\Resources\CharterRequestResource\Tables\CharterRequestsTable;
use Modules\Website\Models\CharterRequest;

class CharterRequestResource extends Resource
{
    protected static ?string $model = CharterRequest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;


    public static function getModelLabel(): string
    {
        return __('Charter Request');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Charter Requests');
    }

    public static function getNavigationLabel(): string
    {
        return __('Charter Requests');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('status')
                    ->options([
                        CharterRequest::STATUS_PENDING => 'Pending',
                        CharterRequest::STATUS_CONTACTED => 'Contacted',
                        CharterRequest::STATUS_QUOTED => 'Quoted',
                        CharterRequest::STATUS_CONFIRMED => 'Confirmed',
                        CharterRequest::STATUS_CANCELLED => 'Cancelled',
                    ])
                    ->required(),
                Textarea::make('notes')
                    ->rows(4)
                    ->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return CharterRequestsTable::configure($table);
    }

    /** @return array<class-string, class-string> */
    public static function getRelations(): array
    {
        return [];
    }

    /** @return array<string, mixed> */
    public static function getPages(): array
    {
        return [
            'index' => ListCharterRequests::route('/'),
            'view' => ViewCharterRequest::route('/{record}'),
            'edit' => EditCharterRequest::route('/{record}/edit'),
        ];
    }
}
