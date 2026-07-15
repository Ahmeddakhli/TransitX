<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', config('app.name')) - {{ config('app.name') }}</title>

    <!-- Scripts -->
    @if (file_exists(public_path('build/manifest.json')))
        @vite(['Modules/Website/resources/assets/sass/app.scss', 'Modules/Website/resources/assets/js/app.js'])
    @endif
    @livewireStyles
</head>
<body class="font-sans antialiased bg-gray-50 text-gray-900">
    <!-- Header -->
    <header class="bg-white shadow-sm">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex justify-between items-center h-16">
                <div class="flex items-center">
                    <a href="{{ route('website.home') }}" class="text-xl font-bold text-primary-600">
                        {{ config('app.name') }}
                    </a>
                </div>
                <nav class="flex items-center space-x-4">
                    <a href="{{ route('website.booking') }}" class="text-gray-700 hover:text-primary-600">
                        {{ __('Book a Trip') }}
                    </a>
                    <a href="{{ route('website.ticket.lookup') }}" class="text-gray-700 hover:text-primary-600">
                        {{ __('My Ticket') }}
                    </a>
                    <a href="{{ route('website.contact') }}" class="text-gray-700 hover:text-primary-600">
                        {{ __('Contact') }}
                    </a>
                </nav>
            </div>
        </div>
    </header>

    <!-- Main Content -->
    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        @yield('content')
        {{ $slot ?? '' }}
    </main>

    <!-- Footer -->
    <footer class="bg-white border-t mt-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-8">
                <div>
                    <h3 class="text-sm font-semibold text-gray-900 uppercase tracking-wider">{{ config('app.name') }}</h3>
                    <ul class="mt-4 space-y-2">
                        <li>
                            <a href="{{ route('website.booking') }}" class="text-gray-500 hover:text-gray-700 text-sm">{{ __('Book a Trip') }}</a>
                        </li>
                        <li>
                            <a href="{{ route('website.ticket.lookup') }}" class="text-gray-500 hover:text-gray-700 text-sm">{{ __('My Ticket') }}</a>
                        </li>
                        <li>
                            <a href="{{ route('website.contact') }}" class="text-gray-500 hover:text-gray-700 text-sm">{{ __('Contact Us') }}</a>
                        </li>
                    </ul>
                </div>
                <div>
                    <h3 class="text-sm font-semibold text-gray-900 uppercase tracking-wider">{{ __('Newsletter') }}</h3>
                    <div class="mt-4">
                        @livewire('newsletter.subscribe')
                    </div>
                </div>
                <div class="flex items-end justify-center md:justify-end">
                    <p class="text-gray-500 text-sm">
                        &copy; {{ date('Y') }} {{ config('app.name') }}. {{ __('All rights reserved.') }}
                    </p>
                </div>
            </div>
        </div>
    </footer>

    @livewireScripts
</body>
</html>
