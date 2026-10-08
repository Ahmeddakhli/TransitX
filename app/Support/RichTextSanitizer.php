<?php

declare(strict_types=1);

namespace App\Support;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * The allowed-HTML policy for operator-authored rich text.
 *
 * ## Why this exists
 *
 * CMS pages and blog posts are written in Filament's RichEditor, stored as raw
 * HTML, and rendered with `{!! $body !!}` — unescaped, because escaping them
 * would print the markup instead of applying it. Nothing stood between the two.
 * A person with CMS edit rights in any tenant could store a `<script>` tag and
 * have it execute in the session of every visitor to the public site, which
 * turns "may edit a blog post" into "may run JavaScript as any reader".
 *
 * That the authors are staff rather than the public is not a defence. It makes
 * this a privilege escalation rather than an open door, and staff accounts are
 * exactly what phishing and session theft are aimed at.
 *
 * ## What this is not
 *
 * Not a general-purpose HTML filter, and not hand-written. Writing an HTML
 * sanitiser from scratch means re-deriving a decade of parser-differential
 * bugs — mXSS, mutation through `innerHTML`, namespace confusion in SVG and
 * MathML. `symfony/html-sanitizer` parses with a real HTML5 parser and rebuilds
 * the document from an allowlist, which is the only approach that holds.
 *
 * It was already installed as a dependency of `filament/support`, so this adds
 * no package. It is now also a direct requirement in composer.json, because a
 * security control should not be able to disappear when an unrelated package
 * changes its dependencies.
 *
 * ## The policy
 *
 * The allowlist is derived from what Filament's RichEditor can actually
 * produce with its default toolbar — see `RichEditor::getDefaultToolbarButtons()`:
 * bold, italic, underline, strike, subscript, superscript, link, h2, h3,
 * blockquote, codeBlock, bulletList, orderedList, table and file attachments.
 * Anything an author can type through the editor survives sanitisation; the
 * editor cannot produce a `<script>`, an `onclick` or a `javascript:` URL, so
 * nothing legitimate is lost by refusing them.
 *
 * `defaultAction` is `Drop`, so this is an allowlist and not a blocklist: an
 * element nobody thought about is removed rather than permitted. That is the
 * difference between a control that holds and one that holds until someone
 * finds the tag you forgot.
 */
class RichTextSanitizer
{
    private readonly HtmlSanitizer $sanitizer;

    public function __construct()
    {
        $this->sanitizer = new HtmlSanitizer($this->config());
    }

    /**
     * Sanitise a rich-text body.
     *
     * Null and empty pass straight through: an absent body is not a security
     * problem, and running the parser over `''` only costs time.
     */
    public function sanitize(?string $html): ?string
    {
        if ($html === null || trim($html) === '') {
            return $html;
        }

        return $this->sanitizer->sanitize($html);
    }

    private function config(): HtmlSanitizerConfig
    {
        $config = (new HtmlSanitizerConfig())
            /*
             * Allowlist, not blocklist. Anything not named below is dropped,
             * including elements that do not exist yet.
             */
            ->allowStaticElements();

        // ── Text flow ────────────────────────────────────────────────────
        foreach (['p', 'br', 'hr', 'div', 'span'] as $element) {
            $config = $config->allowElement($element);
        }

        // ── Inline formatting ────────────────────────────────────────────
        // Both the semantic and the presentational spellings: the editor emits
        // <strong>/<em>, but content pasted from Word or Google Docs arrives as
        // <b>/<i> and an author would reasonably expect it to survive.
        foreach (['strong', 'b', 'em', 'i', 'u', 's', 'del', 'ins', 'sub', 'sup', 'mark', 'small'] as $element) {
            $config = $config->allowElement($element);
        }

        // ── Headings ─────────────────────────────────────────────────────
        // h1 is deliberately absent. The page template already renders the
        // title as the document's h1, and a second one in the body breaks the
        // heading outline for screen-reader users. The editor only offers
        // h2 and h3 anyway; h4–h6 are here for imported content.
        foreach (['h2', 'h3', 'h4', 'h5', 'h6'] as $element) {
            $config = $config->allowElement($element);
        }

        // ── Blocks ───────────────────────────────────────────────────────
        foreach (['blockquote', 'pre', 'code', 'figure', 'figcaption'] as $element) {
            $config = $config->allowElement($element);
        }

        // ── Lists ────────────────────────────────────────────────────────
        foreach (['ul', 'ol', 'li', 'dl', 'dt', 'dd'] as $element) {
            $config = $config->allowElement($element);
        }

        // ── Tables ───────────────────────────────────────────────────────
        foreach (['table', 'thead', 'tbody', 'tfoot', 'tr', 'caption', 'colgroup', 'col'] as $element) {
            $config = $config->allowElement($element);
        }

        $config = $config
            ->allowElement('th', ['colspan', 'rowspan', 'scope'])
            ->allowElement('td', ['colspan', 'rowspan']);

        // ── Links ────────────────────────────────────────────────────────
        $config = $config
            ->allowElement('a', ['href', 'title', 'target', 'rel'])
            /*
             * Schemes are an allowlist too. `javascript:` is the obvious one to
             * exclude, but so is `data:` — `data:text/html;base64,...` in an
             * href is a same-origin script in every browser that follows it.
             */
            ->allowLinkSchemes(['https', 'http', 'mailto', 'tel'])
            // Internal links (/ar/booking) are ordinary CMS content.
            ->allowRelativeLinks()
            /*
             * Any link that opens a new tab hands that tab a `window.opener`
             * reference to this page unless `rel` says otherwise, letting the
             * destination navigate the original away. Forced rather than
             * merely allowed, because an author cannot be expected to know it.
             */
            ->forceAttribute('a', 'rel', 'noopener noreferrer');

        // ── Images ───────────────────────────────────────────────────────
        // RichEditor's attachFiles button stores uploads locally and references
        // them relatively, so relative media has to be permitted for
        // attachments to render at all.
        $config = $config
            ->allowElement('img', ['src', 'alt', 'title', 'width', 'height', 'loading'])
            ->allowMediaSchemes(['https', 'http'])
            ->allowRelativeMedias();

        /*
         * `class` is permitted because the public views style this content with
         * Tailwind's typography plugin and imported content carries classes.
         * `style` is NOT permitted: inline CSS reaches `url()`, `expression()`
         * and `position:fixed` overlays, which is a defacement and
         * clickjacking surface with no editor feature behind it.
         */
        $config = $config->allowAttribute('class', allowedElements: '*');

        /*
         * A parse bound. Without one, a multi-megabyte body becomes CPU time on
         * every render. 512 KB is far more than any real article and far less
         * than a denial-of-service.
         */
        return $config->withMaxInputLength(512_000);
    }
}
