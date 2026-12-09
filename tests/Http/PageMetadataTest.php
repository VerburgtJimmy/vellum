<?php

declare(strict_types=1);

use Vellum\Http\DocsView;

beforeEach(function (): void {
    config()->set('app.url', 'https://docs.example.com');
    config()->set('vellum.name', 'Vellum');
});

it('emits a canonical link and open graph tags for a page', function (): void {
    $this->writeDoc('index.md', "---\ntitle: Home\n---\nHi");
    $this->writeDoc('guides/deploy.md', "---\ntitle: Deploy\ndescription: Ship it safely.\n---\nBody");

    $html = (string) $this->get('/docs/guides/deploy')->assertOk()->getContent();

    expect($html)
        ->toContain('<link rel="canonical" href="https://docs.example.com/docs/guides/deploy">')
        ->toContain('<meta property="og:url" content="https://docs.example.com/docs/guides/deploy">')
        ->toContain('<meta property="og:title" content="Deploy · Vellum">')
        ->toContain('<meta property="og:description" content="Ship it safely.">')
        ->toContain('<meta property="og:site_name" content="Vellum">')
        ->toContain('<meta property="og:type" content="article">')
        ->toContain('<meta name="twitter:card" content="summary">')
        ->toContain('<meta name="twitter:title" content="Deploy · Vellum">');
});

it('points the index canonical at the docs root', function (): void {
    $this->writeDoc('index.md', "---\ntitle: Vellum\n---\nHi");

    $html = (string) $this->get('/docs')->assertOk()->getContent();

    expect($html)->toContain('<link rel="canonical" href="https://docs.example.com/docs">');
});

it('does not repeat the site name when the page title already is it', function (): void {
    $this->writeDoc('index.md', "---\ntitle: Vellum\n---\nHi");

    $html = (string) $this->get('/docs')->assertOk()->getContent();

    expect($html)->toContain('<title>Vellum</title>')
        ->and($html)->not->toContain('Vellum · Vellum');
});

it('still suffixes the site name on every other page', function (): void {
    $this->writeDoc('index.md', "---\ntitle: Vellum\n---\nHi");
    $this->writeDoc('search.md', "---\ntitle: Search\n---\nBody");

    expect((string) $this->get('/docs/search')->assertOk()->getContent())
        ->toContain('<title>Search · Vellum</title>');
});

it('omits the canonical link when app.url is not an origin', function (string $url): void {
    config()->set('app.url', $url);
    $this->writeDoc('index.md', "---\ntitle: Home\n---\nHi");

    $html = (string) $this->get('/docs')->assertOk()->getContent();

    expect($html)->not->toContain('rel="canonical"')
        ->and($html)->not->toContain('og:url');
})->with(['', '/', 'localhost', './docs']);

it('marks the 404 page noindex and gives it no canonical', function (): void {
    $this->writeDoc('index.md', "---\ntitle: Home\n---\nHi");

    $html = (string) $this->get('/docs/nope')->assertNotFound()->getContent();

    expect($html)->toContain('<meta name="robots" content="noindex">')
        ->and($html)->toContain('<title>Page not found · Vellum</title>')
        ->and($html)->not->toContain('rel="canonical"');
});

it('prefers the export base url for canonical when it names an origin', function (): void {
    config()->set('vellum.export.base_url', 'https://static.example.com');

    expect(DocsView::canonical('/docs/a', staticExport: true))
        ->toBe('https://static.example.com/docs/a')
        ->and(DocsView::canonical('/docs/a'))
        ->toBe('https://docs.example.com/docs/a');
});

it('falls back to app.url when the export base url is only a path', function (): void {
    config()->set('vellum.export.base_url', '/');

    expect(DocsView::canonical('/docs/a', staticExport: true))
        ->toBe('https://docs.example.com/docs/a');
});

it('collapses the title through the helper', function (string $title, string $expected): void {
    expect(DocsView::pageTitle($title))->toBe($expected);
})->with([
    ['Vellum', 'Vellum'],
    ['Deploy', 'Deploy · Vellum'],
    ['', 'Vellum'],
    ['  Vellum  ', 'Vellum'],
]);

it('does not version-prefix the changelog canonical when versions are off', function (): void {
    // A 'latest' left behind in config must not leak into URLs once the
    // feature is switched off: /docs/v2/changelog is not a route.
    config()->set('vellum.versions', [
        'enabled' => false,
        'latest' => 'v2',
        'list' => ['v2', 'v1'],
        'labels' => [],
    ]);

    $path = sys_get_temp_dir().'/vellum-tests/changelog-'.$this->fixtureId().'.md';
    file_put_contents($path, "# Changelog\n\n## [0.1.0] - 2026-09-11\n\n- First release\n");
    config()->set('vellum.changelog', ['path' => $path, 'unreleased' => false]);

    $this->writeDoc('index.md', "---\ntitle: Home\n---\nHi");

    $html = (string) $this->get('/docs/changelog')->assertOk()->getContent();

    expect($html)
        ->toContain('<link rel="canonical" href="https://docs.example.com/docs/changelog">')
        ->not->toContain('/docs/v2/changelog');

    unlink($path);
});

it('puts the canonical on route.domain, the host that serves the docs', function (): void {
    config()->set('app.url', 'https://example.com');
    config()->set('vellum.route.domain', 'docs.example.com');

    expect(DocsView::canonical('/docs/why'))->toBe('https://docs.example.com/docs/why')
        ->and(DocsView::canonical('/docs'))->toBe('https://docs.example.com/docs');

    config()->set('vellum.route.domain', '{account}.example.com');

    expect(DocsView::canonical('/docs/why'))->toBe('https://example.com/docs/why');

    config()->set('vellum.route.domain', 'docs.example.com');
    config()->set('vellum.export.base_url', 'https://acme.github.io/docs-site');

    expect(DocsView::canonical('/docs/why', staticExport: true))->toBe('https://acme.github.io/docs-site/docs/why');
});

it('sets no favicon unless one is configured', function (): void {
    $this->writeDoc('index.md', "---\ntitle: Home\n---\nHi");

    expect((string) $this->get('/docs')->assertOk()->getContent())
        ->toContain('<link rel="icon" href="data:,">');
});

it('links the configured favicon, from the site root unless it is a url', function (string $favicon, string $href): void {
    config()->set('vellum.favicon', $favicon);
    $this->writeDoc('index.md', "---\ntitle: Home\n---\nHi");

    expect((string) $this->get('/docs')->assertOk()->getContent())
        ->toContain('<link rel="icon" href="'.$href.'">')
        ->not->toContain('href="data:,"');
})->with([
    ['/favicon.svg', '/favicon.svg'],
    ['favicon.ico', '/favicon.ico'],
    ['https://cdn.example.com/icon.png', 'https://cdn.example.com/icon.png'],
]);

it('shares no image unless one is configured', function (): void {
    $this->writeDoc('index.md', "---\ntitle: Home\n---\nHi");

    expect((string) $this->get('/docs')->assertOk()->getContent())
        ->toContain('<meta name="twitter:card" content="summary">')
        ->not->toContain('og:image')
        ->not->toContain('twitter:image');
});

it('shares the configured image as an absolute url with a large card', function (string $image, string $url): void {
    config()->set('vellum.social_image', $image);
    $this->writeDoc('index.md', "---\ntitle: Home\n---\nHi");

    expect((string) $this->get('/docs')->assertOk()->getContent())
        ->toContain('<meta property="og:image" content="'.$url.'">')
        ->toContain('<meta name="twitter:image" content="'.$url.'">')
        ->toContain('<meta name="twitter:card" content="summary_large_image">');
})->with([
    ['/images/card.png', 'https://docs.example.com/images/card.png'],
    ['images/card.png', 'https://docs.example.com/images/card.png'],
    ['https://cdn.example.com/card.png', 'https://cdn.example.com/card.png'],
]);

it('lets a page share an image of its own', function (): void {
    config()->set('vellum.social_image', '/images/card.png');
    $this->writeDoc('index.md', "---\ntitle: Home\n---\nHi");
    $this->writeDoc('deploy.md', "---\ntitle: Deploy\nimage: /images/deploy.png\n---\nBody");

    expect((string) $this->get('/docs/deploy')->assertOk()->getContent())
        ->toContain('<meta property="og:image" content="https://docs.example.com/images/deploy.png">')
        ->toContain('<meta name="twitter:image" content="https://docs.example.com/images/deploy.png">')
        ->not->toContain('card.png')
        ->and((string) $this->get('/docs')->assertOk()->getContent())
        ->toContain('<meta property="og:image" content="https://docs.example.com/images/card.png">');
});

it('shares the configured image on pages that are not documents', function (): void {
    config()->set('vellum.social_image', '/images/card.png');
    $this->writeDoc('index.md', "---\ntitle: Home\n---\nHi");

    expect((string) $this->get('/docs/nope')->assertNotFound()->getContent())
        ->toContain('<meta property="og:image" content="https://docs.example.com/images/card.png">');
});

it('leaves out an image path when app.url is not an origin', function (): void {
    config()->set('app.url', '');
    config()->set('vellum.social_image', '/images/card.png');
    $this->writeDoc('index.md', "---\ntitle: Home\n---\nHi");

    expect((string) $this->get('/docs')->assertOk()->getContent())
        ->toContain('<meta name="twitter:card" content="summary">')
        ->not->toContain('og:image')
        ->not->toContain('twitter:image');
});
