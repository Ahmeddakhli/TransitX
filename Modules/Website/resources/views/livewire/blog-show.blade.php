<div class="min-h-screen bg-gray-50">
    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-8 sm:py-12">
        {{-- Back link --}}
        <a href="{{ route('website.blog.index', ['locale' => app()->getLocale()]) }}" wire:navigate
            class="inline-flex items-center gap-2 text-gray-500 hover:text-primary-600 transition-colors mb-8">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
            {{ __('Back to Blog') }}
        </a>

        <article class="bg-white rounded-2xl shadow-lg overflow-hidden">
            {{-- Cover image --}}
            @if($post->cover_path)
                <div class="aspect-w-16 aspect-h-9 bg-gray-200">
                    <img src="{{ asset($post->cover_path) }}" alt="{{ $title }}"
                        class="w-full h-72 sm:h-96 object-cover">
                </div>
            @else
                <div class="h-48 sm:h-64 bg-gradient-to-br from-primary-100 via-primary-50 to-orange-50 flex items-center justify-center">
                    <svg class="w-24 h-24 text-primary-200" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1" d="M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z"/></svg>
                </div>
            @endif

            {{-- Content --}}
            <div class="p-6 sm:p-10">
                @if($post->published_at)
                    <div class="flex items-center gap-2 text-sm text-gray-400 mb-4">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                        <span>{{ $post->published_at->translatedFormat('d F Y') }}</span>
                    </div>
                @endif

                <h1 class="text-3xl sm:text-4xl font-bold text-gray-900 mb-6">{{ $title }}</h1>

                <div class="prose prose-gray max-w-none prose-lg prose-headings:text-gray-900 prose-a:text-primary-600">
                    {!! $body !!}
                </div>
            </div>
        </article>

        {{-- Related Posts --}}
        @if(count($relatedPosts) > 0)
            <section class="mt-16">
                <h2 class="text-2xl font-bold text-gray-900 mb-8">{{ __('Related Posts') }}</h2>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-6">
                    @foreach($relatedPosts as $related)
                        <a href="{{ route('website.blog.show', ['slug' => $related->slug, 'locale' => app()->getLocale()]) }}" wire:navigate
                            class="group bg-white rounded-xl overflow-hidden shadow-sm hover:shadow-md transition-all duration-200">
                            @if($related->cover_path)
                                <div class="h-36 bg-gray-200 overflow-hidden">
                                    <img src="{{ asset($related->cover_path) }}" alt="{{ app()->getLocale() === 'ar' && $related->title_ar ? $related->title_ar : $related->title }}"
                                        class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300">
                                </div>
                            @else
                                <div class="h-36 bg-gradient-to-br from-primary-50 to-primary-100 flex items-center justify-center">
                                    <svg class="w-10 h-10 text-primary-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z"/></svg>
                                </div>
                            @endif
                            <div class="p-4">
                                <h3 class="text-sm font-bold text-gray-900 group-hover:text-primary-600 transition-colors line-clamp-2">
                                    {{ app()->getLocale() === 'ar' && $related->title_ar ? $related->title_ar : $related->title }}
                                </h3>
                            </div>
                        </a>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- Share / CTA --}}
        <div class="mt-12 text-center bg-primary-50 rounded-2xl p-8 sm:p-12">
            <h2 class="text-2xl font-bold text-gray-900 mb-4">{{ __('Ready to Book Your Trip?') }}</h2>
            <p class="text-gray-600 mb-6">{{ __('Experience comfortable and safe travel across Egypt with') }} {{ config('app.name') }}.</p>
            <a href="{{ route('website.booking', ['locale' => app()->getLocale()]) }}"
                class="inline-flex items-center gap-2 px-8 py-4 bg-primary-600 text-white rounded-xl font-bold hover:bg-primary-700 transition-all shadow-lg">
                {{ __('Book Now') }}
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6"/></svg>
            </a>
        </div>
    </div>
</div>
