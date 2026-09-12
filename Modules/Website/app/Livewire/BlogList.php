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
            // Case-insensitive on both drivers: a plain 'like' is case-sensitive
            // on PostgreSQL, which would silently break blog search in production.
            [$titleColumn, $bodyColumn] = $locale === 'ar'
                ? ['title_ar', 'body_ar']
                : ['title', 'body'];

            $term = '%' . $this->search . '%';

            $query->where(function ($q) use ($titleColumn, $bodyColumn, $term) {
                $q->whereLike($titleColumn, $term, caseSensitive: false)
                    ->orWhereLike($bodyColumn, $term, caseSensitive: false);
            });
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
