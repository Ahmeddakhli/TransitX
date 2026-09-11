<?php

declare(strict_types=1);

namespace Modules\Website\Livewire;

use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Website\Models\BlogPost;

#[Layout('website::layouts.public')]
#[Title('Our Blog')]
class BlogList extends Component
{
    use WithPagination;

    public string $search = '';

    protected int $perPage = 9;

    public function render(): View
    {
        $query = BlogPost::query()
            ->where('published_at', '<=', now())
            ->orderByDesc('published_at');

        if (! empty($this->search)) {
            $locale = app()->getLocale();
            if ($locale === 'ar') {
                $query->where(function ($q) {
                    $q->where('title_ar', 'like', '%' . $this->search . '%')
                        ->orWhere('body_ar', 'like', '%' . $this->search . '%');
                });
            } else {
                $query->where(function ($q) {
                    $q->where('title', 'like', '%' . $this->search . '%')
                        ->orWhere('body', 'like', '%' . $this->search . '%');
                });
            }
        }

        $posts = $query->paginate($this->perPage);

        return view('website::livewire.blog-list', [
            'posts' => $posts,
        ]);
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }
}
