<?php

declare(strict_types=1);

namespace Modules\Finance\Filament\Resources;

use App\Support\Money;
use BackedEnum;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Modules\Finance\Filament\Resources\WalletResource\Pages\ListWallets;
use Modules\Finance\Filament\Resources\WalletResource\Pages\ViewWallet;
use Modules\Finance\Filament\Resources\WalletResource\Tables\WalletsTable;
use Modules\Finance\Models\Wallet;

class WalletResource extends Resource
{
    protected static ?string $model = Wallet::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedWallet;

    /**
     * ViewWallet previously rendered an empty page.
     */
    public static function getNavigationLabel(): string
    {
        return __('Wallets');
    }

    public static function getModelLabel(): string
    {
        return __('Wallet');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Wallets');
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Wallet')
                ->columns(3)
                ->schema([
                    TextEntry::make('owner_type')->label(__('Owner type'))->badge(),
                    TextEntry::make('owner_id')->label(__('Owner id'))->copyable(),
                    TextEntry::make('currency'),
                    TextEntry::make('balance')
                        ->label(__('Available balance'))
                        ->weight('bold')
                        ->formatStateUsing(fn (?int $state, Wallet $record): string => Money::fromPiastres((int) $state, $record->currency)->format()),
                    TextEntry::make('reserved_balance')
                        ->label(__('Reserved'))
                        ->formatStateUsing(fn (?int $state, Wallet $record): string => Money::fromPiastres((int) $state, $record->currency)->format()),
                    TextEntry::make('created_at')->label(__('Opened'))->dateTime('Y-m-d H:i'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return WalletsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListWallets::route('/'),
            'view' => ViewWallet::route('/{record}'),
        ];
    }
}
