<?php

declare(strict_types=1);

namespace Modules\Website\Livewire;

use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Modules\Organization\Models\Tenant;
use Modules\Website\Models\Inquiry;

#[Layout('website::layouts.public')]
#[Title('Bus365 - Contact Us')]
class ContactForm extends Component
{
    public string $name = '';

    public string $email = '';

    public string $phone = '';

    public string $subject = '';

    public string $message = '';

    public bool $submitted = false;

    /** @return array<string, list<string>> */
    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'subject' => ['required', 'string', 'max:255'],
            'message' => ['required', 'string', 'max:5000'],
        ];
    }

    public function submit(): void
    {
        $this->validate();

        /** @var string $tenantId */
        $tenantId = $this->resolveTenantId();

        Inquiry::create([
            'tenant_id' => $tenantId,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone ?: null,
            'subject' => $this->subject,
            'message' => $this->message,
        ]);

        $this->submitted = true;

        $this->reset(['name', 'email', 'phone', 'subject', 'message']);
    }

    private function resolveTenantId(): string
    {
        if (app()->bound('currentTenant')) {
            return app('currentTenant')->getKey();
        }

        /** @var Tenant|null $tenant */
        $tenant = Tenant::query()->first();

        return $tenant?->getKey() ?? throw new \RuntimeException('No tenant configured for the public website.');
    }

    public function render(): View
    {
        return view('website::livewire.contact-form');
    }
}
