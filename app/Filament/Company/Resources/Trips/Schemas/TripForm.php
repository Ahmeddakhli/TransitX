<?php

declare(strict_types=1);

namespace App\Filament\Company\Resources\Trips\Schemas;

use Carbon\Carbon;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Modules\Operations\Enums\TripStatus;
use Modules\Operations\Models\Trip;

class TripForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                // trips.branch_id is NOT NULL and nothing fills it implicitly,
                // so the form has to ask for it or every save fails.
                Select::make('branch_id')
                    ->relationship('branch', 'name')
                    ->searchable()
                    ->preload()
                    ->required()
                    ->default(static fn (): ?string => auth()->user()?->branchId()),
                Select::make('route_id')
                    ->relationship('route', 'name')
                    ->searchable()
                    ->preload()
                    ->required(),
                Select::make('vehicle_id')
                    ->relationship('vehicle', 'plate_number')
                    ->searchable()
                    ->preload()
                    ->required(),
                Select::make('driver_id')
                    ->relationship('driver', 'name')
                    ->searchable()
                    ->preload()
                    ->required(),
                TextInput::make('reference_number')
                    ->required()
                    ->maxLength(30)
                    ->unique(Trip::class, ignoreRecord: true),
                DatePicker::make('departure_date')
                    ->required()
                    ->live(onBlur: true)
                    ->helperText(__('The calendar day the trip runs; the scheduled departure must fall on this day.')),
                DateTimePicker::make('scheduled_departure')
                    ->required()
                    ->seconds(false)
                    ->live(onBlur: true)
                    // departure_date is the date part of scheduled_departure everywhere
                    // trips are created (ScheduleTripAction, GenerateTripsFromTemplateAction),
                    // and reference numbers are keyed off it, so the two must agree.
                    ->rule(static fn (Get $get): Closure => static function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                        $departureDate = $get('departure_date');

                        if (blank($value) || blank($departureDate)) {
                            return;
                        }

                        if (! Carbon::parse($value)->isSameDay(Carbon::parse($departureDate))) {
                            $fail(__('The scheduled departure must fall on the departure date.'));
                        }
                    }),
                DateTimePicker::make('scheduled_arrival')
                    ->required()
                    ->seconds(false)
                    ->after('scheduled_departure')
                    ->validationMessages([
                        'after' => __('The scheduled arrival must be later than the scheduled departure.'),
                    ]),
                Select::make('status')
                    ->options([
                        TripStatus::Scheduled->value => TripStatus::Scheduled->label(),
                        TripStatus::Boarding->value => TripStatus::Boarding->label(),
                        TripStatus::InProgress->value => TripStatus::InProgress->label(),
                        TripStatus::Completed->value => TripStatus::Completed->label(),
                        TripStatus::Cancelled->value => TripStatus::Cancelled->label(),
                        TripStatus::Delayed->value => TripStatus::Delayed->label(),
                    ])
                    ->required(),
                TextInput::make('cancellation_reason')
                    ->columnSpanFull(),
                Select::make('trip_template_id')
                    ->relationship('tripTemplate', 'id')
                    ->searchable()
                    ->preload(),
            ]);
    }
}
