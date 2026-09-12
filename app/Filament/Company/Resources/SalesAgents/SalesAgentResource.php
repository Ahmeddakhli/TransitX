<?php

declare(strict_types=1);

namespace App\Filament\Company\Resources\SalesAgents;

use App\Filament\Company\Resources\SalesAgents\Pages\CreateSalesAgent;
use App\Filament\Company\Resources\SalesAgents\Pages\EditSalesAgent;
use App\Filament\Company\Resources\SalesAgents\Pages\ListSalesAgents;
use App\Filament\Company\Resources\SalesAgents\Schemas\SalesAgentForm;
use App\Filament\Company\Resources\SalesAgents\Tables\SalesAgentsTable;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Modules\Sales\Models\SalesAgent;

class SalesAgentResource extends Resource
{
    protected static ?string $model = SalesAgent::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;


    public static function getModelLabel(): string
    {
        return __('Sales Agent');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Sales Agents');
    }

    public static function getNavigationLabel(): string
    {
        return __('Sales Agents');
    }

    public static function form(Schema $schema): Schema
    {
        return SalesAgentForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SalesAgentsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSalesAgents::route('/'),
            'create' => CreateSalesAgent::route('/create'),
            'edit' => EditSalesAgent::route('/{record}/edit'),
        ];
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ]);
    }
}
