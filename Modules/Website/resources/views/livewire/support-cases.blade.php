<div class="max-w-4xl mx-auto py-8">
    <div class="mb-6">
        <h1 class="text-2xl font-bold text-text mb-2">{{ __('Support cases') }}</h1>
        <p class="text-sm text-text-muted">
            {{ __('Support for booking :reference', ['reference' => $booking->reference_number]) }}
        </p>
    </div>

    @if($message)
        <div role="status" class="bg-success-soft border border-success-soft text-success-strong px-4 py-3 rounded-lg mb-4 text-sm">{{ $message }}</div>
    @endif
    @if($error)
        <div role="alert" class="bg-danger-soft border border-danger-soft text-danger-strong px-4 py-3 rounded-lg mb-4 text-sm">{{ $error }}</div>
    @endif

    <section class="bg-surface rounded-lg shadow-md p-6 mb-8">
        <h2 class="text-lg font-semibold text-text mb-4">{{ __('Create a support case') }}</h2>
        <form wire:submit="openCase" class="space-y-4">
            <div>
                <label for="support-category" class="block text-sm font-medium text-text mb-1">{{ __('Category') }}</label>
                <select id="support-category" wire:model="category" class="w-full rounded-lg border border-border bg-surface px-3 py-2 min-h-[44px]">
                    <option value="trip_cancellation">{{ __('Trip cancellation') }}</option>
                    <option value="operator_no_show">{{ __('Operator no show') }}</option>
                    <option value="overbooking">{{ __('Overbooking') }}</option>
                    <option value="ticket_qr">{{ __('Ticket QR') }}</option>
                    <option value="payment">{{ __('Payment') }}</option>
                    <option value="refund">{{ __('Refund') }}</option>
                    <option value="accessibility">{{ __('Accessibility') }}</option>
                    <option value="safety">{{ __('Safety') }}</option>
                    <option value="other">{{ __('Other') }}</option>
                </select>
                @error('category') <p class="mt-1 text-sm text-danger-strong">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="support-subject" class="block text-sm font-medium text-text mb-1">{{ __('Subject') }}</label>
                <input id="support-subject" type="text" wire:model="subject" maxlength="180"
                    class="w-full rounded-lg border border-border bg-surface px-3 py-2 min-h-[44px]">
                @error('subject') <p class="mt-1 text-sm text-danger-strong">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="support-description" class="block text-sm font-medium text-text mb-1">{{ __('Describe your issue') }}</label>
                <textarea id="support-description" wire:model="description" rows="4" maxlength="5000"
                    class="w-full rounded-lg border border-border bg-surface px-3 py-2"></textarea>
                @error('description') <p class="mt-1 text-sm text-danger-strong">{{ $message }}</p> @enderror
            </div>

            <button type="submit" wire:loading.attr="disabled" wire:target="openCase"
                class="inline-flex items-center justify-center px-5 py-2 min-h-[44px] bg-primary-600 text-white font-semibold rounded-lg hover:bg-primary-700 disabled:opacity-50">
                {{ __('Open support case') }}
            </button>
        </form>
    </section>

    <section>
        <h2 class="text-lg font-semibold text-text mb-4">{{ __('Your support requests') }}</h2>
        @if($cases->isEmpty())
            <div class="bg-surface rounded-lg p-6 text-sm text-text-muted">{{ __('No support requests yet.') }}</div>
        @else
            <div class="space-y-4">
                @foreach($cases as $case)
                    <article wire:key="support-case-{{ $case->id }}" class="bg-surface rounded-lg shadow-md p-6">
                        <div class="flex flex-wrap items-start justify-between gap-3 mb-3">
                            <div>
                                <p class="text-xs text-text-muted">{{ __(ucwords(str_replace('_', ' ', $case->category))) }}</p>
                                <h3 class="font-semibold text-text">{{ $case->subject }}</h3>
                                <p class="text-xs text-text-muted">{{ $case->created_at?->translatedFormat('d M Y, H:i') }}</p>
                            </div>
                            <span class="px-3 py-1 rounded-full text-xs font-medium bg-warning-soft text-warning-strong">
                                {{ __(ucwords(str_replace('_', ' ', $case->status))) }}
                            </span>
                        </div>

                        <div class="space-y-3 border-t border-border pt-4">
                            @foreach($case->messages as $caseMessage)
                                <div wire:key="support-message-{{ $caseMessage->id }}" class="rounded-lg bg-surface-muted p-3">
                                    <p class="text-xs text-text-muted mb-1">
                                        {{ $caseMessage->audience === 'passenger' ? __('You') : __('Operator support') }}
                                        · {{ $caseMessage->created_at?->translatedFormat('d M Y, H:i') }}
                                    </p>
                                    <p class="text-sm text-text whitespace-pre-line">{{ $caseMessage->body }}</p>
                                </div>
                            @endforeach
                        </div>

                        @if($case->status !== 'closed')
                            <form wire:submit="addReply('{{ $case->id }}')" class="mt-4 pt-4 border-t border-border space-y-2">
                                <label for="reply-{{ $case->id }}" class="block text-sm font-medium text-text">{{ __('Reply') }}</label>
                                <textarea id="reply-{{ $case->id }}" wire:model="replyBody" rows="2" maxlength="5000"
                                    class="w-full rounded-lg border border-border bg-surface px-3 py-2"></textarea>
                                @error('replyBody') <p class="text-sm text-danger-strong">{{ $message }}</p> @enderror
                                <button type="submit" wire:loading.attr="disabled" wire:target="addReply"
                                    class="inline-flex items-center justify-center px-4 py-2 min-h-[44px] bg-primary-600 text-white text-sm font-semibold rounded-lg hover:bg-primary-700 disabled:opacity-50">
                                    {{ __('Send reply') }}
                                </button>
                            </form>
                        @else
                            <p class="mt-4 pt-4 border-t border-border text-sm text-text-muted">{{ __('This support case is closed.') }}</p>
                        @endif
                    </article>
                @endforeach
            </div>
        @endif
    </section>
</div>
