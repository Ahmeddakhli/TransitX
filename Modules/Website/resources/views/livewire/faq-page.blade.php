<div class="max-w-3xl mx-auto px-4 py-12">
    <h1 class="text-3xl font-bold text-text mb-2">{{ __('Frequently Asked Questions') }}</h1>
    <p class="text-text-muted mb-8">{{ __('Answers to the questions we are asked most often.') }}</p>

    @forelse($faqs as $faq)
        {{-- <details> gives a working accordion with no JavaScript, so it still
             behaves correctly if scripts fail to load. --}}
        <details class="group border-b border-border py-4">
            <summary class="flex items-center justify-between cursor-pointer list-none">
                <span class="font-medium text-text">{{ $faq->localisedQuestion() }}</span>
                <svg class="w-5 h-5 text-text-muted transition-transform group-open:rotate-180" fill="none"
                     stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                </svg>
            </summary>
            <div class="mt-3 text-text-muted text-sm leading-relaxed whitespace-pre-line">{{ $faq->localisedAnswer() }}</div>
        </details>
    @empty
        <p class="text-text-muted">{{ __('No questions have been published yet.') }}</p>
    @endforelse
</div>
