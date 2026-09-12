<?php

declare(strict_types=1);

namespace Modules\Notifications\Livewire;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Notifications\Enums\NotificationPriority;

/**
 * The in-app notification centre.
 *
 * There was nowhere to read a notification before this: no `notifications`
 * table and no `database` channel, so a push that failed — and all of them did
 * — left no trace anywhere. A passenger who missed it had no way to find out
 * what they had missed.
 *
 * Paginated rather than listing everything. The table grows with every booking
 * in the system, and a user with three years of history should not ship three
 * years of rows to render a bell icon.
 */
#[Layout('website::layouts.public')]
class NotificationCentre extends Component
{
    use WithPagination;

    /** Show only unread. */
    public bool $unreadOnly = false;

    public function mount(): void
    {
        abort_unless(Auth::check(), 403);
    }

    /**
     * Mark one notification read.
     *
     * Scoped to the signed-in user's own notifications: passing somebody
     * else's id must not mark theirs read, and must not reveal that it exists.
     */
    public function markAsRead(string $id): void
    {
        Auth::user()?->notifications()
            ->whereKey($id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }

    public function markAllAsRead(): void
    {
        Auth::user()?->unreadNotifications->markAsRead();
    }

    public function toggleUnreadOnly(): void
    {
        $this->unreadOnly = ! $this->unreadOnly;
        $this->resetPage();
    }

    public function getUnreadCountProperty(): int
    {
        return Auth::user()?->unreadNotifications()->count() ?? 0;
    }

    /**
     * @return LengthAwarePaginator<int, \Illuminate\Notifications\DatabaseNotification>
     */
    public function notifications(): LengthAwarePaginator
    {
        // mount() aborts for a guest, so by here there is always a user; the
        // explicit abort keeps that true for PHPStan as well as at runtime.
        $user = Auth::user();

        abort_if($user === null, 403);

        $query = $user->notifications()->getQuery();

        if ($this->unreadOnly) {
            $query->whereNull('read_at');
        }

        /** @var LengthAwarePaginator<int, \Illuminate\Notifications\DatabaseNotification> */
        return $query
            // Unread first, then most important, then newest. A critical
            // notification from this morning outranks a reminder from a
            // minute ago.
            ->orderByRaw('CASE WHEN read_at IS NULL THEN 0 ELSE 1 END')
            ->orderByRaw("CASE priority
                WHEN 'critical' THEN 0
                WHEN 'high' THEN 1
                WHEN 'normal' THEN 2
                ELSE 3 END")
            ->orderByDesc('created_at')
            ->paginate(15);
    }

    public function render(): View
    {
        return view('notifications::livewire.notification-centre', [
            'rows' => $this->notifications(),
            'priorities' => NotificationPriority::class,
        ])->title(__('Notifications'));
    }
}
