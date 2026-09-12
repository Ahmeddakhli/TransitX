<?php

declare(strict_types=1);

namespace App\Filament\Company\Resources\SalesAgents\Tables;

use App\Support\Money;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use InvalidArgumentException;
use Modules\Identity\Enums\RoleName;
use Modules\Sales\Actions\ApproveSettlementAction;
use Modules\Sales\Models\SalesAgent;

class SalesAgentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('phone')
                    ->searchable(),
                TextColumn::make('branch.name')
                    ->label(__('Branch'))
                    ->placeholder('—'),
                TextColumn::make('commission_percent')
                    ->label(__('Commission'))
                    ->formatStateUsing(fn (int $state): string => number_format($state / 100, 2).'%')
                    ->sortable(),
                TextColumn::make('unsettled_balance')
                    ->label(__('Unsettled balance'))
                    ->state(fn (SalesAgent $record): string => Money::fromPiastres($record->unsettledBalance())->format()),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => $state === SalesAgent::STATUS_ACTIVE ? 'success' : 'gray'),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('approveSettlement')
                    ->label(__('Settle balance'))
                    ->icon('heroicon-o-banknotes')
                    ->color('success')
                    ->visible(fn (): bool => auth()->user()?->hasRole(RoleName::Accountant->value) === true
                        || auth()->user()?->hasRole(RoleName::CompanyAdmin->value) === true)
                    ->requiresConfirmation()
                    ->modalDescription(fn (SalesAgent $record): string => 'Pay out '.Money::fromPiastres($record->unsettledBalance())->format()
                        .' and mark all unsettled commission entries as settled. This cannot be undone.')
                    ->schema([
                        Textarea::make('notes')
                            ->label(__('Settlement notes'))
                            ->rows(2),
                    ])
                    ->action(function (SalesAgent $record, array $data): void {
                        try {
                            $settlement = app(ApproveSettlementAction::class)->execute(
                                agent: $record,
                                approvedBy: (string) auth()->id(),
                                notes: $data['notes'] ?? null,
                            );
                        } catch (InvalidArgumentException $exception) {
                            Notification::make()
                                ->title('Settlement failed')
                                ->body($exception->getMessage())
                                ->danger()
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->title('Settlement approved')
                            ->body('Paid out '.Money::fromPiastres($settlement->total_amount)->format().' to '.$record->name.'.')
                            ->success()
                            ->send();
                    }),
            ]);
    }
}
