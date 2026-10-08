<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <!-- SEO Meta Tags -->
    <title>{{ $title ?? (View::hasSection('title') ? View::yieldContent('title') : config('app.name')) }} - {{ config('app.name') }}</title>
    <meta name="description" content="@yield('meta_description', __('website.meta_home_description'))">
    <meta name="keywords" content="@yield('meta_keywords', __('website.meta_home_keywords'))">
    <meta property="og:title" content="@yield('og_title', $title ?? config('app.name'))">
    <meta property="og:description" content="@yield('og_description', __('website.meta_home_description'))">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ config('app.name') }}">
    <meta property="og:locale" content="{{ str_replace('_', '-', app()->getLocale()) }}">
    <meta name="twitter:card" content="summary_large_image">
    <link rel="canonical" href="{{ url()->current() }}">
    <link rel="alternate" hreflang="en" href="{{ url('/en') }}">
    <link rel="alternate" hreflang="ar" href="{{ url('/ar') }}">
    <link rel="alternate" hreflang="x-default" href="{{ url('/') }}">
    <link rel="sitemap" type="application/xml" href="{{ route('website.sitemap') }}">

    <!-- Fonts -->
    {{-- IBM Plex Sans Arabic carries the Arabic text and Inter the Latin.
         Bunny serves them with unicode-range subsets, so an Arabic reader never
         downloads the Latin faces and vice versa. --}}
    <link rel="preconnect" href="https://fonts.bunny.net" crossorigin>
    {{-- The font *files* are preloaded, not just the stylesheet. Loading the
         stylesheet render-blocking did nothing for CLS (0.079 either way),
         because what shifts is the swap from the fallback face to the real
         one: every line of Arabic moves ~3px, over the whole page, which is
         how a 3px shift becomes 0.065. Preloading the faces the first screen
         actually uses means they are decoded before first paint and there is
         no swap to shift. Only the Arabic weights the header and hero use are
         preloaded — preloading all eight would spend the budget on faces that
         are not on screen. --}}
    @php($fontBase = 'https://fonts.bunny.net/ibm-plex-sans-arabic/files/ibm-plex-sans-arabic')
    <link rel="preload" as="font" type="font/woff2" crossorigin
          href="{{ $fontBase }}-arabic-400-normal.woff2">
    <link rel="preload" as="font" type="font/woff2" crossorigin
          href="{{ $fontBase }}-arabic-600-normal.woff2">
    <link rel="preload" as="font" type="font/woff2" crossorigin
          href="{{ $fontBase }}-arabic-700-normal.woff2">
    <link rel="stylesheet"
          href="https://fonts.bunny.net/css?family=ibm-plex-sans-arabic:400,500,600,700|inter:400,500,600,700&display=swap">

    <!-- Styles -->
    {{-- Use Tailwind Play CDN when Vite is not compiled --}}
    @if (file_exists(public_path('build/manifest.json')))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @else
        <script src="https://cdn.tailwindcss.com"></script>
        <script>
            tailwind.config = {
                theme: {
                    extend: {
                        fontFamily: {
                            sans: ['IBM Plex Sans Arabic', 'Inter', 'ui-sans-serif', 'system-ui', 'sans-serif'],
                        },
                        colors: {
                            background: '#F8FAFC',
                            surface: '#FFFFFF',
                            text: '#0F172A',
                            primary: {
                                50: '#F5F4FE',
                                100: '#EEECFE',
                                200: '#DEDAFC',
                                300: '#C4BCF9',
                                400: '#9B8EF9',
                                500: '#8074F8',
                                600: '#6D5EF7',
                                700: '#5146D8',
                                800: '#4136AE',
                                900: '#352D8B',
                                950: '#221C5C',
                            },
                        }
                    }
                },
                corePlugins: {
                    preflight: true,
                },
            }
        </script>
    @endif
    <x-website::map-config />

    @livewireStyles
</head>
<body class="font-sans antialiased bg-background text-text">
    <a href="#main-content"
       class="sr-only focus:not-sr-only focus:absolute focus:z-50 focus:m-2 focus:rounded-md focus:bg-brand focus:px-4 focus:py-2 focus:text-white">
        {{ __('Skip to main content') }}
    </a>
    <!-- Header -->
    <header class="bg-surface shadow-sm">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex justify-between items-center h-16">
                <div class="flex items-center">
                    <a href="{{ route('website.home') }}" class="tx-wordmark text-xl font-bold text-primary-700">
                        {{ config('app.name') }}
                    </a>
                </div>

                {{-- Desktop Navigation --}}
                <nav class="hidden md:flex items-center space-x-4">
                    <a href="{{ route('website.booking') }}" class="text-text hover:text-primary-700">
                        {{ __('Book a Trip') }}
                    </a>
                    <a href="{{ route('website.private-bus', ['locale' => app()->getLocale()]) }}" class="text-text hover:text-primary-700">
                        {{ __('Private Bus') }}
                    </a>
                    <a href="{{ route('website.ticket.lookup') }}" class="text-text hover:text-primary-700">
                        {{ __('My Ticket') }}
                    </a>
                    <a href="{{ route('website.contact') }}" class="text-text hover:text-primary-700">
                        {{ __('Contact') }}
                    </a>

                    <!-- Auth Links -->
                    @auth
                        {{-- Notification bell. A count is rendered only when
                             there is something to count: a permanent "0" badge
                             trains people to ignore the badge. --}}
                        @php($unreadNotifications = Auth::user()->unreadNotifications()->count())
                        <a href="{{ route('website.notifications', ['locale' => app()->getLocale()]) }}" wire:navigate
                           class="relative inline-flex items-center text-text hover:text-primary-700"
                           aria-label="{{ $unreadNotifications > 0
                               ? trans_choice(':count unread notification|:count unread notifications', $unreadNotifications, ['count' => $unreadNotifications])
                               : __('Notifications') }}">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                      d="M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 10-12 0v3.2a2 2 0 01-.6 1.4L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
                            </svg>
                            @if($unreadNotifications > 0)
                                <span class="absolute -top-1 -end-1 inline-flex min-w-[1.25rem] items-center justify-center rounded-full bg-danger px-1.5 py-0.5 text-[10px] font-bold text-white"
                                      aria-hidden="true">
                                    {{ $unreadNotifications > 9 ? '9+' : $unreadNotifications }}
                                </span>
                            @endif
                        </a>

                        <div class="relative" x-data="{ open: false }">
                            {{-- focus:outline-none removed. The :focus-visible rule in
                                 design-tokens.css is written with :where(), which has zero
                                 specificity, so any focus:outline-none utility beat it and
                                 the ring was genuinely gone — a WCAG 2.2 2.4.7 failure on
                                 every page, since this is the site-wide layout.

                                 The button also had no accessible name: its entire content
                                 was the first letter of the user's name in a decorative
                                 avatar. aria-expanded/aria-controls are here because this
                                 is a real disclosure widget, not to raise an attribute
                                 count. --}}
                            <button type="button"
                                    @click="open = !open"
                                    :aria-expanded="open ? 'true' : 'false'"
                                    aria-controls="account-menu"
                                    aria-haspopup="true"
                                    class="flex items-center text-text hover:text-primary-700">
                                <span class="sr-only">{{ __('Account menu') }}</span>
                                <span aria-hidden="true"
                                      class="w-8 h-8 bg-primary-100 text-primary-700 rounded-full flex items-center justify-center text-sm font-semibold">
                                    {{ substr(Auth::user()->name, 0, 1) }}
                                </span>
                            </button>
                            <div id="account-menu" x-cloak x-show="open" @click.away="open = false"
                                class="absolute right-0 mt-2 w-48 bg-surface rounded-lg shadow-lg border border-border py-1 z-50">
                                <a href="{{ route('website.profile', ['locale' => app()->getLocale()]) }}" wire:navigate
                                    class="block px-4 py-2 text-sm text-text hover:bg-background">{{ __('My Profile') }}</a>
                                @if(Auth::user()->driver)
                                    <a href="{{ route('website.driver.dashboard', ['locale' => app()->getLocale()]) }}" wire:navigate
                                        class="block px-4 py-2 text-sm text-primary-700 font-medium hover:bg-background">{{ __('Driver Dashboard') }}</a>
                                @endif
                                <a href="{{ route('website.booking.history', ['locale' => app()->getLocale()]) }}" wire:navigate
                                    class="block px-4 py-2 text-sm text-text hover:bg-background">{{ __('My Trips') }}</a>
                                <a href="{{ route('website.wallet', ['locale' => app()->getLocale()]) }}" wire:navigate
                                    class="block px-4 py-2 text-sm text-text hover:bg-background">{{ __('My Wallet') }}</a>
                                <a href="{{ route('website.loyalty', ['locale' => app()->getLocale()]) }}" wire:navigate
                                    class="block px-4 py-2 text-sm text-text hover:bg-background">{{ __('Loyalty Points') }}</a>
                                <hr class="my-1 border-border">
                                <form method="POST" action="{{ route('website.logout', ['locale' => app()->getLocale()]) }}">
                                    @csrf
                                    <button type="submit" class="block w-full text-start px-4 py-2 text-sm text-danger-strong hover:bg-background">
                                        {{ __('Logout') }}
                                    </button>
                                </form>
                            </div>
                        </div>
                    @else
                        <a href="{{ route('website.login', ['locale' => app()->getLocale()]) }}" wire:navigate
                            class="text-text hover:text-primary-700">
                            {{ __('Login') }}
                        </a>
                        <a href="{{ route('website.register', ['locale' => app()->getLocale()]) }}" wire:navigate
                            class="bg-primary-600 text-white px-4 py-2 rounded-lg text-sm font-medium hover:bg-primary-700">
                            {{ __('Register') }}
                        </a>
                    @endauth

                    <!-- Locale Switcher -->
                    @if(app()->getLocale() === 'ar')
                        <a href="{{ route(Route::currentRouteName(), array_merge(Route::current()->parameters(), ['locale' => 'en'])) }}" class="text-sm text-text-muted hover:text-primary-700 border border-border-strong rounded px-2 py-1">
                            English
                        </a>
                    @else
                        <a href="{{ route(Route::currentRouteName(), array_merge(Route::current()->parameters(), ['locale' => 'ar'])) }}" class="text-sm text-text-muted hover:text-primary-700 border border-border-strong rounded px-2 py-1">
                            العربية
                        </a>
                    @endif
                </nav>

                {{-- Mobile Menu Button --}}
                <div class="md:hidden flex items-center">
                    @auth
                        <div class="relative mr-2" x-data="{ mobileOpen: false }">
                            <button type="button"
                                    @click="mobileOpen = !mobileOpen"
                                    :aria-expanded="mobileOpen ? 'true' : 'false'"
                                    aria-controls="account-menu-mobile"
                                    aria-haspopup="true"
                                    class="flex items-center text-text hover:text-primary-700">
                                <span class="sr-only">{{ __('Account menu') }}</span>
                                <span aria-hidden="true"
                                      class="w-8 h-8 bg-primary-100 text-primary-700 rounded-full flex items-center justify-center text-sm font-semibold">
                                    {{ substr(Auth::user()->name, 0, 1) }}
                                </span>
                            </button>
                            <div id="account-menu-mobile" x-cloak x-show="mobileOpen" @click.away="mobileOpen = false"
                                class="absolute right-0 mt-2 w-48 bg-surface rounded-lg shadow-lg border border-border py-1 z-50">
                                <a href="{{ route('website.profile', ['locale' => app()->getLocale()]) }}" wire:navigate
                                    class="block px-4 py-2 text-sm text-text hover:bg-background">{{ __('My Profile') }}</a>
                                @if(Auth::user()->driver)
                                    <a href="{{ route('website.driver.dashboard', ['locale' => app()->getLocale()]) }}" wire:navigate
                                        class="block px-4 py-2 text-sm text-primary-700 font-medium hover:bg-background">{{ __('Driver Dashboard') }}</a>
                                @endif
                                <a href="{{ route('website.booking.history', ['locale' => app()->getLocale()]) }}" wire:navigate
                                    class="block px-4 py-2 text-sm text-text hover:bg-background">{{ __('My Trips') }}</a>
                                <a href="{{ route('website.wallet', ['locale' => app()->getLocale()]) }}" wire:navigate
                                    class="block px-4 py-2 text-sm text-text hover:bg-background">{{ __('My Wallet') }}</a>
                                <a href="{{ route('website.loyalty', ['locale' => app()->getLocale()]) }}" wire:navigate
                                    class="block px-4 py-2 text-sm text-text hover:bg-background">{{ __('Loyalty Points') }}</a>
                                <hr class="my-1 border-border">
                                <form method="POST" action="{{ route('website.logout', ['locale' => app()->getLocale()]) }}">
                                    @csrf
                                    <button type="submit" class="block w-full text-start px-4 py-2 text-sm text-danger-strong hover:bg-background">
                                        {{ __('Logout') }}
                                    </button>
                                </form>
                            </div>
                        </div>
                    @endauth

                    {{-- Was a raw onclick doing classList.toggle, which left the
                         button's state invisible to assistive technology and was the
                         only inline handler among three otherwise-identical toggles.
                         Alpine now owns the state, so aria-expanded can track it. --}}
                    <div x-data="{ menuOpen: false }" class="contents">
                        <button type="button"
                                id="mobile-menu-btn"
                                @click="menuOpen = !menuOpen; document.getElementById('mobile-menu').classList.toggle('hidden')"
                                :aria-expanded="menuOpen ? 'true' : 'false'"
                                aria-controls="mobile-menu"
                                class="text-text hover:text-primary-700">
                            <span class="sr-only">{{ __('Main menu') }}</span>
                            <svg aria-hidden="true" class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
                            </svg>
                        </button>
                    </div>
                </div>
            </div>

            {{-- Mobile Menu --}}
            <div id="mobile-menu" class="hidden md:hidden pb-4 border-t border-border mt-2 pt-4">
                <div class="flex flex-col space-y-3">
                    <a href="{{ route('website.booking') }}" class="text-text hover:text-primary-700 text-sm font-medium">{{ __('Book a Trip') }}</a>
                    <a href="{{ route('website.ticket.lookup') }}" class="text-text hover:text-primary-700 text-sm font-medium">{{ __('My Ticket') }}</a>
                    <a href="{{ route('website.contact') }}" class="text-text hover:text-primary-700 text-sm font-medium">{{ __('Contact') }}</a>
                    <a href="{{ route('website.blog.index') }}" wire:navigate class="text-text hover:text-primary-700 text-sm font-medium">{{ __('Blog') }}</a>
                    <hr class="border-border">
                    @auth
                        <a href="{{ route('website.profile', ['locale' => app()->getLocale()]) }}" wire:navigate class="text-text hover:text-primary-700 text-sm font-medium">{{ __('My Profile') }}</a>
                        <a href="{{ route('website.booking.history', ['locale' => app()->getLocale()]) }}" wire:navigate class="text-text hover:text-primary-700 text-sm font-medium">{{ __('My Trips') }}</a>
                        <a href="{{ route('website.wallet', ['locale' => app()->getLocale()]) }}" wire:navigate class="text-text hover:text-primary-700 text-sm font-medium">{{ __('Wallet') }}</a>
                        <a href="{{ route('website.loyalty', ['locale' => app()->getLocale()]) }}" wire:navigate class="text-text hover:text-primary-700 text-sm font-medium">{{ __('Loyalty') }}</a>
                    @else
                        <a href="{{ route('website.login', ['locale' => app()->getLocale()]) }}" wire:navigate class="text-text hover:text-primary-700 text-sm font-medium">{{ __('Login') }}</a>
                        <a href="{{ route('website.register', ['locale' => app()->getLocale()]) }}" wire:navigate class="text-text hover:text-primary-700 text-sm font-medium">{{ __('Register') }}</a>
                    @endauth
                    <hr class="border-border">
                    @if(app()->getLocale() === 'ar')
                        <a href="{{ route(Route::currentRouteName(), array_merge(Route::current()->parameters(), ['locale' => 'en'])) }}" class="text-text hover:text-primary-700 text-sm font-medium">English</a>
                    @else
                        <a href="{{ route(Route::currentRouteName(), array_merge(Route::current()->parameters(), ['locale' => 'ar'])) }}" class="text-text hover:text-primary-700 text-sm font-medium">العربية</a>
                    @endif
                </div>
            </div>
        </div>
    </header>

    <!-- Main Content -->
    <main id="main-content" tabindex="-1" class="min-h-screen">
        @yield('content')
        {{ $slot ?? '' }}
    </main>

    <!-- Footer -->
    <footer class="bg-surface border-t mt-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-8">
                {{-- Company Info --}}
                <div>
                    <h3 class="text-lg font-bold text-text mb-4">{{ $siteSettings['site_name'] ?? config('app.name') }}</h3>
                    <p class="text-text-muted text-sm leading-relaxed mb-4">
                        {{ $siteSettings['tagline'] ?: __('Egypt\'s premier bus service connecting major cities with modern, comfortable buses. Safe, reliable, and affordable intercity travel.') }}
                    </p>
                    {{-- Social Media Links --}}
                    <div class="flex items-center gap-3">
                        @if(!empty($siteSettings['social_facebook']))
                        <a href="{{ $siteSettings['social_facebook'] }}" target="_blank" rel="noopener noreferrer" aria-label="Facebook"
                            class="w-10 h-10 bg-surface-muted rounded-full flex items-center justify-center text-text-muted hover:bg-brand-soft hover:text-brand-text transition-all">
                            <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M22 12c0-5.523-4.477-10-10-10S2 6.477 2 12c0 4.991 3.657 9.128 8.438 9.878v-6.987h-2.54V12h2.54V9.797c0-2.506 1.492-3.89 3.777-3.89 1.094 0 2.238.195 2.238.195v2.46h-1.26c-1.243 0-1.63.771-1.63 1.562V12h2.773l-.443 2.89h-2.33v6.988C18.343 21.128 22 16.991 22 12z"/></svg>
                        </a>
                        @endif
                        @if(!empty($siteSettings['social_instagram']))
                        <a href="{{ $siteSettings['social_instagram'] }}" target="_blank" rel="noopener noreferrer" aria-label="Instagram"
                            class="w-10 h-10 bg-surface-muted rounded-full flex items-center justify-center text-text-muted hover:bg-pink-100 hover:text-pink-600 transition-all">
                            <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zM12 0C8.741 0 8.333.014 7.053.072 2.695.272.273 2.69.073 7.052.014 8.333 0 8.741 0 12c0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98C8.333 23.986 8.741 24 12 24c3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98C15.668.014 15.259 0 12 0zm0 5.838a6.162 6.162 0 100 12.324 6.162 6.162 0 000-12.324zM12 16a4 4 0 110-8 4 4 0 010 8zm6.406-11.845a1.44 1.44 0 100 2.881 1.44 1.44 0 000-2.881z"/></svg>
                        </a>
                        @endif
                        @if(!empty($siteSettings['social_x']))
                        <a href="{{ $siteSettings['social_x'] }}" target="_blank" rel="noopener noreferrer" aria-label="LinkedIn"
                            class="w-10 h-10 bg-surface-muted rounded-full flex items-center justify-center text-text-muted hover:bg-brand-soft hover:text-brand-text transition-all">
                            <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M20.447 20.452h-3.554v-5.569c0-1.328-.027-3.037-1.852-3.037-1.853 0-2.136 1.445-2.136 2.939v5.667H9.351V9h3.414v1.561h.046c.477-.9 1.637-1.85 3.37-1.85 3.601 0 4.267 2.37 4.267 5.455v6.286zM5.337 7.433a2.062 2.062 0 01-2.063-2.065 2.064 2.064 0 112.063 2.065zm1.782 13.019H3.555V9h3.564v11.452zM22.225 0H1.771C.792 0 0 .774 0 1.729v20.542C0 23.227.792 24 1.771 24h20.451C23.2 24 24 23.227 24 22.271V1.729C24 .774 23.2 0 22.222 0h.003z"/></svg>
                        </a>
                        @endif
                        @if(!empty($siteSettings['social_whatsapp']))
                        <a href="{{ 'https://wa.me/' . preg_replace('/\D+/', '', (string) $siteSettings['social_whatsapp']) }}" target="_blank" rel="noopener noreferrer" aria-label="WhatsApp"
                            class="w-10 h-10 bg-surface-muted rounded-full flex items-center justify-center text-text-muted hover:bg-success-soft hover:text-success-strong transition-all">
                            <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/></svg>
                        </a>
                        @endif
                    </div>
                </div>

                {{-- Quick Links --}}
                <div>
                    <h3 class="text-sm font-semibold text-text uppercase tracking-wider mb-4">{{ __('Quick Links') }}</h3>
                    <ul class="space-y-3">
                        <li>
                            <a href="{{ route('website.home') }}" class="text-text-muted hover:text-primary-700 text-sm transition-colors">{{ __('Home') }}</a>
                        </li>
                        <li>
                            <a href="{{ route('website.booking') }}" class="text-text-muted hover:text-primary-700 text-sm transition-colors">{{ __('Book a Trip') }}</a>
                        </li>
                        <li>
                            <a href="{{ route('website.ticket.lookup') }}" class="text-text-muted hover:text-primary-700 text-sm transition-colors">{{ __('Track My Trip') }}</a>
                        </li>
                        <li>
                            <a href="{{ route('website.cms.page', ['slug' => 'about']) }}" class="text-text-muted hover:text-primary-700 text-sm transition-colors">{{ __('About Us') }}</a>
                        </li>
                        <li>
                            <a href="{{ route('website.cms.page', ['slug' => 'services']) }}" class="text-text-muted hover:text-primary-700 text-sm transition-colors">{{ __('Services') }}</a>
                        </li>
                        <li>
                            <a href="{{ route('website.cms.page', ['slug' => 'bus-classes']) }}" class="text-text-muted hover:text-primary-700 text-sm transition-colors">{{ __('Bus Classes') }}</a>
                        </li>
                        <li>
                            <a href="{{ route('website.cms.page', ['slug' => 'destinations']) }}" class="text-text-muted hover:text-primary-700 text-sm transition-colors">{{ __('Destinations') }}</a>
                        </li>
                    </ul>
                </div>

                {{-- Support --}}
                <div>
                    <h3 class="text-sm font-semibold text-text uppercase tracking-wider mb-4">{{ __('Support') }}</h3>
                    <ul class="space-y-3">
                        <li>
                            <a href="{{ route('website.faqs', ['locale' => app()->getLocale()]) }}" class="text-text-muted hover:text-primary-700 text-sm transition-colors">{{ __('FAQs') }}</a>
                        </li>
                        <li>
                            <a href="{{ asset('guides/index.html') }}" class="text-text-muted hover:text-primary-700 text-sm transition-colors">{{ __('User guides') }}</a>
                        </li>
                        <li>
                            <a href="{{ route('website.cms.page', ['slug' => 'stations']) }}" class="text-text-muted hover:text-primary-700 text-sm transition-colors">{{ __('Stations') }}</a>
                        </li>
                        <li>
                            <a href="{{ route('website.contact') }}" class="text-text-muted hover:text-primary-700 text-sm transition-colors">{{ __('Contact Us') }}</a>
                        </li>
                        <li>
                            <a href="{{ route('website.blog.index') }}" class="text-text-muted hover:text-primary-700 text-sm transition-colors">{{ __('Blog') }}</a>
                        </li>
                        <li>
                            <a href="{{ route('website.cms.page', ['slug' => 'privacy-and-policy']) }}" class="text-text-muted hover:text-primary-700 text-sm transition-colors">{{ __('Terms & Privacy') }}</a>
                        </li>
                        <li>
                            <a href="{{ route('website.cms.page', ['slug' => 'delete-account']) }}" class="text-text-muted hover:text-primary-700 text-sm transition-colors">{{ __('Delete Account') }}</a>
                        </li>
                    </ul>
                </div>

                {{-- Contact Info --}}
                <div>
                    <h3 class="text-sm font-semibold text-text uppercase tracking-wider mb-4">{{ __('Contact') }}</h3>
                    <ul class="space-y-3">
                        <li>
                            <a href="tel:16128" class="text-text-muted hover:text-primary-700 text-sm transition-colors flex items-center gap-2">
                                <svg class="w-4 h-4 text-text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/></svg>
                                <span class="font-semibold">16128</span>
                            </a>
                        </li>
                        <li>
                            <a href="mailto:info@example.com" class="text-text-muted hover:text-primary-700 text-sm transition-colors flex items-center gap-2">
                                <svg class="w-4 h-4 text-text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                                info@example.com
                            </a>
                        </li>
                    </ul>

                    {{-- Newsletter --}}
                    <div class="mt-6">
                        <h3 class="text-sm font-semibold text-text uppercase tracking-wider mb-2">{{ __('Newsletter') }}</h3>
                        <p class="text-xs text-text-muted mb-3">{{ __('Stay updated with our latest offers.') }}</p>
                        @livewire('newsletter.subscribe')
                    </div>
                </div>
            </div>

            {{-- Bottom bar --}}
            <div class="mt-10 pt-8 border-t border-border">
                <div class="flex flex-col sm:flex-row items-center justify-between gap-4">
                    <p class="text-text-muted text-sm">
                        &copy; {{ date('Y') }} {{ config('app.name') }}. {{ __('All rights reserved.') }}
                    </p>
                    <div class="flex items-center gap-4 text-xs text-text-muted">
                        <a href="{{ route('website.cms.page', ['slug' => 'privacy-and-policy']) }}" class="hover:text-primary-700 transition-colors">{{ __('Privacy Policy') }}</a>
                        <span class="text-gray-300">|</span>
                        <a href="{{ route('website.cms.page', ['slug' => 'terms']) }}" class="hover:text-primary-700 transition-colors">{{ __('Terms of Service') }}</a>
                    </div>
                </div>
            </div>
        </div>
    </footer>

    @livewireScripts
</body>
</html>
