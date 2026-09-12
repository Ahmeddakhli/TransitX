<?php

declare(strict_types=1);

namespace Modules\Website\Livewire;

use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Modules\Organization\Models\Tenant;
use Modules\Website\Models\Faq;

/**
 * Public FAQ accordion — the destination of the footer's FAQ link, which
 * previously pointed at /page/faqs and returned 404.
 */
#[Layout('website::layouts.public')]
#[Title('Frequently Asked Questions')]
class FaqPage extends Component
{
    public function render(): View
    {
        // The public site runs without a bound tenant, so scope explicitly
        // rather than relying on TenantOwnedScope (a no-op for guests).
        $tenantId = app()->bound('currentTenant')
            ? app('currentTenant')->getKey()
            : Tenant::query()->value('id');

        $faqs = $tenantId === null
            ? collect()
            : Faq::query()
                ->withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->published()
                ->get();

        return view('website::livewire.faq-page', ['faqs' => $faqs]);
    }
}
