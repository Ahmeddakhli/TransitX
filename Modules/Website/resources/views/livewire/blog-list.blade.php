<div class="min-h-screen bg-gray-50">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 sm:py-12">
        {{-- Header --}}
        <div class="text-center mb-12">
            <h1 class="text-3xl sm:text-4xl font-bold text-gray-900">{{ __('Our Blog') }}</h1>
            <p class="mt-4 text-lg text-gray-600 max-w-2xl mx-auto">{{ __('Tips, guides, and news about bus travel in Egypt.') }}</p>
        </div>

        {{-- Search --}}
        <div class="max-w-md mx-auto mb-10">
            <div class="relative">
                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                </div>
                <input type="text" wire:model.live.debounce.300ms="search" placeholder="{{ __('Search posts...') }}"
                    class="block w-full pl-10 pr-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-primary-500 focus:border-primary-500 text-gray-900 bg-white shadow-sm">
            </div>
        </div>

        {{-- Posts Grid --}}
        @if(count($posts) > 0)
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-8">
                @foreach($posts as $post)
                    <article class="bg-white rounded-2xl overflow-hidden shadow-md hover:shadow-xl transition-all duration-300 group">
                        @if($post->cover_path)
                            <div class="aspect-w-16 aspect-h-9 bg-gray-200 overflow-hidden">
                                <img src="{{ asset($post->cover_path) }}" alt="{{ app()->getLocale() === 'ar' && $post->title_ar ? $post->title_ar : $post->title }}"
                                    class="w-full h-48 object-cover group-hover:scale-105 transition-transform duration-300">
                            </div>
                        @else
                            <div class="h-48 bg-gradient-to-br from-primary-100 to-primary-50 flex items-center justify-center">
                                <svg class="w-16 h-16 text-primary-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z"/></svg>
                            </div>
                        @endif
                        <div class="p-6">
                            @if($post->published_at)
                                <div class="text-xs text-gray-400 mb-2">{{ $post->published_at->translatedFormat('d M Y') }}</div>
                            @endif
                            <h2 class="text-lg font-bold text-gray-900 mb-2 group-hover:text-primary-600 transition-colors line-clamp-2">
                                {{ app()->getLocale() === 'ar' && $post->title_ar ? $post->title_ar : $post->title }}
                            </h2>
                            @if($post->excerpt)
                                <p class="text-gray-600 text-sm leading-relaxed line-clamp-3">{{ $post->excerpt }}</p>
                            @endif
                            <a href="{{ route('website.blog.show', ['slug' => $post->slug, 'locale' => app()->getLocale()]) }}" wire:navigate
                                class="mt-4 inline-flex items-center gap-1 text-primary-600 font-semibold text-sm hover:text-primary-700 transition-colors">
                                {{ __('Read More') }}
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                            </a>
                        </div>
                    </article>
                @endforeach
            </div>

            {{-- Pagination --}}
            <div class="mt-12">
                {{ $posts->links() }}
            </div>
        @else
            <div class="text-center py-20">
                <svg class="w-20 h-20 mx-auto mb-6 text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z"/></svg>
                <h3 class="text-xl font-bold text-gray-900 mb-2">{{ __('No posts found') }}</h3>
                <p class="text-gray-500">{{ __('Check back later for new blog posts.') }}</p>
            </div>
        @endif
    </div>
</div>
