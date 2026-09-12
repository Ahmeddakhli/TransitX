<?php

declare(strict_types=1);

namespace App\Filament\Company\Resources\SalesAgents\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Modules\Organization\Models\Branch;
use Modules\Sales\Models\SalesAgent;

class SalesAgentForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required()
                    ->maxLength(255),
                TextInput::make('phone')
                    ->tel()
                    ->required()
                    ->maxLength(20),
                Select::make('user_id')
                    ->label(__('Login user'))
                    ->relationship('user', 'email')
                    ->searchable()
                    ->required(),
                Select::make('branch_id')
                    ->label(__('Home branch'))
                    ->options(fn (): array => Branch::query()->pluck('name', 'id')->all())
                    ->nullable(),
                TextInput::make('commission_percent')
                    ->label(__('Commission % (basis points, 500 = 5%)'))
                    ->numeric()
                    ->required()
                    ->minValue(0)
                    ->maxValue(10000),
                TextInput::make('max_discount_percent')
                    ->label(__('Max discount % (basis points)'))
                    ->numeric()
                    ->default(0)
                    ->minValue(0)
                    ->maxValue(10000),
                TextInput::make('national_id')
                    ->label(__('National ID'))
                    ->maxLength(30),
                Select::make('status')
                    ->options([
                        SalesAgent::STATUS_ACTIVE => 'Active',
                        SalesAgent::STATUS_INACTIVE => 'Inactive',
                    ])
                    ->default(SalesAgent::STATUS_ACTIVE)
                    ->required(),
            ]);
    }
}
