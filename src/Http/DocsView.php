<?php

declare(strict_types=1);

namespace Vellum\Http;

use Illuminate\Support\Carbon;
use Vellum\Changelog\Changelog;
use Vellum\Content\ContentRepository;
use Vellum\Content\Document;
use Vellum\Content\HeadingExtractor;
use Vellum\Support\Translate;

/**
 * Shared view data for live docs pages and static export.
 *
 * @phpstan-type DocsPageData array<string, mixed>
 */
final class DocsView
{
    /**
     * @return DocsPageData
     */
    public static function document(
        ContentRepository $repository,
        Document $document,
        HeadingExtractor $headingExtractor,
        bool $cacheFragment = true,
        bool $staticExport = false,
    ): array {
        $adjacent = $repository->adjacent($document->slug, $document->version);
        $switcher = $repository->versionSwitcherData($document->slug, $document->version);
        $searchPlacement = config('vellum.layout.search', 'sidebar') === 'header' ? 'header' : 'sidebar';
        $html = $repository->render($document, $cacheFragment);
        $image = $document->frontmatter['image'] ?? null;

        return [
            'document' => $document,
            'html' => $html,
            'name' => config('vellum.name'),
            'description' => $document->description,
            'navigation' => $repository->sidebar($document->slug, $document->version),
            'sections' => $repository->sections($document->slug, $document->version),
            'previous' => $adjacent['previous'],
            'next' => $adjacent['next'],
            'breadcrumbs' => $repository->breadcrumbs($document),
            'toc' => $headingExtractor->nest($document->headings),
            'searchDriver' => $repository->site()->search->driver,
            'staticExport' => $staticExport,
            'versions' => $switcher['versions'],
            'currentVersion' => $switcher['currentVersion'],
            'versionHrefs' => $switcher['versionHrefs'],
            'versionPages' => $switcher['versionPages'],
            'pageTitle' => self::pageTitle($document->title),
            'canonical' => self::canonical($repository->hrefFor($document->slug, $document->version), $staticExport),
            'socialImage' => self::socialImage(is_string($image) ? $image : null, $staticExport),
            'markdownSource' => self::source($document),
            'rawUrl' => self::rawUrl($document),
            'editUrl' => self::editUrl($document),
            'updated' => self::updated($document->updated),
            'readingMinutes' => self::readingMinutes($html),
            'searchPlacement' => $searchPlacement,
        ];
    }

    /**
     * @return DocsPageData
     */
    public static function changelog(ContentRepository $repository, Changelog $changelog, bool $staticExport = false): array
    {
        $version = $repository->latestVersion();
        $switcher = $repository->versionSwitcherData('', $version);
        $searchPlacement = config('vellum.layout.search', 'sidebar') === 'header' ? 'header' : 'sidebar';

        $headings = $changelog->visibleHeadings();

        $document = new Document(
            slug: 'changelog',
            title: $changelog->title,
            html: '',
            headings: $headings,
            frontmatter: [],
            path: $changelog->path,
            mtime: $changelog->mtime,
            description: Translate::line('vellum::changelog.description'),
        );

        return [
            'document' => $document,
            'changelog' => $changelog,
            'name' => config('vellum.name'),
            'description' => Translate::line('vellum::changelog.description'),
            'navigation' => $repository->sidebar(null, $version),
            'sections' => $repository->sections(null, $version),
            'previous' => null,
            'next' => null,
            'breadcrumbs' => [
                ['title' => $changelog->title, 'href' => null, 'slug' => 'changelog'],
            ],
            'toc' => (new HeadingExtractor)->nest($headings),
            'searchDriver' => $repository->site()->search->driver,
            'staticExport' => $staticExport,
            'versions' => $switcher['versions'],
            'currentVersion' => $switcher['currentVersion'],
            'versionHrefs' => $switcher['versionHrefs'],
            'versionPages' => $switcher['versionPages'],
            'pageTitle' => self::pageTitle($changelog->title),
            'canonical' => self::canonical($repository->hrefFor('changelog', $version), $staticExport),
            'feedUrl' => route('vellum.changelog.atom'),
            'rawUrl' => route('vellum.raw', ['slug' => 'changelog']),
            'updated' => $changelog->mtime > 0
                ? self::updated(Carbon::createFromTimestamp($changelog->mtime)->toIso8601String())
                : null,
            'searchPlacement' => $searchPlacement,
        ];
    }

    /**
     * "<page> · <site>", collapsed to one when the page is the site index and
     * the two would otherwise read "Vellum · Vellum".
     */
    public static function pageTitle(string $title): string
    {
        $name = trim((string) config('vellum.name'));
        $title = trim($title);

        if ($title === '' || $title === $name) {
            return $name === '' ? $title : $name;
        }

        return $name === '' ? $title : $title.' · '.$name;
    }

    /**
     * Absolute URL for the page, or null when app.url is not a real origin, in
     * which case a canonical link would be worse than none.
     */
    public static function canonical(string $path, bool $staticExport = false): ?string
    {
        // An export can be served from somewhere other than the app, so its
        // base_url wins when it names an origin. It defaults to "/", which
        // does not, in which case fall back to the app.
        $base = self::onDocsDomain(rtrim((string) config('app.url', ''), '/'));

        if ($staticExport) {
            $exportBase = rtrim((string) config('vellum.export.base_url', ''), '/');

            if (self::isOrigin($exportBase)) {
                $base = $exportBase;
            }
        }

        if (! self::isOrigin($base)) {
            return null;
        }

        $path = ltrim($path, '/');

        return $path === '' ? $base : $base.'/'.$path;
    }

    /**
     * app.url with its host swapped for route.domain when the docs are served
     * on a domain of their own, since that is the only host that answers for
     * them. A domain with a {parameter} in it names no single host, so app.url
     * is kept.
     */
    private static function onDocsDomain(string $appUrl): string
    {
        $domain = config('vellum.route.domain');

        if (! is_string($domain) || $domain === '' || str_contains($domain, '{') || ! self::isOrigin($appUrl)) {
            return $appUrl;
        }

        $parts = parse_url($appUrl);

        if (! is_array($parts) || ! isset($parts['scheme'])) {
            return $appUrl;
        }

        return $parts['scheme'].'://'.$domain.(isset($parts['port']) ? ':'.$parts['port'] : '').rtrim($parts['path'] ?? '', '/');
    }

    /**
     * The favicon href: a URL as given, or a path from the site root. Null
     * when none is set.
     */
    public static function favicon(): ?string
    {
        $favicon = config('vellum.favicon');

        if (! is_string($favicon) || trim($favicon) === '') {
            return null;
        }

        $favicon = trim($favicon);

        // A scheme (https:, data:) or a protocol-relative //host.
        if (preg_match('#^(?:[a-z][a-z0-9+.-]*:|//)#i', $favicon) === 1) {
            return $favicon;
        }

        return '/'.ltrim($favicon, '/');
    }

    /**
     * Absolute URL of the image a page is shared with: the page's own, else
     * social_image. A path is made absolute as the canonical link is, so it
     * is null when there is no origin to do that with.
     */
    public static function socialImage(?string $page = null, bool $staticExport = false): ?string
    {
        $image = $page !== null && trim($page) !== '' ? $page : config('vellum.social_image');

        if (! is_string($image) || trim($image) === '') {
            return null;
        }

        $image = trim($image);

        return self::isOrigin($image) ? $image : self::canonical($image, $staticExport);
    }

    private static function isOrigin(string $value): bool
    {
        return str_starts_with($value, 'http://') || str_starts_with($value, 'https://');
    }

    public static function rawUrl(Document $document): string
    {
        return route('vellum.raw', ['slug' => self::rawSlug($document)]);
    }

    public static function rawSlug(Document $document): string
    {
        $slug = $document->slug === '' ? 'index' : $document->slug;
        $version = $document->version;

        if (
            (bool) config('vellum.versions.enabled')
            && is_string($version)
            && $version !== ''
            && $version !== config('vellum.versions.latest')
        ) {
            return $version.'/'.$slug;
        }

        return $slug;
    }

    public static function source(Document $document): string
    {
        return $document->source();
    }

    public static function editUrl(Document $document): ?string
    {
        $repo = config('vellum.repo');

        // A generated page has no file of its own to edit.
        if (! is_string($repo) || $repo === '' || $document->generated()) {
            return null;
        }

        $contentPath = realpath((string) config('vellum.path'));
        $docPath = realpath($document->path);

        if ($contentPath === false || $docPath === false || ! str_starts_with($docPath, $contentPath)) {
            return null;
        }

        $relative = ltrim(str_replace('\\', '/', substr($docPath, strlen($contentPath))), '/');

        return rtrim($repo, '/').'/'.$relative;
    }

    /**
     * The date shown under a page: frontmatter updated, else git, else none.
     * Never the file mtime, which a checkout or composer install resets.
     */
    /**
     * When the page last changed, for its <time> element: the machine value,
     * the short date shown, and the long one in its tooltip.
     *
     * @return array{iso: string, label: string, long: string}|null
     */
    public static function updated(?string $updated): ?array
    {
        if ($updated === null || $updated === '') {
            return null;
        }

        try {
            $date = Carbon::parse($updated);
        } catch (\Throwable) {
            return null;
        }

        // Written in the app's language, "Nov 14, 2026" and "November 14,
        // 2026" in English.
        $local = $date->copy();
        $local->locale(app()->getLocale());

        return [
            'iso' => $date->toIso8601String(),
            'label' => $local->isoFormat('ll'),
            'long' => $local->isoFormat('LL'),
        ];
    }

    /**
     * About how long the page takes to read, at 220 words a minute. Code
     * blocks are left out: they are scanned or copied, not read.
     */
    public static function readingMinutes(string $html): int
    {
        $prose = preg_replace('/<pre\b.*?<\/pre>/si', ' ', $html) ?? $html;
        $words = str_word_count(html_entity_decode(strip_tags($prose), ENT_QUOTES | ENT_HTML5));

        return (int) max(1, round($words / 220));
    }
}
