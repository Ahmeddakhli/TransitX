<?php

declare(strict_types=1);

namespace Modules\Website\Livewire;

use Illuminate\View\View;
use Livewire\Component;

class NewsletterSubscribe extends Component
{
    public string $email = '';

    public bool $subscribed = false;

    public bool $alreadySubscribed = false;

    public string $errorMessage = '';

    /** @return array<string, list<string>> */
    protected function rules(): array
    {
        return [
            'email' => ['required', 'email', 'max:255'],
        ];
    }

    public function subscribe(): void
    {
        $this->validate();

        $this->subscribed = false;
        $this->alreadySubscribed = false;
        $this->errorMessage = '';

        try {
            // Resolve tenant for public web
            $tenantId = $this->resolveTenantId();

            $existing = \Modules\Website\Models\NewsletterSubscriber::query()
                ->where('email', $this->email)
                ->first();

            if ($existing !== null) {
                if ($existing->unsubscribed_at !== null) {
                    // Re-subscribe
                    $existing->update([
                        'subscribed_at' => now(),
                        'unsubscribed_at' => null,
                    ]);
                    $this->subscribed = true;
                } else {
                    $this->alreadySubscribed = true;
                }

                $this->reset('email');

                return;
            }

            \Modules\Website\Models\NewsletterSubscriber::create([
                'tenant_id' => $tenantId,
                'email' => $this->email,
                'subscribed_at' => now(),
                'unsubscribed_at' => null,
            ]);

            $this->subscribed = true;
            $this->reset('email');
        } catch (\Exception $e) {
            $this->errorMessage = 'An error occurred. Please try again later.';
            report($e);
        }
    }

    private function resolveTenantId(): string
    {
        if (app()->bound('currentTenant')) {
            return app('currentTenant')->getKey();
        }

        // Fallback: use the first available tenant (for public web / dev)
        /** @var \Modules\Organization\Models\Tenant|null $tenant */
        $tenant = \Modules\Organization\Models\Tenant::query()->first();

        return $tenant?->getKey() ?? throw new \RuntimeException('No tenant configured for the public website.');
    }

    public function render(): View
    {
        return view('website::livewire.newsletter-subscribe');
    }
}
