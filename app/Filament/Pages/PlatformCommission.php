<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Support\Time\LocalDay;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Modules\Organization\Models\Tenant;
use Modules\Reports\Services\PlatformCommissionReport;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * What each operator owes the platform: passengers carried, ticket revenue and
 * the platform's fee, per company, for a date range. The rate itself is set per
 * company on the Tenants screen. Platform admins only (the admin panel).
 */
class PlatformCommission extends Page
{
    protected string $view = 'filament.pages.platform-commission';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $slug = 'platform-commission';

    protected static ?int $navigationSort = 6;

    public string $dateFrom = '';

    public string $dateTo = '';

    public static function getNavigationLabel(): string
    {
        return __('Platform Commission');
    }

    public function getTitle(): string
    {
        return __('Platform Commission');
    }

    public function mount(): void
    {
        $today = app(LocalDay::class)->now();
        $this->dateFrom = $today->startOfMonth()->toDateString();
        $this->dateTo = $today->toDateString();
    }

    /**
     * @return list<array{tenant_id: string, tenant_name: string, fee_type: string, fee_value: int, passengers: int, gross: int, platform_fee: int}>
     */
    public function rows(): array
    {
        [$from, $to] = app(LocalDay::class)->boundsForRange($this->dateFrom, $this->dateTo);

        return app(PlatformCommissionReport::class)->rows($from, $to);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportCsv')
                ->label(__('Export CSV'))
                ->icon('heroicon-o-arrow-down-tray')
                ->action(fn (): StreamedResponse => $this->exportCsv()),
        ];
    }

    public function exportCsv(): StreamedResponse
    {
        $rows = $this->rows();
        $filename = "platform-commission-{$this->dateFrom}-{$this->dateTo}.csv";

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');

            if ($out === false) {
                return;
            }

            // BOM so Excel opens Arabic company names as UTF-8.
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Company', 'Fee rule', 'Passengers', 'Ticket revenue (EGP)', 'Platform fee (EGP)']);

            foreach ($rows as $row) {
                fputcsv($out, [
                    $row['tenant_name'],
                    self::describeRule($row['fee_type'], $row['fee_value']),
                    $row['passengers'],
                    number_format($row['gross'] / 100, 2, '.', ''),
                    number_format($row['platform_fee'] / 100, 2, '.', ''),
                ]);
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public static function describeRule(string $type, int $value): string
    {
        return $type === Tenant::FEE_FIXED
            ? number_format($value / 100, 2).' '.__('EGP').' / '.__('passenger')
            : rtrim(rtrim(number_format($value / 100, 2), '0'), '.').'%';
    }

    public static function formatMoney(int $piastres): string
    {
        return number_format($piastres / 100, 2).' '.__('EGP');
    }
}
