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
use Modules\Finance\Filament\Resources\PaymentResource\Pages\ListPayments;
use Modules\Finance\Filament\Resources\PaymentResource\Pages\ViewPayment;
use Modules\Finance\Filament\Resources\PaymentResource\Tables\PaymentsTable;
use Modules\Finance\Models\Payment;

class PaymentResource extends Resource
{
    protected static ?string $model = Payment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    /**
     * ViewPayment previously rendered an empty page: form() returned the bare
     * schema and no infolist was declared.
     */
    public static function getNavigationLabel(): string
    {
        return __('Payments');
    }

    public static function getModelLabel(): string
    {
        return __('Payment');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Payments');
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Payment')
                ->columns(3)
                ->schema([
                    TextEntry::make('id')->label(__('Payment id'))->copyable(),
                    TextEntry::make('status')->badge(),
                    TextEntry::make('amount')
                        ->label(__('Amount'))
                        // Explicit local rather than `$record->wallet?->currency`:
                        // larastan's belongsTo nullability inference flip-flops
                        // between runs, so flow narrowing keeps this stable.
                        ->formatStateUsing(function (?int $state, Payment $record): string {
                            $wallet = $record->wallet;

                            return Money::fromPiastres(
                                (int) $state,
                                $wallet !== null ? $wallet->currency : 'EGP',
                            )->format();
                        }),
                    TextEntry::make('gateway')->badge(),
                    TextEntry::make('gateway_reference')->label(__('Gateway reference'))->placeholder('—')->copyable(),
                    TextEntry::make('created_at')->label(__('Received'))->dateTime('Y-m-d H:i'),
                ]),

            Section::make('Gateway response')
                ->collapsed()
                ->schema([
                    // Raw provider payload, kept for reconciliation. Rendered as
                    // formatted JSON rather than a key/value grid because its
                    // shape differs per gateway.
                    TextEntry::make('gateway_response')
                        ->label(__(''))
                        ->placeholder('—')
                        ->formatStateUsing(fn (mixed $state): string => $state === null
                            ? '—'
                            : (string) json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE))
                        ->fontFamily('mono'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return PaymentsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPayments::route('/'),
            'view' => ViewPayment::route('/{record}'),
        ];
    }
}
