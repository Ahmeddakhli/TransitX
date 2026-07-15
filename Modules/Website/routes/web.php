<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

// Public routes (no auth required)
// Home route is handled by routes/web.php to avoid conflict
Route::get('/booking', \Modules\Website\Livewire\BookingSearch::class)->name('website.booking');
Route::get('/booking/seats/{trip}', \Modules\Website\Livewire\SeatSelection::class)->name('website.booking.seats');
Route::get('/booking/checkout/{trip}', \Modules\Website\Livewire\Checkout::class)->name('website.booking.checkout');
Route::get('/booking/confirmation/{booking}', \Modules\Website\Livewire\BookingConfirmation::class)->name('website.booking.confirmation');
Route::get('/ticket/lookup', \Modules\Website\Livewire\TicketLookup::class)->name('website.ticket.lookup');
Route::get('/contact', \Modules\Website\Livewire\ContactForm::class)->name('website.contact');
