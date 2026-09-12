<div class="min-h-screen bg-background">
    <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 py-8">

        <div class="flex flex-wrap items-center justify-between gap-3 mb-6">
            <div>
                <h1 class="text-2xl font-bold text-text">{{ __('Notifications') }}</h1>
                <p class="text-sm text-text-muted mt-1">
                    @if($this->unreadCount > 0)
                        {{ trans_choice(':count unread notification|:count unread notifications', $this->unreadCount, ['count' => $this->unreadCount]) }}
                    @else
                        {{ __('You are all caught up.') }}
                    @endif
                </p>
            </div>

            <div class="flex flex-wrap gap-2">
                <button type="button" wire:click="toggleUnreadOnly"
                        class="inline-flex items-center rounded-lg border border-border-strong px-4 py-2 text-sm font-medium text-text hover:bg-surface-muted">
                    {{ $unreadOnly ? __('Show all') : __('Show unread only') }}
                </button>

                @if($this->unreadCount > 0)
                    <button type="button" wire:click="markAllAsRead"
                            class="inline-flex items-center rounded-lg bg-brand px-4 py-2 text-sm font-medium text-white hover:bg-brand-hover">
                        {{ __('Mark all as read') }}
                    </button>
                @endif
            </div>
        </div>

        @forelse($rows as $row)
            @php
                $data = $row->data;
                $priority = \Modules\Notifications\Enums\NotificationPriority::tryFrom($row->priority ?? 'normal')
                    ?? \Modules\Notifications\Enums\NotificationPriority::Normal;
                $isUnread = $row->read_at === null;
            @endphp

            <article @class([
                'rounded-lg border p-4 mb-3 transition-colors',
                'bg-surface' => ! $isUnread,
                // Unread is carried by weight and a start-edge marker, not by
                // colour alone — WCAG 1.4.1.
                'bg-brand-soft border-s-4' => $isUnread,
                'border-border' => ! $isUnread,
                'border-border-strong' => $isUnread,
            ])>
                <div class="flex items-start gap-3">
                    <span @class([
                        'mt-1 inline-flex h-2.5 w-2.5 shrink-0 rounded-full',
                        'bg-danger' => $priority === \Modules\Notifications\Enums\NotificationPriority::Critical,
                        'bg-warning' => $priority === \Modules\Notifications\Enums\NotificationPriority::High,
                        'bg-brand' => $priority === \Modules\Notifications\Enums\NotificationPriority::Normal,
                        'bg-border-strong' => $priority === \Modules\Notifications\Enums\NotificationPriority::Low,
                    ])
                          aria-hidden="true"></span>

                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-baseline justify-between gap-2">
                            <h2 @class(['text-sm text-text', 'font-semibold' => $isUnread, 'font-medium' => ! $isUnread])>
                                {{ $data['title'] ?? __('Notification') }}
                            </h2>
                            <time class="text-xs text-text-muted" datetime="{{ $row->created_at->toIso8601String() }}">
                                {{ $row->created_at->diffForHumans() }}
                            </time>
                        </div>

                        <p class="mt-1 text-sm text-text-muted">{{ $data['body'] ?? '' }}</p>

                        <div class="mt-3 flex flex-wrap items-center gap-3">
                            @if(! empty($data['action_url']))
                                <a href="{{ $data['action_url'] }}" wire:navigate
                                   class="inline-flex items-center text-sm font-medium text-primary-700 hover:underline">
                                    {{ $data['action_label'] ?? __('View') }}
                                </a>
                            @endif

                            @if($isUnread)
                                <button type="button" wire:click="markAsRead('{{ $row->id }}')"
                                        class="inline-flex items-center text-sm text-text-muted hover:text-text">
                                    {{ __('Mark as read') }}
                                </button>
                            @endif

                            <span class="sr-only">{{ $priority->label() }}</span>
                        </div>
                    </div>
                </div>
            </article>
        @empty
            <div class="rounded-lg border border-border bg-surface p-10 text-center">
                <p class="text-text-muted">
                    {{ $unreadOnly ? __('No unread notifications.') : __('You have no notifications yet.') }}
                </p>
            </div>
        @endforelse

        <div class="mt-6">
            {{ $rows->links() }}
        </div>
    </div>
</div>
