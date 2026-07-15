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
@endsection
