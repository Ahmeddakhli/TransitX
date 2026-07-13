<?php

declare(strict_types=1);

namespace App\Filament\Company\Resources\Taxes;

use App\Filament\Company\Resources\Taxes\Pages\CreateTax;
use App\Filament\Company\Resources\Taxes\Pages\EditTax;
use App\Filament\Company\Resources\Taxes\Pages\ListTaxes;
use BackedEnum;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Modules\Finance\Models\TaxDefinition;
use UnitEnum;

class TaxDefinitionResource extends Resource
{
    protected static ?string $model = TaxDefinition::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCurrencyDollar;

    protected static string|UnitEnum|null $navigationGroup = 'Finance';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Name')
                    ->required()
                    ->maxLength(255),
                TextInput::make('name_ar')
                    ->label('Name (Arabic)')
                    ->maxLength(255),
                TextInput::make('percentage')
                    ->label('Percentage (basis points)')
                    ->helperText('e.g. 1400 = 14%')
                    ->numeric()
                    ->required()
                    ->minValue(0)
                    ->maxValue(10000),
                Toggle::make('is_active')
                    ->label('Active')
                    ->default(true),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->searchable(),
                TextColumn::make('name_ar')
                    ->label('Arabic'),
                TextColumn::make('percentage')
                    ->label('Rate')
                    ->formatStateUsing(fn (int $state): string => ($state / 100) . '%'),
                ToggleColumn::make('is_active')
                    ->label('Active'),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable(),
            ])
            ->filters([
                //
            ])
            ->actions([
                //
            ])
            ->bulkActions([
                //
            ]);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTaxes::route('/'),
            'create' => CreateTax::route('/create'),
            'edit' => EditTax::route('/{record}/edit'),
        ];
    }
}
