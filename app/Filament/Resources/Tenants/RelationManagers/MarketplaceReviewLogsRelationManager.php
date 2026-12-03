<?php

declare(strict_types=1);

namespace App\Filament\Resources\Tenants\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Modules\Organization\Enums\MarketplaceApprovalStatus;
use Modules\Organization\Models\MarketplaceReviewLog;

class MarketplaceReviewLogsRelationManager extends RelationManager
{
    protected static string $relationship = 'marketplaceReviewLogs';

    public static function getTitle(\Illuminate\Database\Eloquent\Model $ownerRecord, string $pageClass): string
    {
        return __('Marketplace review history');
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('new_status')
            ->modifyQueryUsing(fn ($query) => $query->with('reviewer:id,name'))
            ->columns([
                TextColumn::make('previous_status')
                    ->label(__('Previous status'))
                    ->formatStateUsing(fn (?string $state): string => $state === null
                        ? '—'
                        : (MarketplaceApprovalStatus::tryFrom($state)?->getLabel() ?? $state))
                    ->placeholder('—'),
                TextColumn::make('new_status')
                    ->label(__('New status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => MarketplaceApprovalStatus::tryFrom($state)?->getLabel() ?? $state),
                TextColumn::make('reason')
                    ->label(__('Review reason'))
                    ->wrap(),
                TextColumn::make('reviewer.name')
                    ->label(__('Reviewed by'))
                    ->placeholder(__('System')),
                TextColumn::make('created_at')
                    ->label(__('Reviewed at'))
                    ->dateTime('Y-m-d H:i:s')
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->headerActions([])
            ->recordActions([])
            ->toolbarActions([]);
    }
}
