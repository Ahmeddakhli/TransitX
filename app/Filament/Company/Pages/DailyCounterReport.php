<?php

declare(strict_types=1);

namespace App\Filament\Company\Pages;

use App\Models\User;
use App\Support\Time\LocalDay;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Enums\RoleName;

/**
 * Daily counter sales grouped by seller (employee or agent) with cash
 * totals (US9 Acceptance 5).
 */
class DailyCounterReport extends Page
{
    protected string $view = 'filament.company.pages.daily-counter-report';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-banknotes';


    protected static ?string $title = 'Daily Counter Report';

    protected static ?string $slug = 'counter-report';

    protected static ?int $navigationSort = 21;

    public string $date = '';

    public static function getNavigationLabel(): string
    {
        return __('Daily Counter Report');
    }

    public function mount(): void
    {
        // The viewer's day: counter reconciliation is done against the
        // operator's local calendar, not the server's.
        $this->date = app(LocalDay::class)->todayString();
    }

    /** @return array<int, object> */
    public function getRowsProperty(): array
    {
        $tenantId = app('currentTenant')->getKey();

        // `created_at` is an instant, not a date, so "sold on this day" is a
        // half-open range in the viewer's zone rather than a ::date cast. Two
        // reasons: the cast is wrong once the viewer is not in UTC, and it is
        // also unindexable — a b-tree cannot serve `created_at::date = ?`.
        [$from, $until] = app(LocalDay::class)->boundsFor($this->date);

        return DB::table('bookings')
            ->join('users', 'users.id', '=', 'bookings.booked_by')
            ->leftJoin('sales_agents', 'sales_agents.id', '=', 'bookings.sales_agent_id')
            ->where('bookings.tenant_id', $tenantId)
            ->whereNotNull('bookings.booked_by')
            ->where('bookings.created_at', '>=', $from)
            ->where('bookings.created_at', '<', $until)
            ->whereNotIn('bookings.status', ['cancelled', 'refunded'])
            ->groupBy('users.id', 'users.name', 'sales_agents.id', 'sales_agents.name')
            ->orderBy('users.name')
            ->select([
                'users.name as seller_name',
                'sales_agents.name as sales_agent_name',
                DB::raw('COUNT(*) as bookings_count'),
                DB::raw("SUM(CASE WHEN bookings.payment_method = 'cash' THEN bookings.paid_amount ELSE 0 END) as cash_total"),
                DB::raw("SUM(CASE WHEN bookings.payment_method = 'card' THEN bookings.paid_amount ELSE 0 END) as card_total"),
                DB::raw("SUM(CASE WHEN bookings.payment_method = 'wallet' THEN bookings.paid_amount ELSE 0 END) as wallet_total"),
                DB::raw('SUM(bookings.paid_amount) as total'),
            ])
            ->get()
            ->all();
    }

    /**
     * Cash reconciliation — management and finance only.
     */
    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && ($user->is_platform_admin || $user->hasAnyPanelRole([RoleName::CompanyAdmin, RoleName::BranchManager, RoleName::Accountant]));
    }
}
