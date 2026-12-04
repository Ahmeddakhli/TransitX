<?php

declare(strict_types=1);

namespace App\Filament\Resources\Tenants\Tables;

use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Modules\Organization\Actions\ReviewMarketplaceOperatorAction;
use Modules\Organization\Enums\MarketplaceApprovalStatus;
use Modules\Organization\Models\Tenant;

class TenantsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')
                    ->label(__('ID'))
                    ->searchable(),
                TextColumn::make('name')
                    ->label(__('Name'))
                    ->searchable(),
                TextColumn::make('slug')
                    ->label(__('Slug'))
                    ->searchable(),
                TextColumn::make('plan')
                    ->label(__('Plan'))
                    ->searchable(),
                TextColumn::make('platform_fee_value')
                    ->label(__('Platform fee'))
                    ->formatStateUsing(fn ($record): string => \App\Filament\Pages\PlatformCommission::describeRule(
                        (string) $record->platform_fee_type,
                        (int) $record->platform_fee_value,
                    )),
                TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge()
                    ->searchable(),
                TextColumn::make('marketplace_status')
                    ->label(__('Marketplace approval'))
                    ->badge()
                    ->color(fn (MarketplaceApprovalStatus $state): string => match ($state) {
                        MarketplaceApprovalStatus::Approved => 'success',
                        MarketplaceApprovalStatus::Rejected, MarketplaceApprovalStatus::Suspended => 'danger',
                        MarketplaceApprovalStatus::PendingReview => 'warning',
                        MarketplaceApprovalStatus::Draft => 'gray',
                    })
                    ->searchable(),
                TextColumn::make('marketplace_review_reason')
                    ->label(__('Marketplace review reason'))
                    ->limit(48)
                    ->toggleable(),
                TextColumn::make('trial_ends_at')
                    ->label(__('Trial ends at'))
                    ->date()
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label(__('Created at'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->label(__('Updated at'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('marketplace_status')
                    ->label(__('Marketplace approval'))
                    ->options(MarketplaceApprovalStatus::class),
            ])
            ->recordActions([
                Action::make('reviewMarketplace')
                    ->label(__('Review marketplace access'))
                    ->icon('heroicon-o-clipboard-document-check')
                    ->color('primary')
                    ->visible(fn (): bool => auth()->user()?->is_platform_admin === true)
                    ->modalSubmitActionLabel(__('Save review'))
                    ->form([
                        Select::make('marketplace_status')
                            ->label(__('Decision'))
                            ->options(fn (Tenant $record): array => collect(
                                ReviewMarketplaceOperatorAction::allowedTransitions($record->marketplace_status)
                            )->mapWithKeys(fn (MarketplaceApprovalStatus $status): array => [
                                $status->value => $status->getLabel(),
                            ])->all())
                            ->required(),
                        Textarea::make('reason')
                            ->label(__('Review reason / evidence'))
                            ->required(fn (Get $get): bool => in_array($get('marketplace_status'), [
                                MarketplaceApprovalStatus::Rejected->value,
                                MarketplaceApprovalStatus::Suspended->value,
                            ], true))
                            ->rows(3)
                            ->maxLength(2000),
                    ])
                    ->action(function (Tenant $record, array $data): void {
                        $actor = auth()->user();

                        abort_unless($actor instanceof User, 403);

                        app(ReviewMarketplaceOperatorAction::class)->execute(
                            tenantId: $record->id,
                            actor: $actor,
                            nextStatus: MarketplaceApprovalStatus::from($data['marketplace_status']),
                            reason: $data['reason'] ?? null,
                        );
                    }),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
