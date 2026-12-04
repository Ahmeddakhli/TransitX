<x-filament-panels::page>
    <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
        <section class="rounded-xl bg-surface p-5 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            <div class="mb-4 flex items-center justify-between gap-3">
                <h2 class="text-base font-semibold text-gray-950 dark:text-white">{{ __('Support queue') }}</h2>
                <select wire:model.live="statusFilter" aria-label="{{ __('Filter support cases') }}"
                    class="rounded-lg border border-border-strong bg-surface px-3 py-2 text-sm dark:bg-gray-800 dark:text-white">
                    <option value="">{{ __('All statuses') }}</option>
                    @foreach(['open', 'triaged', 'awaiting_operator', 'awaiting_passenger', 'escalated', 'resolved', 'closed', 'disputed'] as $status)
                        <option value="{{ $status }}">{{ __(ucwords(str_replace('_', ' ', $status))) }}</option>
                    @endforeach
                </select>
            </div>

            @if($cases->isEmpty())
                <p class="rounded-lg bg-surface-muted p-5 text-sm text-text-muted">{{ __('No support cases match this filter.') }}</p>
            @else
                <div class="space-y-2">
                    @foreach($cases as $case)
                        <button type="button" wire:click="selectCase('{{ $case->id }}')"
                            class="block w-full rounded-lg border px-4 py-3 text-left transition-colors {{ $selectedCase?->id === $case->id ? 'border-primary-500 bg-primary-50 dark:bg-primary-950/30' : 'border-border bg-surface hover:bg-surface-muted dark:border-white/10' }}">
                            <div class="flex items-start justify-between gap-2">
                                <span class="font-semibold text-sm text-gray-950 dark:text-white">{{ $case->subject }}</span>
                                <span class="shrink-0 rounded-full bg-warning-soft px-2 py-1 text-xs text-warning-strong">{{ __(ucwords(str_replace('_', ' ', $case->status))) }}</span>
                            </div>
                            <p class="mt-1 text-xs text-text-muted">
                                {{ $case->booking?->reference_number }} · {{ __(match ($case->category) { 'trip_cancellation' => 'Trip cancellation', 'operator_no_show' => 'Operator no show', 'ticket_qr' => 'Ticket QR', default => ucfirst($case->category) }) }}
                            </p>
                            <p class="mt-1 text-xs text-text-muted">
                                {{ __('Passenger') }}: {{ $case->openedBy?->name ?? __('Unknown') }}
                                · {{ $case->created_at?->translatedFormat('d M Y, H:i') }}
                            </p>
                        </button>
                    @endforeach
                </div>
            @endif
        </section>

        <section class="space-y-5 xl:col-span-2">
            @if($notice)
                <div role="status" class="rounded-lg bg-success-soft px-4 py-3 text-sm text-success-strong">{{ $notice }}</div>
            @endif

            @if($selectedCase)
                <div class="rounded-xl bg-surface p-5 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                    <div class="flex flex-wrap items-start justify-between gap-3 border-b border-border pb-4 dark:border-white/10">
                        <div>
                            <p class="text-xs text-text-muted">{{ __('Booking') }} {{ $selectedCase->booking?->reference_number }}</p>
                            <h2 class="mt-1 text-lg font-semibold text-gray-950 dark:text-white">{{ $selectedCase->subject }}</h2>
                            <p class="mt-1 text-sm text-text-muted">{{ __('Opened by') }} {{ $selectedCase->openedBy?->name }}</p>
                        </div>
                        <span class="rounded-full bg-warning-soft px-3 py-1 text-xs font-medium text-warning-strong">
                            {{ __(ucwords(str_replace('_', ' ', $selectedCase->status))) }}
                        </span>
                    </div>

                    <div class="mt-4 space-y-3">
                        @foreach($selectedCase->messages as $caseMessage)
                            <div wire:key="operator-support-message-{{ $caseMessage->id }}"
                                class="rounded-lg p-4 {{ $caseMessage->audience === 'internal' ? 'border border-dashed border-warning-500 bg-warning-50 dark:bg-warning-950/20' : 'bg-surface-muted' }}">
                                <div class="mb-1 flex flex-wrap items-center justify-between gap-2 text-xs text-text-muted">
                                    <span>{{ $caseMessage->author?->name ?? __('System') }} · {{ $caseMessage->audience === 'internal' ? __('Internal note') : __('Passenger visible') }}</span>
                                    <span>{{ $caseMessage->created_at?->translatedFormat('d M Y, H:i') }}</span>
                                </div>
                                <p class="whitespace-pre-line text-sm text-gray-950 dark:text-white">{{ $caseMessage->body }}</p>
                            </div>
                        @endforeach
                    </div>

                    @if($selectedCase->status !== 'closed')
                        <form wire:submit="sendReply" class="mt-5 space-y-3 border-t border-border pt-5 dark:border-white/10">
                            <h3 class="font-semibold text-sm text-gray-950 dark:text-white">{{ __('Reply or internal note') }}</h3>
                            <div class="flex flex-wrap gap-3">
                                <label class="inline-flex items-center gap-2 text-sm text-text">
                                    <input type="radio" wire:model="replyAudience" value="operator">
                                    {{ __('Visible to passenger') }}
                                </label>
                                <label class="inline-flex items-center gap-2 text-sm text-text">
                                    <input type="radio" wire:model="replyAudience" value="internal">
                                    {{ __('Internal note') }}
                                </label>
                            </div>
                            <textarea wire:model="replyBody" rows="3" maxlength="5000"
                                class="w-full rounded-lg border border-border-strong bg-surface px-3 py-2 text-sm dark:bg-gray-800 dark:text-white"
                                placeholder="{{ __('Write a reply...') }}"></textarea>
                            @error('replyBody') <p class="text-sm text-danger-600">{{ $message }}</p> @enderror
                            <button type="submit" wire:loading.attr="disabled" wire:target="sendReply"
                                class="inline-flex min-h-[44px] items-center rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white hover:bg-primary-500 disabled:opacity-50">
                                {{ __('Send reply') }}
                            </button>
                        </form>
                    @endif
                </div>

                <div class="grid grid-cols-1 gap-5 lg:grid-cols-2">
                    <form wire:submit="updateCaseStatus" class="rounded-xl bg-surface p-5 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10 space-y-3">
                        <h3 class="font-semibold text-sm text-gray-950 dark:text-white">{{ __('Update case status') }}</h3>
                        <select wire:model="nextStatus" class="w-full rounded-lg border border-border-strong bg-surface px-3 py-2 text-sm dark:bg-gray-800 dark:text-white">
                            <option value="">{{ __('Choose next status') }}</option>
                            @foreach(['triaged', 'awaiting_operator', 'awaiting_passenger', 'escalated', 'resolved', 'closed', 'disputed'] as $status)
                                <option value="{{ $status }}">{{ __(ucwords(str_replace('_', ' ', $status))) }}</option>
                            @endforeach
                        </select>
                        @error('nextStatus') <p class="text-sm text-danger-600">{{ $message }}</p> @enderror
                        <textarea wire:model="transitionReason" rows="2" maxlength="1000"
                            class="w-full rounded-lg border border-border-strong bg-surface px-3 py-2 text-sm dark:bg-gray-800 dark:text-white"
                            placeholder="{{ __('Reason for this status change') }}"></textarea>
                        @error('transitionReason') <p class="text-sm text-danger-600">{{ $message }}</p> @enderror
                        <button type="submit" wire:loading.attr="disabled" wire:target="updateCaseStatus"
                            class="inline-flex min-h-[44px] items-center rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white hover:bg-primary-500 disabled:opacity-50">
                            {{ __('Save status') }}
                        </button>
                    </form>

                    <form wire:submit="updateAssignment" class="rounded-xl bg-surface p-5 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10 space-y-3">
                        <h3 class="font-semibold text-sm text-gray-950 dark:text-white">{{ __('Assign case') }}</h3>
                        <select wire:model="assignedToUserId" class="w-full rounded-lg border border-border-strong bg-surface px-3 py-2 text-sm dark:bg-gray-800 dark:text-white">
                            <option value="">{{ __('Unassigned') }}</option>
                            @foreach($staffOptions as $staffId => $staffName)
                                <option value="{{ $staffId }}">{{ $staffName }}</option>
                            @endforeach
                        </select>
                        <textarea wire:model="assignmentReason" rows="2" maxlength="1000"
                            class="w-full rounded-lg border border-border-strong bg-surface px-3 py-2 text-sm dark:bg-gray-800 dark:text-white"
                            placeholder="{{ __('Reason for assignment change') }}"></textarea>
                        @error('assignmentReason') <p class="text-sm text-danger-600">{{ $message }}</p> @enderror
                        <button type="submit" wire:loading.attr="disabled" wire:target="updateAssignment"
                            class="inline-flex min-h-[44px] items-center rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white hover:bg-primary-500 disabled:opacity-50">
                            {{ __('Save assignment') }}
                        </button>
                        <p class="text-xs text-text-muted">{{ __('Assigned to') }}: {{ $selectedCase->assignedTo?->name ?? __('Unassigned') }}</p>
                    </form>
                </div>

                <div class="rounded-xl bg-surface p-5 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                    <h3 class="mb-3 font-semibold text-sm text-gray-950 dark:text-white">{{ __('Case history') }}</h3>
                    <div class="space-y-2 text-sm">
                        @foreach($selectedCase->statusLogs as $log)
                            <div class="border-l-2 border-border pl-3">
                                <p class="font-medium text-gray-950 dark:text-white">{{ $log->previous_status ?? __('Created') }} → {{ $log->new_status }}</p>
                                <p class="text-xs text-text-muted">{{ $log->reason }} · {{ $log->created_at?->translatedFormat('d M Y, H:i') }}</p>
                            </div>
                        @endforeach
                        @foreach($selectedCase->assignmentLogs as $log)
                            <div class="border-l-2 border-border pl-3">
                                <p class="font-medium text-gray-950 dark:text-white">{{ __('Assignment') }}: {{ $log->previous_assignee_user_id ?? __('Unassigned') }} → {{ $log->assigned_to_user_id ?? __('Unassigned') }}</p>
                                <p class="text-xs text-text-muted">{{ $log->reason }} · {{ $log->created_at?->translatedFormat('d M Y, H:i') }}</p>
                            </div>
                        @endforeach
                    </div>
                </div>
            @else
                <div class="rounded-xl bg-surface p-10 text-center shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                    <x-filament::icon icon="heroicon-o-chat-bubble-left-right" class="mx-auto h-10 w-10 text-text-muted" />
                    <h2 class="mt-3 font-semibold text-gray-950 dark:text-white">{{ __('No support case selected') }}</h2>
                </div>
            @endif
        </section>
    </div>
</x-filament-panels::page>
