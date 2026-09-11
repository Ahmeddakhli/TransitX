@extends('website::layouts.public')

@section('content')
<div class="text-center py-12">
    <h1 class="text-4xl font-bold text-gray-900 mb-4">Welcome to {{ config('app.name') }}</h1>
    <p class="text-lg text-gray-600 mb-8">Book your bus tickets online with ease.</p>
    <a href="{{ route('website.booking') }}"
       class="inline-block px-8 py-3 bg-orange-500 text-white rounded-lg font-semibold hover:bg-orange-600 shadow-md transition-all duration-150">
        Book a Trip Now
    </a>
</div>

<!-- Auth Action Cards -->
<div class="max-w-2xl mx-auto mt-8">
    @auth
        <div class="bg-gradient-to-r from-primary-50 to-primary-100 rounded-xl p-8 text-center shadow-sm">
            <div class="text-5xl mb-4">👋</div>
            <h2 class="text-2xl font-bold text-gray-900 mb-2">Welcome back, {{ Auth::user()->name }}!</h2>
            <p class="text-gray-600 mb-6">Manage your account, view your trips, and earn loyalty points.</p>
            <div class="flex flex-wrap justify-center gap-4">
                <a href="{{ route('website.profile', ['locale' => app()->getLocale()]) }}" wire:navigate
                   class="inline-flex items-center gap-2 px-6 py-3 bg-primary-600 text-white rounded-lg font-semibold hover:bg-primary-700 shadow-md transition-all duration-150">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                    My Profile
                </a>
                <a href="{{ route('website.booking.history', ['locale' => app()->getLocale()]) }}" wire:navigate
                   class="inline-flex items-center gap-2 px-6 py-3 bg-white text-primary-700 border-2 border-primary-600 rounded-lg font-semibold hover:bg-primary-50 shadow-md transition-all duration-150">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                    My Trips
                </a>
                <a href="{{ route('website.loyalty', ['locale' => app()->getLocale()]) }}" wire:navigate
                   class="inline-flex items-center gap-2 px-6 py-3 bg-yellow-400 text-white rounded-lg font-semibold hover:bg-yellow-500 shadow-md transition-all duration-150">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11.049 2.927c.3-.921 1.603-.921 1.902 0l1.519 4.674a1 1 0 00.95.69h4.915c.969 0 1.371 1.24.588 1.81l-3.976 2.888a1 1 0 00-.363 1.118l1.518 4.674c.3.922-.755 1.688-1.538 1.118l-3.976-2.888a1 1 0 00-1.176 0l-3.976 2.888c-.783.57-1.838-.197-1.538-1.118l1.518-4.674a1 1 0 00-.363-1.118l-3.976-2.888c-.784-.57-.38-1.81.588-1.81h4.914a1 1 0 00.951-.69l1.519-4.674z"/></svg>
                    Loyalty Points
                </a>
            </div>
        </div>
    @else
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <!-- Login Card -->
            <a href="{{ route('website.login', ['locale' => app()->getLocale()]) }}" wire:navigate
               class="group bg-white rounded-xl shadow-md p-8 text-center hover:shadow-lg transition-all duration-200 border-2 border-transparent hover:border-primary-200">
                <div class="w-16 h-16 bg-primary-100 rounded-full flex items-center justify-center mx-auto mb-4 group-hover:bg-primary-200 transition-colors">
                    <svg class="w-8 h-8 text-primary-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 16l-4-4m0 0l4-4m-4 4h14m-5 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013 3v1"/>
                    </svg>
                </div>
                <h2 class="text-xl font-bold text-gray-900 mb-2">Login</h2>
                <p class="text-gray-500 text-sm">Sign in to your account to manage bookings, view your wallet, and more.</p>
                <div class="mt-4 text-primary-600 font-semibold group-hover:underline">
                    Sign In →
                </div>
            </a>

            <!-- Register Card -->
            <a href="{{ route('website.register', ['locale' => app()->getLocale()]) }}" wire:navigate
               class="group bg-white rounded-xl shadow-md p-8 text-center hover:shadow-lg transition-all duration-200 border-2 border-transparent hover:border-primary-200">
                <div class="w-16 h-16 bg-orange-100 rounded-full flex items-center justify-center mx-auto mb-4 group-hover:bg-orange-200 transition-colors">
                    <svg class="w-8 h-8 text-orange-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"/>
                    </svg>
                </div>
                <h2 class="text-xl font-bold text-gray-900 mb-2">Create Account</h2>
                <p class="text-gray-500 text-sm">Register to earn loyalty points, manage your wallet, and track your trip history.</p>
                <div class="mt-4 text-orange-600 font-semibold group-hover:underline">
                    Get Started →
                </div>
            </a>
        </div>

        <!-- Benefits Section -->
        <div class="mt-10 grid grid-cols-1 md:grid-cols-3 gap-4 text-center">
            <div class="bg-white rounded-lg p-6 shadow-sm">
                <div class="text-3xl mb-2">⭐</div>
                <h3 class="font-semibold text-gray-900">Earn Loyalty Points</h3>
                <p class="text-sm text-gray-500">Get points on every booking</p>
            </div>
            <div class="bg-white rounded-lg p-6 shadow-sm">
                <div class="text-3xl mb-2">💰</div>
                <h3 class="font-semibold text-gray-900">Manage Wallet</h3>
                <p class="text-sm text-gray-500">Top up & pay with ease</p>
            </div>
            <div class="bg-white rounded-lg p-6 shadow-sm">
                <div class="text-3xl mb-2">🎫</div>
                <h3 class="font-semibold text-gray-900">Trip History</h3>
                <p class="text-sm text-gray-500">View & rate your trips</p>
            </div>
        </div>
    @endauth
</div>
@endsection
