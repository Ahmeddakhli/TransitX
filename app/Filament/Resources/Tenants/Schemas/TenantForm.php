<?php

declare(strict_types=1);

namespace App\Filament\Resources\Tenants\Schemas;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Modules\Organization\Enums\MarketplaceApprovalStatus;
use Modules\Organization\Enums\TenantStatus;
use Modules\Organization\Models\Tenant;

class TenantForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label(__('Name'))
                    ->required(),
                TextInput::make('slug')
                    ->label(__('Slug'))
                    ->required(),
                TextInput::make('plan')
                    ->label(__('Plan'))
                    ->required()
                    ->default('starter'),
                Select::make('status')
                    ->label(__('Status'))
                    ->options(TenantStatus::class)
                    ->default('trial')
                    ->required(),
                Select::make('marketplace_status')
                    ->label(__('Marketplace approval'))
                    ->options(MarketplaceApprovalStatus::class)
                    ->default(MarketplaceApprovalStatus::PendingReview->value)
                    ->required(),
                Textarea::make('marketplace_review_reason')
                    ->label(__('Marketplace review reason'))
                    ->rows(3)
                    ->maxLength(2000),
                DatePicker::make('trial_ends_at')
                    ->label(__('Trial ends at')),
                Select::make('platform_fee_type')
                    ->label(__('Platform fee type'))
                    ->options([
                        Tenant::FEE_PERCENT => __('Percentage of each ticket'),
                        Tenant::FEE_FIXED => __('Fixed amount per passenger'),
                    ])
                    ->default(Tenant::FEE_PERCENT)
                    ->live()
                    ->required(),
                // Stored as basis points or piastres; both are 1/100 of what
                // the administrator types (2.5 % → 250, 5.00 EGP → 500).
                TextInput::make('platform_fee_value')
                    ->label(fn (Get $get): string => $get('platform_fee_type') === Tenant::FEE_FIXED
                        ? __('Fee per passenger (EGP)')
                        : __('Fee percentage (%)'))
                    ->numeric()
                    ->minValue(0)
                    ->maxValue(fn (Get $get): ?int => $get('platform_fee_type') === Tenant::FEE_FIXED ? null : 100)
                    ->step(0.01)
                    ->default(0)
                    ->formatStateUsing(fn ($state): float => ((int) $state) / 100)
                    ->dehydrateStateUsing(fn ($state): int => (int) round(((float) $state) * 100))
                    ->required(),
            ]);
    }
}
