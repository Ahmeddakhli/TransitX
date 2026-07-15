<?php

declare(strict_types=1);

namespace Modules\Website\Livewire;

use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Modules\Website\Models\CmsPage;

#[Layout('website::layouts.public')]
class CmsPageView extends Component
{
    public string $slug = '';

    public ?CmsPage $page = null;

    public function mount(string $slug): void
    {
        $this->slug = $slug;

        $this->page = CmsPage::query()
            ->where('slug', $slug)
            ->where('is_published', true)
            ->firstOrFail();
    }

    public function render(): View
    {
        $page = $this->page;

        if ($page === null) {
            abort(404);
        }

        $locale = app()->getLocale();
        $title = $locale === 'ar' && $page->title_ar
            ? $page->title_ar
            : $page->title;
        $body = $locale === 'ar' && $page->body_ar
            ? $page->body_ar
            : $page->body;

        return view('website::livewire.cms-page-view', [
            'page' => $page,
            'title' => $title,
            'body' => $body,
        ]);
    }
}
