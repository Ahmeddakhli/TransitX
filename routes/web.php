<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Website\Models\CmsPage;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

// Sitemap XML (outside locale group — always serves in default locale)
Route::get('/sitemap.xml', function () {
    /** @var array<int, array{loc: string, changefreq: string, priority: string}> $urls */
    $urls = [];

    $locale = app()->getLocale();

    // Static public pages
    $pages = [
        ['loc' => route('website.home', ['locale' => $locale]), 'changefreq' => 'daily', 'priority' => '1.0'],
        ['loc' => route('website.booking', ['locale' => $locale]), 'changefreq' => 'daily', 'priority' => '0.9'],
        ['loc' => route('website.ticket.lookup', ['locale' => $locale]), 'changefreq' => 'weekly', 'priority' => '0.6'],
        ['loc' => route('website.contact', ['locale' => $locale]), 'changefreq' => 'monthly', 'priority' => '0.5'],
    ];

    $urls = array_merge($urls, $pages);

    // Published CMS pages
    $cmsPages = CmsPage::query()->where('is_published', true)->get();

    foreach ($cmsPages as $cmsPage) {
        $urls[] = [
            'loc' => route('website.cms.page', ['locale' => $locale, 'slug' => $cmsPage->slug]),
            'changefreq' => 'weekly',
            'priority' => '0.7',
        ];
    }

    $content = view('website::sitemap', ['urls' => $urls])->render();

    return response($content, 200, [
        'Content-Type' => 'application/xml; charset=utf-8',
    ]);
})->name('website.sitemap');
