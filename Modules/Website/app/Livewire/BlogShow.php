<?php

declare(strict_types=1);

namespace Modules\Website\Livewire;

use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Modules\Website\Models\BlogPost;

#[Layout('website::layouts.public')]
class BlogShow extends Component
{
    public string $slug = '';

    public ?BlogPost $post = null;

    public function mount(string $slug): void
    {
        $this->slug = $slug;

        $this->post = BlogPost::query()
            ->where('slug', $slug)
            ->where('published_at', '<=', now())
            ->firstOrFail();
    }

    public function title(): string
    {
        $locale = app()->getLocale();
        $post = $this->post;

        if ($post === null) {
            return __('Blog Post');
        }

        return $locale === 'ar' && $post->title_ar
            ? $post->title_ar
            : $post->title;
    }

    public function render(): View
    {
        $post = $this->post;

        if ($post === null) {
            abort(404);
        }

        $locale = app()->getLocale();
        $title = $locale === 'ar' && $post->title_ar
            ? $post->title_ar
            : $post->title;
        $body = $locale === 'ar' && $post->body_ar
            ? $post->body_ar
            : $post->body;

        // Get related posts
        $relatedPosts = BlogPost::query()
            ->where('id', '!=', $post->id)
            ->where('published_at', '<=', now())
            ->orderByDesc('published_at')
            ->limit(3)
            ->get();

        return view('website::livewire.blog-show', [
            'post' => $post,
            'title' => $title,
            'body' => $body,
            'relatedPosts' => $relatedPosts,
        ]);
    }
}
