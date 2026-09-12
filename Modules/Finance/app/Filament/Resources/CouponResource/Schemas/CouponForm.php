<?php

declare(strict_types=1);

namespace Modules\Finance\Filament\Resources\CouponResource\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Modules\Finance\Enums\CouponType;

class CouponForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('code')
                    ->required()
                    ->maxLength(50)
                    ->unique(ignoreRecord: true),
                Select::make('type')
                    ->options(CouponType::class)
                    ->required(),
                TextInput::make('value')
                    ->label(__('Value (in cents / percentage * 100)'))
                    ->numeric()
                    ->required()
                    ->minValue(1),
                TextInput::make('max_uses')
                    ->label(__('Max uses (0 = unlimited)'))
                    ->numeric()
                    ->default(0),
                TextInput::make('min_order_amount')
                    ->label(__('Min order amount (cents)'))
                    ->numeric()
                    ->default(0),
                TextInput::make('max_discount')
                    ->label(__('Max discount (cents, 0 = no max)'))
                    ->numeric()
                    ->default(0),
                DateTimePicker::make('valid_from')
                    ->required(),
                DateTimePicker::make('valid_until')
                    ->required(),
                Toggle::make('is_active')
                    ->default(true),
            ]);
    }
}
