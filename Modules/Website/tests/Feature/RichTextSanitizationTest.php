<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Organization\Models\Tenant;
use Modules\Website\Models\BlogPost;
use Modules\Website\Models\CmsPage;

/**
 * CMS and blog bodies are operator-authored HTML rendered unescaped.
 *
 * `blog-show.blade.php` and `cms-page-view.blade.php` print `{!! $body !!}`,
 * because escaping rich text would show the markup instead of applying it.
 * Nothing sat between the RichEditor and the public page, so a person with CMS
 * edit rights in any tenant could store a `<script>` and have it run in the
 * session of every visitor — "may edit a blog post" escalating to "may execute
 * JavaScript as any reader".
 *
 * These tests pin both halves of the fix: dangerous constructs never survive,
 * and ordinary formatting always does. The second half matters as much as the
 * first — a sanitiser that eats legitimate content gets switched off.
 */
/*
 * A bare tenant, created per test. CmsPage.tenant_id is a real foreign key, so
 * the row needs one to exist — but nothing here exercises tenancy, so the full
 * ProvisionTenantAction graph would be cost without cover.
 *
 * Created in beforeEach rather than memoised in a static: RefreshDatabase rolls
 * back between tests, so a cached id outlives the row it names and every test
 * after the first fails on the foreign key.
 */
beforeEach(function (): void {
    $this->tenantId = Tenant::query()->create([
        'name' => 'Sanitizer Co',
        'slug' => 'sanitizer-co',
        'plan' => 'starter',
        'status' => 'active',
    ])->id;
});

function makeCmsPage(string $body, string $slug = 'policy'): CmsPage
{
    return CmsPage::query()->create([
        'tenant_id' => test()->tenantId,
        'slug' => $slug,
        'title' => 'Policy',
        'title_ar' => 'سياسة',
        'body' => $body,
        'body_ar' => $body,
        'is_published' => true,
    ]);
}

// ---------------------------------------------------------------------------
//  Dangerous constructs must not survive
// ---------------------------------------------------------------------------

it('strips a script tag from a stored CMS body', function (): void {
    $page = makeCmsPage('<p>Before</p><script>alert(document.cookie)</script><p>After</p>');

    expect($page->body)
        ->not->toContain('<script')
        ->not->toContain('alert(')
        // The surrounding prose is untouched — this is a filter, not a wipe.
        ->toContain('Before')
        ->toContain('After');
});

it('strips inline event handlers', function (): void {
    // onerror on a broken image is the classic payload precisely because the
    // element itself is legitimate and only the attribute is not.
    $page = makeCmsPage('<img src="/x.png" onerror="fetch(`/steal?c=${document.cookie}`)" alt="x">');

    expect($page->body)
        ->not->toContain('onerror')
        ->not->toContain('fetch(')
        // The image itself is allowed content and stays.
        ->toContain('<img');
});

it('strips a javascript: URL from a link', function (): void {
    $page = makeCmsPage('<a href="javascript:alert(1)">Click</a>');

    expect($page->body)
        ->not->toContain('javascript:')
        ->not->toContain('alert(');
});

it('strips a data: URL from a link', function (): void {
    // data:text/html executes as same-origin script in browsers that follow
    // it, so it belongs with javascript: rather than with http.
    $page = makeCmsPage('<a href="data:text/html;base64,PHNjcmlwdD5hbGVydCgxKTwvc2NyaXB0Pg==">x</a>');

    expect($page->body)->not->toContain('data:text/html');
});

it('strips an iframe', function (): void {
    $page = makeCmsPage('<iframe src="https://evil.test/"></iframe>');

    expect($page->body)->not->toContain('<iframe');
});

it('strips inline style, which carries its own injection surface', function (): void {
    $page = makeCmsPage('<p style="position:fixed;inset:0;background:url(javascript:alert(1))">x</p>');

    expect($page->body)
        ->not->toContain('style=')
        ->not->toContain('position:fixed')
        // The paragraph survives; only the attribute goes.
        ->toContain('<p');
});

it('strips svg, which can carry script', function (): void {
    $page = makeCmsPage('<svg><script>alert(1)</script></svg>');

    expect($page->body)
        ->not->toContain('<svg')
        ->not->toContain('alert(');
});

it('sanitises the Arabic body too, not only the English one', function (): void {
    // Two columns, one rule. An attacker chooses the field, so covering only
    // the one that happened to be reviewed is not covering anything.
    $page = makeCmsPage('<p>نص</p><script>alert(1)</script>');

    expect($page->body_ar)
        ->not->toContain('<script')
        ->toContain('نص');
});

it('sanitises blog posts on the same rule as CMS pages', function (): void {
    $post = BlogPost::query()->create([
        'tenant_id' => $this->tenantId,
        'slug' => 'a-post',
        'title' => 'A post',
        'title_ar' => 'مقالة',
        'body' => '<p>Hello</p><script>alert(1)</script>',
        'body_ar' => '<p>مرحبا</p><script>alert(1)</script>',
        'published_at' => now()->subDay(),
    ]);

    expect($post->body)->not->toContain('<script')->toContain('Hello');
    expect($post->body_ar)->not->toContain('<script')->toContain('مرحبا');
});

// ---------------------------------------------------------------------------
//  Legitimate formatting must survive
// ---------------------------------------------------------------------------

it('keeps every construct the RichEditor default toolbar can produce', function (): void {
    // Derived from RichEditor::getDefaultToolbarButtons(): bold, italic,
    // underline, strike, subscript, superscript, link, h2, h3, blockquote,
    // codeBlock, bulletList, orderedList, table, attachFiles. If the policy
    // ever drops one of these, an author loses work silently.
    $body = <<<'HTML'
        <h2>Heading two</h2>
        <h3>Heading three</h3>
        <p><strong>bold</strong> <em>italic</em> <u>underline</u> <s>strike</s>
           <sub>sub</sub> <sup>sup</sup></p>
        <blockquote>quoted</blockquote>
        <pre><code>$x = 1;</code></pre>
        <ul><li>one</li></ul>
        <ol><li>first</li></ol>
        <table><thead><tr><th scope="col">H</th></tr></thead>
               <tbody><tr><td colspan="2">C</td></tr></tbody></table>
        <a href="https://example.test/page" title="t">external</a>
        <a href="/ar/booking">internal</a>
        <img src="/storage/attachments/a.png" alt="attachment" width="600">
        HTML;

    $page = makeCmsPage($body);

    expect($page->body)
        ->toContain('<h2')->toContain('<h3')
        ->toContain('<strong')->toContain('<em')->toContain('<u')->toContain('<s>')
        ->toContain('<sub')->toContain('<sup')
        ->toContain('<blockquote')->toContain('<pre')->toContain('<code')
        ->toContain('<ul')->toContain('<ol')->toContain('<li')
        ->toContain('<table')->toContain('<th')->toContain('<td')
        ->toContain('colspan')->toContain('scope')
        ->toContain('https://example.test/page')
        ->toContain('/ar/booking')
        ->toContain('<img')->toContain('/storage/attachments/a.png')
        ->toContain('alt="attachment"');
});

it('forces rel on links so a new tab cannot navigate the opener', function (): void {
    $page = makeCmsPage('<a href="https://example.test/" target="_blank">out</a>');

    expect($page->body)->toContain('noopener');
});

it('is idempotent, so repeated edits do not degrade content', function (): void {
    /*
     * The cast sanitises on read *and* on write, so a Filament edit is
     * read → sanitise → show in the editor → save → sanitise again. If the
     * sanitiser were not a fixed point, every visit to the edit screen would
     * mutate the stored HTML a little more — entities double-escaping, an
     * attribute order flipping, a wrapper being added — and the content would
     * drift without anyone touching it. That is the kind of corruption nobody
     * notices for months.
     */
    $sanitizer = app(\App\Support\RichTextSanitizer::class);

    $samples = [
        '<h2>Title</h2><p><strong>bold</strong> <a href="https://x.test/" target="_blank">link</a></p>',
        '<ul><li>one</li></ul><table><tbody><tr><td colspan="2">c</td></tr></tbody></table>',
        '<p>text</p><img src="/storage/a.png" alt="a" width="600">',
        '<blockquote>q</blockquote><pre><code>$x = 1;</code></pre>',
        // Including something that gets stripped: the second pass must not
        // find anything left to change either.
        '<p>keep</p><script>alert(1)</script>',
    ];

    foreach ($samples as $raw) {
        $once = $sanitizer->sanitize($raw);

        expect($sanitizer->sanitize($once))->toBe($once);
    }
});

it('leaves an empty or null body alone', function (): void {
    // Cheap, but it is the path every unpublished draft takes.
    expect(app(\App\Support\RichTextSanitizer::class)->sanitize(null))->toBeNull();
    expect(app(\App\Support\RichTextSanitizer::class)->sanitize(''))->toBe('');
});

// ---------------------------------------------------------------------------
//  Rows that were already poisoned
// ---------------------------------------------------------------------------

it('neutralises a row that was written before sanitisation existed', function (): void {
    /*
     * The whole reason the cast sanitises on read as well as on write.
     * Sanitising only on write protects nothing already in the table, and
     * these rows were written with no filter at all. Inserted here through the
     * query builder so it bypasses the cast exactly as the old code did — and
     * exactly as a raw SQL import or a database client still would.
     */
    $id = (string) Str::uuid();

    DB::table('cms_pages')->insert([
        'id' => $id,
        'tenant_id' => $this->tenantId,
        'slug' => 'legacy',
        'title' => 'Legacy',
        'title_ar' => 'قديم',
        'body' => '<p>Legacy copy</p><script>alert("stored")</script>',
        'body_ar' => '<p>قديم</p><script>alert("stored")</script>',
        'is_published' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $page = CmsPage::query()->findOrFail($id);

    expect($page->body)
        ->not->toContain('<script')
        ->not->toContain('alert(')
        ->toContain('Legacy copy');
    expect($page->body_ar)->not->toContain('<script');
});

// ---------------------------------------------------------------------------
//  End to end: the rendered page
// ---------------------------------------------------------------------------

it('never sends a script tag to the browser on a public CMS page', function (): void {
    // The unit-level assertions above prove the attribute is clean. This one
    // proves the thing that actually matters: what reaches the reader.
    DB::table('cms_pages')->insert([
        'id' => (string) Str::uuid(),
        'tenant_id' => $this->tenantId,
        'slug' => 'about-us',
        'title' => 'About',
        'title_ar' => 'عن',
        'body' => '<p>About us</p><script>alert("xss")</script>',
        'body_ar' => '<p>عنا</p><script>alert("xss")</script>',
        'is_published' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $response = $this->get('/en/page/about-us');

    $response->assertOk();
    expect($response->getContent())
        ->not->toContain('<script>alert("xss")</script>')
        ->toContain('About us');
});
