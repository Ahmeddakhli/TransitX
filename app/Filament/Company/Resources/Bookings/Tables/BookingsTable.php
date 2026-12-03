<?php

declare(strict_types=1);

namespace App\Filament\Company\Resources\Bookings\Tables;

use App\Models\User;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Modules\Booking\Actions\CancelBookingAction;
use Modules\Booking\Actions\RespondToBookingRequestAction;
use Modules\Booking\Actions\RespondToOperatorRefundAction;
use Modules\Booking\Enums\BookingStatus;
use Modules\Booking\Models\Booking;
use Modules\Identity\Enums\RoleName;

class BookingsTable
{
    /**
     * Who may cancel or refund a ticket.
     *
     * BookingPolicy intentionally leaves managers() empty — bookings are never
     * hand-edited — so there is no update ability to lean on here. Cancellation
     * and refund are money-moving operations, so they are restricted to the
     * roles that own revenue rather than to everyone who can read the list
     * (a Dispatcher and a Driver can both view tickets).
     */
    protected static function canManageTickets(): bool
    {
        $roles = auth()->user()?->panelRoles() ?? [];

        return (bool) array_intersect($roles, [
            RoleName::CompanyAdmin->value,
            RoleName::BranchManager->value,
            RoleName::Accountant->value,
        ]);
    }

    protected static function canRespondToOperatorRequests(): bool
    {
        $roles = auth()->user()?->panelRoles() ?? [];

        return (bool) array_intersect($roles, [
            RoleName::CompanyAdmin->value,
            RoleName::BranchManager->value,
            RoleName::Dispatcher->value,
        ]);
    }

    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('reference_number')
                    ->label(__('Reference'))
                    ->searchable()
                    ->sortable()
                    ->copyable(),
                TextColumn::make('passenger.user.name')
                    ->label(__('Passenger'))
                    ->searchable()
                    ->default('—'),
                TextColumn::make('trip.reference_number')
                    ->label(__('Trip'))
                    ->searchable(),
                TextColumn::make('trip.route.name')
                    ->label(__('Route'))
                    ->default('—'),
                TextColumn::make('seat.label')
                    ->label(__('Seat'))
                    ->default('—'),
                TextColumn::make('status')
                    ->badge()
                    ->sortable()
                    ->color(fn (BookingStatus|string $state): string => match (is_string($state) ? $state : $state->value) {
                        'confirmed', 'completed' => 'success',
                        'boarded' => 'info',
                        'pending' => 'warning',
                        'cancelled', 'no_show' => 'danger',
                        'refunded' => 'gray',
                        default => 'gray',
                    }),
                TextColumn::make('operator_confirmation_status')
                    ->label(__('Operator response'))
                    ->badge()
                    ->placeholder('—')
                    ->color(fn (?string $state): string => match ($state) {
                        'accepted' => 'success',
                        'pending' => 'warning',
                        'rejected', 'expired' => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('payment_method')
                    ->label(__('Payment'))
                    ->badge()
                    ->sortable(),
                TextColumn::make('payment_collection_status')
                    ->label(__('Collection / refund'))
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        'due' => __('Due'),
                        'paid' => __('Paid'),
                        'refund_requested' => __('Refund requested'),
                        'operator_refund_reported' => __('Operator reported refund'),
                        'refund_disputed' => __('Refund disputed'),
                        default => __('Legacy / not tracked'),
                    })
                    ->color(fn (?string $state): string => match ($state) {
                        'paid' => 'success',
                        'due', 'refund_requested' => 'warning',
                        'operator_refund_reported' => 'info',
                        'refund_disputed' => 'danger',
                        default => 'gray',
                    }),
                // Money is stored as integer piastres; never format it as a
                // float (ENG money rule).
                TextColumn::make('total_amount')
                    ->label(__('Total'))
                    ->formatStateUsing(fn (?int $state, Booking $record): string => Money::fromPiastres((int) $state, $record->currency)->format())
                    ->sortable()
                    ->alignEnd(),
                TextColumn::make('created_at')
                    ->label(__('Booked'))
                    ->dateTime('Y-m-d H:i')
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')
                    ->options(collect(BookingStatus::cases())
                        ->mapWithKeys(fn (BookingStatus $s): array => [$s->value => ucfirst(str_replace('_', ' ', $s->value))])
                        ->all())
                    ->multiple(),
                SelectFilter::make('payment_collection_status')
                    ->label(__('Collection / refund'))
                    ->options([
                        'due' => __('Due'),
                        'paid' => __('Paid'),
                        'refund_requested' => __('Refund requested'),
                        'operator_refund_reported' => __('Operator reported refund'),
                        'refund_disputed' => __('Refund disputed'),
                    ])
                    ->multiple(),
                SelectFilter::make('payment_method')
                    ->options([
                        'wallet' => 'Wallet',
                        'card' => 'Card',
                        'cash' => 'Cash',
                        'pay_later' => 'Pay later',
                        'operator_cash' => 'Pay operator in cash',
                    ])
                    ->multiple(),
                Filter::make('booked_between')
                    ->schema([
                        \Filament\Forms\Components\DatePicker::make('from')->label(__('Booked from')),
                        \Filament\Forms\Components\DatePicker::make('until')->label(__('Booked until')),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            // Half-open range on the raw column: a ::date cast
                            // would forfeit idx_bookings_tenant_created.
                            ->when($data['from'] ?? null, fn (Builder $q, string $d): Builder => $q->where('created_at', '>=', \Carbon\Carbon::parse($d)->startOfDay()))
                            ->when($data['until'] ?? null, fn (Builder $q, string $d): Builder => $q->where('created_at', '<', \Carbon\Carbon::parse($d)->addDay()->startOfDay()));
                    }),
            ])
            ->recordActions([
                ViewAction::make(),

                Action::make('accept_operator_request')
                    ->label(__('Accept booking request'))
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(fn (Booking $record): bool => $record->status === BookingStatus::Pending
                        && $record->payment_method === 'operator_cash'
                        && $record->operator_confirmation_status === 'pending'
                        && self::canRespondToOperatorRequests())
                    ->action(function (Booking $record): void {
                        $actor = auth()->user();

                        if (! $actor instanceof User) {
                            return;
                        }

                        try {
                            app(RespondToBookingRequestAction::class)->execute(
                                bookingId: $record->getKey(),
                                actor: $actor,
                                accepted: true,
                            );

                            Notification::make()->title(__('Booking request accepted'))->success()->send();
                        } catch (\Throwable $exception) {
                            Notification::make()->title(__('Could not accept booking request'))
                                ->body($exception->getMessage())->danger()->send();
                        }
                    }),

                Action::make('reject_operator_request')
                    ->label(__('Reject booking request'))
                    ->color('danger')
                    ->requiresConfirmation()
                    ->schema([
                        Textarea::make('reason')->label(__('Reason'))->required()->maxLength(500),
                    ])
                    ->visible(fn (Booking $record): bool => $record->payment_method === 'operator_cash'
                        && $record->operator_confirmation_status === 'pending'
                        && self::canRespondToOperatorRequests())
                    ->action(function (Booking $record, array $data): void {
                        $actor = auth()->user();

                        if (! $actor instanceof User) {
                            return;
                        }

                        try {
                            app(RespondToBookingRequestAction::class)->execute(
                                bookingId: $record->getKey(),
                                actor: $actor,
                                accepted: false,
                                reason: $data['reason'],
                            );

                            Notification::make()->title(__('Booking request rejected'))->success()->send();
                        } catch (\Throwable $exception) {
                            Notification::make()->title(__('Could not reject booking request'))
                                ->body($exception->getMessage())->danger()->send();
                        }
                    }),


                Action::make('confirm_operator_refund')
                    ->label(__('Record operator-reported refund'))
                    ->color('success')
                    ->requiresConfirmation()
                    ->schema([
                        TextInput::make('operator_reference')
                            ->label(__('Operator refund reference'))
                            ->maxLength(128),
                        Textarea::make('evidence_note')
                            ->label(__('Evidence note'))
                            ->maxLength(1000),
                    ])
                    ->visible(fn (Booking $record): bool => $record->payment_collection_status === 'refund_requested'
                        && self::canRespondToOperatorRequests())
                    ->action(function (Booking $record, array $data): void {
                        $actor = auth()->user();

                        if (! $actor instanceof User) {
                            return;
                        }

                        try {
                            app(RespondToOperatorRefundAction::class)->execute(
                                bookingId: $record->getKey(),
                                actor: $actor,
                                decision: 'confirm',
                                operatorReference: $data['operator_reference'] ?? null,
                                evidenceNote: $data['evidence_note'] ?? null,
                            );

                            Notification::make()
                                ->title(__('Operator refund report recorded'))
                                ->body(__('This is an operator assertion and is not independently verified settlement.'))
                                ->success()
                                ->send();
                        } catch (\Throwable $exception) {
                            Notification::make()
                                ->title(__('Could not record operator refund'))
                                ->body($exception->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),

                Action::make('dispute_operator_refund')
                    ->label(__('Dispute refund request'))
                    ->color('danger')
                    ->requiresConfirmation()
                    ->schema([
                        Textarea::make('reason')
                            ->label(__('Reason'))
                            ->required()
                            ->maxLength(500),
                    ])
                    ->visible(fn (Booking $record): bool => $record->payment_collection_status === 'refund_requested'
                        && self::canRespondToOperatorRequests())
                    ->action(function (Booking $record, array $data): void {
                        $actor = auth()->user();

                        if (! $actor instanceof User) {
                            return;
                        }

                        try {
                            app(RespondToOperatorRefundAction::class)->execute(
                                bookingId: $record->getKey(),
                                actor: $actor,
                                decision: 'dispute',
                                reason: $data['reason'],
                            );

                            Notification::make()
                                ->title(__('Refund request disputed'))
                                ->success()
                                ->send();
                        } catch (\Throwable $exception) {
                            Notification::make()
                                ->title(__('Could not dispute refund request'))
                                ->body($exception->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),

                // Cancellation goes through the domain Action so the refund,
                // seat release and BookingCancelled event all happen.
                Action::make('cancel')
                    ->label(__('Cancel'))
                    ->icon(Heroicon::OutlinedXCircle)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Cancel this ticket')
                    ->modalDescription('The seat is returned to sale. A wallet-paid ticket is refunded to the passenger wallet according to the cancellation policy.')
                    ->schema([
                        Textarea::make('reason')
                            ->label(__('Reason'))
                            ->required()
                            ->maxLength(500),
                    ])
                    ->visible(fn (Booking $record): bool => in_array($record->status, [BookingStatus::Pending, BookingStatus::Confirmed], true)
                        && self::canManageTickets())
                    ->action(function (Booking $record, array $data): void {
                        try {
                            app(CancelBookingAction::class)->execute(
                                bookingId: $record->getKey(),
                                reason: $data['reason'],
                            );

                            Notification::make()
                                ->title('Ticket cancelled')
                                ->success()
                                ->send();
                        } catch (\Throwable $e) {
                            Notification::make()
                                ->title('Could not cancel this ticket')
                                ->body($e->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
            ])
            ->toolbarActions([]);
    }
}
