<?php

declare(strict_types=1);

namespace App\Filament\Company\Resources\Employees\Schemas;

use App\Models\User;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Modules\Organization\Models\Employee;

class EmployeeForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('branch_id')
                    ->relationship('branch', 'name')
                    ->required(),
                Select::make('user_id')
                    ->label(__('User'))
                    ->options(
                        // Only users not already employed anywhere — never
                        // expose another tenant's staff in the dropdown.
                        fn (): array => User::query()
                            ->whereNotIn('id', Employee::query()->withoutGlobalScopes()->select('user_id'))
                            ->pluck('name', 'id')
                            ->all()
                    )
                    ->searchable()
                    ->required(),
                TextInput::make('title'),
            ]);
    }
}
