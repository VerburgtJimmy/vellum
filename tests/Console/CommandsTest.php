<?php

declare(strict_types=1);

require_once dirname(__DIR__).'/OpenApi/helpers.php';

use Illuminate\Support\Facades\URL;
use Vellum\Cache\FragmentCache;
use Vellum\Content\Document;
use Vellum\Search\SearchDriver;

it('builds all documents via artisan', function (): void {
    $this->writeDoc('index.md', "---\ntitle: Home\n---\nHi");
    $this->writeDoc('guides/one.md', "---\ntitle: One\n---\nOne");

    $this->artisan('vellum:build')
        ->expectsOutputToContain('Compiled 2 documents')
        ->assertSuccessful();

    expect(is_file($this->cachePath().'/pages/index.php'))->toBeTrue()
        ->and(is_file($this->cachePath().'/pages/guides/one.php'))->toBeTrue();
});

it('clears the cache via artisan', function (): void {
    $this->writeDoc('index.md', "---\ntitle: Home\n---\nHi");

    $this->artisan('vellum:build')->assertSuccessful();
    expect(is_file($this->cachePath().'/pages/index.php'))->toBeTrue();

    $this->artisan('vellum:clear')
        ->expectsOutputToContain('Vellum cache cleared')
        ->assertSuccessful();

    expect(is_file($this->cachePath().'/pages/index.php'))->toBeFalse();
});

it('clears the island fragment cache via artisan', function (): void {
    $document = new Document(
        slug: 'index',
        title: 'Home',
        html: '<p>Hi</p>',
        headings: [],
        frontmatter: [],
        path: '/tmp/index.md',
        mtime: 1,
    );

    $cache = new FragmentCache;
    $hits = 0;
    $resolve = function () use (&$hits): string {
        $hits++;

        return 'frag-'.$hits;
    };

    $cache->remember($document, $resolve);

    $this->artisan('vellum:clear')->assertSuccessful();

    expect($cache->remember($document, $resolve))->toBe('frag-2')
        ->and($hits)->toBe(2);
});

it('clears vellum caches from optimize:clear', function (): void {
    $this->writeDoc('index.md', "---\ntitle: Home\n---\nHi");
    $this->artisan('vellum:build')->assertSuccessful();
    expect(is_file($this->cachePath().'/pages/index.php'))->toBeTrue();

    $this->artisan('optimize:clear')->assertSuccessful();

    expect(is_file($this->cachePath().'/pages/index.php'))->toBeFalse();
});

it('installs config stubs and public assets', function (): void {
    $configTarget = config_path('vellum.php');
    $publicTarget = public_path('vendor/vellum');
    $hadConfig = is_file($configTarget);

    if ($hadConfig) {
        unlink($configTarget);
    }

    if (is_dir($publicTarget)) {
        $this->deleteDirectory($publicTarget);
    }

    $this->artisan('vellum:install')
        ->expectsOutputToContain('Vellum installed successfully')
        ->assertSuccessful();

    expect(is_file($configTarget))->toBeTrue()
        ->and(is_file($this->docsPath().'/index.md'))->toBeTrue()
        ->and(is_file($publicTarget.'/vellum.css'))->toBeTrue()
        ->and(is_file($publicTarget.'/vellum.js'))->toBeTrue()
        ->and(is_file($publicTarget.'/inter-latin-wght-normal.woff2'))->toBeTrue()
        ->and(is_file($publicTarget.'/inter-latin-ext-wght-normal.woff2'))->toBeTrue()
        ->and(is_file($publicTarget.'/inter-LICENSE.txt'))->toBeTrue();

    $original = file_get_contents($this->docsPath().'/index.md');
    file_put_contents($this->docsPath().'/index.md', "custom\n");

    $this->artisan('vellum:install')->assertSuccessful();

    expect(file_get_contents($this->docsPath().'/index.md'))->toBe("custom\n");

    $this->artisan('vellum:install', ['--force' => true])->assertSuccessful();

    expect(file_get_contents($this->docsPath().'/index.md'))->not->toBe("custom\n")
        ->and(file_get_contents($this->docsPath().'/index.md'))->toBe($original);

    if (! $hadConfig && is_file($configTarget)) {
        unlink($configTarget);
    }

    if (is_dir($publicTarget)) {
        $this->deleteDirectory($publicTarget);
    }
});

it('exports documents assets and search index for a static host', function (): void {
    $out = sys_get_temp_dir().'/vellum-tests/export-'.$this->fixtureId();

    if (is_dir($out)) {
        $this->deleteDirectory($out);
    }

    config()->set('vellum.export.out', $out);
    config()->set('vellum.export.base_url', '/');

    $this->writeDoc('index.md', "---\ntitle: Home\n---\nHello export");
    $this->writeDoc('guides/one.md', "---\ntitle: One\n---\nGuide body");
    $this->writeDoc('assets/diagram.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>');

    $this->artisan('vellum:export')
        ->expectsOutputToContain('Exported')
        ->assertSuccessful();

    $index = $out.'/docs/index.html';
    $guide = $out.'/docs/guides/one/index.html';
    $asset = $out.'/docs/_vellum/files/assets/diagram.svg';
    $css = $out.'/vendor/vellum/vellum.css';
    $search = $out.'/docs/_vellum/answers.json';

    expect(is_file($index))->toBeTrue()
        ->and(is_file($guide))->toBeTrue()
        ->and(is_file($asset))->toBeTrue()
        ->and(is_file($css))->toBeTrue()
        ->and(is_file($out.'/vendor/vellum/inter-latin-wght-normal.woff2'))->toBeTrue()
        ->and(is_file($out.'/vendor/vellum/inter-latin-ext-wght-normal.woff2'))->toBeTrue()
        ->and(is_file($out.'/vendor/vellum/inter-LICENSE.txt'))->toBeTrue()
        ->and(is_file($search))->toBeTrue();

    $html = file_get_contents($index);
    $guideHtml = file_get_contents($guide);

    expect($html)->not->toBeFalse()
        ->and($html)->toContain('Hello export')
        ->and($html)->toContain('../vendor/vellum/vellum.css')
        ->and($html)->toContain('href="../vendor/vellum/inter-latin-wght-normal.woff2?v=')
        ->and($guideHtml)->not->toBeFalse()
        ->and($guideHtml)->toContain('Guide body')
        ->and($guideHtml)->toContain('../../../vendor/vellum/vellum.css')
        ->and($guideHtml)->toContain('../../../vendor/vellum/vellum.js');

    $rawIndex = $out.'/docs/_vellum/raw/index.md';
    $rawGuide = $out.'/docs/_vellum/raw/guides/one.md';

    expect(is_file($rawIndex))->toBeTrue()
        ->and(is_file($rawGuide))->toBeTrue()
        ->and(file_get_contents($rawIndex))->toContain('Hello export')
        ->and(file_get_contents($rawGuide))->toContain('Guide body')
        ->and($html)->toContain('_vellum/raw/index.md');

    $this->deleteDirectory($out);
});

it('exports only the files the asset route would serve', function (): void {
    $out = sys_get_temp_dir().'/vellum-tests/export-files-'.$this->fixtureId();

    if (is_dir($out)) {
        $this->deleteDirectory($out);
    }

    config()->set('vellum.export.out', $out);

    $this->writeDoc('index.md', "---\ntitle: Home\n---\nHi");
    $this->writeDoc('assets/diagram.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>');
    $this->writeDoc('guide.pdf', '%PDF-1.4');
    $this->writeDoc('.env', 'APP_KEY=secret');
    $this->writeDoc('.vellum/questions/abc.json', '{"questions": []}');
    $this->writeDoc('questions.yml', '- q: test');
    $this->writeDoc('notes.docx', 'draft');

    $this->artisan('vellum:export')->assertSuccessful();

    $files = $out.'/docs/_vellum/files';

    expect(is_file($files.'/assets/diagram.svg'))->toBeTrue()
        ->and(is_file($files.'/guide.pdf'))->toBeTrue()
        ->and(file_exists($files.'/.env'))->toBeFalse()
        ->and(file_exists($files.'/.vellum'))->toBeFalse()
        ->and(file_exists($files.'/questions.yml'))->toBeFalse()
        ->and(file_exists($files.'/notes.docx'))->toBeFalse();

    $this->deleteDirectory($out);
});

it('exports the latest version unprefixed and older versions under /docs/{version}', function (): void {
    $out = sys_get_temp_dir().'/vellum-tests/export-versions-'.$this->fixtureId();

    if (is_dir($out)) {
        $this->deleteDirectory($out);
    }

    config()->set('app.url', 'http://example.com');
    URL::forceRootUrl('http://example.com');
    config()->set('vellum.export.out', $out);
    config()->set('vellum.versions.enabled', true);
    config()->set('vellum.versions.latest', 'v2');
    config()->set('vellum.versions.list', ['v2', 'v1']);

    $this->writeDoc('v2/index.md', "---\ntitle: V2 Home\n---\nVersion two");
    $this->writeDoc('v2/guides/auth.md', "---\ntitle: Auth\n---\nAuth v2");
    $this->writeDoc('v1/index.md', "---\ntitle: V1 Home\n---\nVersion one");

    $this->artisan('vellum:export')->assertSuccessful();

    $latest = $out.'/docs/guides/auth/index.html';
    $redirect = $out.'/docs/v2/guides/auth/index.html';
    $latestIndex = $out.'/docs/index.html';
    $redirectIndex = $out.'/docs/v2/index.html';
    $older = $out.'/docs/v1/index.html';

    expect(is_file($latest))->toBeTrue()
        ->and(is_file($redirect))->toBeTrue()
        ->and(is_file($latestIndex))->toBeTrue()
        ->and(is_file($redirectIndex))->toBeTrue()
        ->and(is_file($older))->toBeTrue();

    $latestHtml = file_get_contents($latest);
    $redirectHtml = file_get_contents($redirect);
    $olderHtml = file_get_contents($older);

    expect($latestHtml)->not->toBeFalse()
        ->and($latestHtml)->toContain('Auth v2')
        ->and($latestHtml)->toContain('data-vellum-version-switcher')
        ->and($latestHtml)->toContain('Latest')
        ->and($latestHtml)->toContain('../../../vendor/vellum/vellum.css')
        ->and($redirectHtml)->not->toBeFalse()
        ->and($redirectHtml)->toContain('http-equiv="refresh"')
        ->and($redirectHtml)->toContain('../../../guides/auth/')
        ->and($redirectHtml)->toContain('<link rel="canonical" href="http://example.com/docs/guides/auth">')
        ->and($olderHtml)->not->toBeFalse()
        ->and($olderHtml)->toContain('Version one');

    $this->deleteDirectory($out);
});

it('drops auth-only pages from the exported search index', function (): void {
    $out = sys_get_temp_dir().'/vellum-tests/export-search-'.$this->fixtureId();

    if (is_dir($out)) {
        $this->deleteDirectory($out);
    }

    config()->set('vellum.export.out', $out);
    config()->set('vellum.search.driver', 'scout');

    $this->writeDoc('index.md', "---\ntitle: Home\n---\nHello export");
    $this->writeDoc('secret.md', "---\ntitle: Secret\naccess: auth\n---\nNope");

    $this->artisan('vellum:export')
        ->expectsOutputToContain('Dropped gated page: secret (access: auth)')
        ->assertSuccessful();

    $html = file_get_contents($out.'/docs/index.html');

    expect($html)->not->toBeFalse()
        ->and(is_file($out.'/docs/_vellum/search.json'))->toBeFalse()
        ->and(is_file($out.'/docs/secret/index.html'))->toBeFalse()
        ->and(is_file($out.'/docs/_vellum/raw/secret.md'))->toBeFalse();

    // The exported pages search the exported index, which a static host
    // serves as a file: an export has no session, so it holds guest pages only.
    $answers = json_decode((string) file_get_contents($out.'/docs/_vellum/answers.json'), true, 512, JSON_THROW_ON_ERROR);

    expect($html)->toContain('data-vellum-search-driver="answers"')
        ->and($html)->toContain('_vellum/answers.json')
        ->and(collect($answers['sections'])->pluck('title')->all())->toContain('Home')
        ->and(collect($answers['sections'])->pluck('title')->all())->not->toContain('Secret')
        ->and($answers)->not->toHaveKey('threshold');

    $this->deleteDirectory($out);
});

it('rebuilds the search index via vellum:index', function (): void {
    $this->writeDoc('index.md', "---\ntitle: Home\n---\nHi");

    $this->artisan('vellum:index')
        ->expectsOutputToContain('Search index rebuilt')
        ->assertSuccessful();

    expect(is_file($this->cachePath().'/answers/answers.json'))->toBeTrue();
});

it('fails vellum:index when scout is configured without laravel/scout', function (): void {
    $this->writeDoc('index.md', "---\ntitle: Home\n---\nHi");
    config()->set('vellum.search.driver', 'scout');

    SearchDriver::$scoutTrait = 'Laravel\\Scout\\Missing';

    try {
        expect(fn () => $this->artisan('vellum:index'))
            ->toThrow(RuntimeException::class, 'laravel/scout is not installed');
    } finally {
        SearchDriver::$scoutTrait = 'Laravel\\Scout\\Searchable';
    }
});

it('republishes the config only when --force is given', function (): void {
    $configTarget = config_path('vellum.php');
    $hadConfig = is_file($configTarget);
    $backup = $hadConfig ? file_get_contents($configTarget) : null;

    // A valid config, so a failure here cannot leave the skeleton app unbootable.
    $edited = "<?php\n\nreturn ['name' => 'Edited by hand'];\n";

    try {
        file_put_contents($configTarget, $edited);

        $this->artisan('vellum:install')
            ->expectsOutputToContain('use --force to overwrite')
            ->assertSuccessful();

        expect(file_get_contents($configTarget))->toBe($edited);

        $this->artisan('vellum:install', ['--force' => true])
            ->expectsOutputToContain('Published config')
            ->assertSuccessful();

        expect(file_get_contents($configTarget))
            ->toBe(file_get_contents(dirname(__DIR__, 2).'/packages/core/config/vellum.php'));
    } finally {
        if ($backup !== null) {
            file_put_contents($configTarget, $backup);
        } elseif (is_file($configTarget)) {
            unlink($configTarget);
        }

        $publicTarget = public_path('vendor/vellum');

        if (is_dir($publicTarget)) {
            $this->deleteDirectory($publicTarget);
        }
    }
});

it('warns when a docs page is shadowed by the changelog route', function (): void {
    // Outside the docs directory, where a real changelog.path points. Inside it,
    // CHANGELOG.md is also discovered as a page and collides with changelog.md on
    // a case-sensitive filesystem.
    $changelog = sys_get_temp_dir().'/vellum-tests/CHANGELOG-'.$this->fixtureId().'.md';
    file_put_contents($changelog, "# Changelog\n\n## [1.0.0] - 2026-01-02\n\n- Shipped\n");
    config()->set('vellum.changelog.path', $changelog);

    $this->writeDoc('index.md', "---\ntitle: Home\n---\nHi");
    $this->writeDoc('changelog.md', "---\ntitle: My Changelog\n---\nMine");

    $this->artisan('vellum:build')
        ->expectsOutputToContain('shadowed by the changelog route')
        ->assertSuccessful();

    unlink($changelog);
});

it('does not warn about a changelog page when the changelog route is off', function (): void {
    config()->set('vellum.changelog', null);

    $this->writeDoc('index.md', "---\ntitle: Home\n---\nHi");
    $this->writeDoc('changelog.md', "---\ntitle: My Changelog\n---\nMine");

    $this->artisan('vellum:build')
        ->doesntExpectOutputToContain('shadowed by the changelog route')
        ->assertSuccessful();
});

it('exports a 404 page at the root with root-relative assets', function (): void {
    $out = sys_get_temp_dir().'/vellum-tests/export-404-'.$this->fixtureId();

    if (is_dir($out)) {
        $this->deleteDirectory($out);
    }

    config()->set('vellum.export.out', $out);
    config()->set('vellum.export.base_url', '/');

    $this->writeDoc('index.md', "---\ntitle: Home\n---\nHello");

    $this->artisan('vellum:export')->assertSuccessful();

    $path = $out.'/404.html';

    expect(is_file($path))->toBeTrue();

    $html = (string) file_get_contents($path);

    // Root-relative, because a host serves this file for URLs at any depth and
    // "../vendor/..." would resolve differently for each one.
    expect($html)->toContain('Page not found')
        ->and($html)->toContain('<meta name="robots" content="noindex">')
        ->and($html)->toContain('"/vendor/vellum/vellum.css')
        ->and($html)->not->toContain('"./vendor/vellum/')
        ->and($html)->not->toContain('"../vendor/vellum/');

    $this->deleteDirectory($out);
});

it('points exported 404 assets at an absolute base url when one is set', function (): void {
    $out = sys_get_temp_dir().'/vellum-tests/export-404-base-'.$this->fixtureId();

    if (is_dir($out)) {
        $this->deleteDirectory($out);
    }

    config()->set('vellum.export.out', $out);
    config()->set('vellum.export.base_url', '/handbook/');

    $this->writeDoc('index.md', "---\ntitle: Home\n---\nHello");

    $this->artisan('vellum:export')->assertSuccessful();

    expect((string) file_get_contents($out.'/404.html'))
        ->toContain('"/handbook/vendor/vellum/vellum.css');

    $this->deleteDirectory($out);
});

it('writes a sitemap at the export root using the export base url', function (): void {
    $out = sys_get_temp_dir().'/vellum-tests/export-sitemap-'.$this->fixtureId();

    if (is_dir($out)) {
        $this->deleteDirectory($out);
    }

    config()->set('app.url', 'https://app.example.com');
    config()->set('vellum.export.out', $out);
    // The export is served from somewhere else, so its base url wins.
    config()->set('vellum.export.base_url', 'https://static.example.com');

    $this->writeDoc('index.md', "---\ntitle: Home\n---\nHi");
    $this->writeDoc('guides/one.md', "---\ntitle: One\nupdated: 2026-09-17\n---\nBody");
    $this->writeDoc('secret.md', "---\ntitle: Secret\naccess: auth\n---\nPrivate");

    $this->artisan('vellum:export')->assertSuccessful();

    $sitemap = $out.'/sitemap.xml';

    expect(is_file($sitemap))->toBeTrue();

    $xml = (string) file_get_contents($sitemap);

    expect($xml)
        ->toContain('<loc>https://static.example.com/docs</loc>')
        ->toContain("<loc>https://static.example.com/docs/guides/one</loc>\n        <lastmod>2026-09-17</lastmod>")
        ->not->toContain('app.example.com')
        ->not->toContain('secret');

    $this->deleteDirectory($out);
});

it('skips the export sitemap when no origin is configured', function (): void {
    $out = sys_get_temp_dir().'/vellum-tests/export-nositemap-'.$this->fixtureId();

    if (is_dir($out)) {
        $this->deleteDirectory($out);
    }

    config()->set('app.url', '');
    config()->set('vellum.export.out', $out);
    config()->set('vellum.export.base_url', '/');

    $this->writeDoc('index.md', "---\ntitle: Home\n---\nHi");

    $this->artisan('vellum:export')
        ->expectsOutputToContain('Skipped sitemap.xml')
        ->assertSuccessful();

    expect(is_file($out.'/sitemap.xml'))->toBeFalse();

    $this->deleteDirectory($out);
});

it('writes llms.txt and llms-full.txt at the export root', function (): void {
    $out = sys_get_temp_dir().'/vellum-tests/export-llms-'.$this->fixtureId();

    if (is_dir($out)) {
        $this->deleteDirectory($out);
    }

    config()->set('app.url', 'https://app.example.com');
    config()->set('vellum.export.out', $out);
    config()->set('vellum.export.base_url', 'https://static.example.com');

    $this->writeDoc('index.md', "---\ntitle: Home\n---\nHello export");
    $this->writeDoc('guides/one.md', "---\ntitle: One\n---\nFirst guide");
    $this->writeDoc('secret.md', "---\ntitle: Secret\naccess: auth\n---\nPrivate");

    $this->artisan('vellum:export')->assertSuccessful();

    $index = (string) file_get_contents($out.'/llms.txt');
    $full = (string) file_get_contents($out.'/llms-full.txt');

    expect($index)
        ->toContain('- [One](https://static.example.com/docs/_vellum/raw/guides/one.md)')
        ->not->toContain('app.example.com')
        ->not->toContain('Secret')
        ->and($full)->toContain('URL: https://static.example.com/docs/guides/one')
        ->toContain('First guide')
        ->not->toContain('Private')
        // The link points at a file the export wrote.
        ->and(is_file($out.'/docs/_vellum/raw/guides/one.md'))->toBeTrue();

    $this->deleteDirectory($out);
});

it('keeps export llms.txt links root-relative without an origin', function (): void {
    $out = sys_get_temp_dir().'/vellum-tests/export-llms-relative-'.$this->fixtureId();

    if (is_dir($out)) {
        $this->deleteDirectory($out);
    }

    config()->set('app.url', '');
    config()->set('vellum.export.out', $out);
    config()->set('vellum.export.base_url', '/handbook/');

    $this->writeDoc('index.md', "---\ntitle: Home\n---\nHi");

    $this->artisan('vellum:export')->assertSuccessful();

    expect((string) file_get_contents($out.'/llms.txt'))
        ->toContain('- [Home](/handbook/docs/_vellum/raw/index.md)');

    $this->deleteDirectory($out);
});

it('skips llms.txt in the export when agents.llms_txt is off', function (): void {
    $out = sys_get_temp_dir().'/vellum-tests/export-nollms-'.$this->fixtureId();

    if (is_dir($out)) {
        $this->deleteDirectory($out);
    }

    config()->set('vellum.agents.llms_txt', false);
    config()->set('vellum.export.out', $out);

    $this->writeDoc('index.md', "---\ntitle: Home\n---\nHi");

    $this->artisan('vellum:export')->assertSuccessful();

    expect(is_file($out.'/llms.txt'))->toBeFalse()
        ->and(is_file($out.'/llms-full.txt'))->toBeFalse();

    $this->deleteDirectory($out);
});

it('asks the questions the docs say search must answer', function (): void {
    $this->writeDoc('commands.md', "---\ntitle: Commands\n---\n## Build\n\nRun the build.\n\n```bash\nphp artisan vellum:build\n```\n");
    file_put_contents($this->docsPath().'/questions.yml', "- q: how do i build the docs\n  page: commands\n  section: build\n- q: nothing answers this\n  page: commands\n  section: gone\n");

    $this->artisan('vellum:build')
        ->expectsOutputToContain('search check: 1 of 1 questions answered in the top 5 (100%)')
        ->expectsOutputToContain('broken question: nothing answers this')
        ->assertSuccessful();
});

it('fails the build when search answers fewer questions than checks.search_min asks for', function (): void {
    config(['vellum.checks.search_min' => 0.9]);
    $this->writeDoc('commands.md', "---\ntitle: Commands\n---\n## Build\n\nRun the build.\n");
    $this->writeDoc('theming.md', "---\ntitle: Theming\n---\n## Radius\n\nRounded corners.\n");
    file_put_contents($this->docsPath().'/questions.yml', "- q: rounded corners\n  page: commands\n  section: build\n");

    $this->artisan('vellum:build')
        ->expectsOutputToContain('below the 90% checks.search_min asks for')
        ->assertFailed();
});

it('fails a strict build on a question whose target is gone', function (): void {
    $this->writeDoc('commands.md', "---\ntitle: Commands\n---\n## Build\n\nRun the build.\n");
    file_put_contents($this->docsPath().'/questions.yml', "- q: how do i build the docs\n  page: commands\n  section: gone\n");

    $this->artisan('vellum:build')->assertSuccessful();
    $this->artisan('vellum:build --strict')->assertFailed();
});

it('runs the questions on demand when checks.search is off', function (): void {
    config(['vellum.checks.search' => false]);
    $this->writeDoc('commands.md', "---\ntitle: Commands\n---\n## Build\n\nRun the build.\n");
    file_put_contents($this->docsPath().'/questions.yml', "- q: how do i build the docs\n  page: commands\n  section: build\n");

    $this->artisan('vellum:build')->doesntExpectOutputToContain('search check')->assertSuccessful();
    $this->artisan('vellum:build --check-search')->expectsOutputToContain('search check: 1 of 1')->assertSuccessful();
});

it('keeps canonical and og:url absolute in an export, matching the sitemap', function (string $baseUrl): void {
    $out = sys_get_temp_dir().'/vellum-tests/export-canonical-'.$this->fixtureId();

    if (is_dir($out)) {
        $this->deleteDirectory($out);
    }

    config()->set('app.url', 'https://example.com');
    config()->set('vellum.export.out', $out);
    config()->set('vellum.export.base_url', $baseUrl);

    $this->writeDoc('index.md', "---\ntitle: Home\n---\nHi");
    $this->writeDoc('guides/one.md', "---\ntitle: One\n---\nGuide body");

    $this->artisan('vellum:export')->assertSuccessful();

    $html = (string) file_get_contents($out.'/docs/guides/one/index.html');

    expect($html)->toContain('<link rel="canonical" href="https://example.com/docs/guides/one">')
        ->and($html)->toContain('<meta property="og:url" content="https://example.com/docs/guides/one">')
        ->and((string) file_get_contents($out.'/sitemap.xml'))->toContain('<loc>https://example.com/docs/guides/one</loc>');
})->with(['/', 'https://example.com']);

it('keeps the shared image absolute in an export', function (): void {
    $out = sys_get_temp_dir().'/vellum-tests/export-image-'.$this->fixtureId();

    if (is_dir($out)) {
        $this->deleteDirectory($out);
    }

    config()->set('app.url', 'https://example.com');
    config()->set('vellum.export.out', $out);
    config()->set('vellum.social_image', '/images/card.png');

    $this->writeDoc('index.md', "---\ntitle: Home\n---\nHi");

    $this->artisan('vellum:export')->assertSuccessful();

    expect((string) file_get_contents($out.'/docs/index.html'))
        ->toContain('<meta property="og:image" content="https://example.com/images/card.png">')
        ->toContain('<meta name="twitter:image" content="https://example.com/images/card.png">');
});

it('removes what an earlier export published and this one does not, and nothing else', function (): void {
    $out = sys_get_temp_dir().'/vellum-tests/export-stale-'.$this->fixtureId();

    if (is_dir($out)) {
        $this->deleteDirectory($out);
    }

    config()->set('vellum.export.out', $out);

    $this->writeDoc('index.md', "---\ntitle: Home\n---\nHi");
    $plans = $this->writeDoc('plans.md', "---\ntitle: Plans\n---\nThe plan");
    $this->writeDoc('old.md', "---\ntitle: Old\n---\nOld page");

    $this->artisan('vellum:export')->assertSuccessful();

    expect(is_file($out.'/docs/plans/index.html'))->toBeTrue()
        ->and(is_file($out.'/docs/old/index.html'))->toBeTrue();

    file_put_contents($out.'/CNAME', 'docs.example.com');
    file_put_contents($plans, "---\ntitle: Plans\naccess: auth\n---\nThe plan");
    unlink($this->docsPath().'/old.md');

    $this->artisan('vellum:export')->assertSuccessful();

    expect(is_file($out.'/docs/plans/index.html'))->toBeFalse()
        ->and(is_file($out.'/docs/_vellum/raw/plans.md'))->toBeFalse()
        ->and(is_dir($out.'/docs/old'))->toBeFalse()
        ->and(is_file($out.'/docs/index.html'))->toBeTrue()
        ->and(is_file($out.'/CNAME'))->toBeTrue();

    $this->deleteDirectory($out);
});

it('only strips app.url where it is the origin of a link', function (): void {
    $out = sys_get_temp_dir().'/vellum-tests/export-origin-'.$this->fixtureId();

    if (is_dir($out)) {
        $this->deleteDirectory($out);
    }

    config()->set('app.url', 'https://example.com');
    config()->set('vellum.export.out', $out);

    $this->writeDoc('index.md', "---\ntitle: Home\n---\nSee [pricing](https://example.com.au/pricing) and https://example.com/about in prose.");

    $this->artisan('vellum:export')->assertSuccessful();

    $html = (string) file_get_contents($out.'/docs/index.html');

    expect($html)->toContain('href="https://example.com.au/pricing"')
        ->and($html)->toContain('>https://example.com/about<');

    $this->deleteDirectory($out);
});

it('points exported search at the index and pages where the export is hosted', function (): void {
    $out = sys_get_temp_dir().'/vellum-tests/export-search-base-'.$this->fixtureId();

    if (is_dir($out)) {
        $this->deleteDirectory($out);
    }

    config()->set('vellum.export.out', $out);
    config()->set('vellum.export.base_url', '/handbook/');

    $this->writeDoc('index.md', "---\ntitle: Home\n---\nHi");
    $this->writeDoc('guides/one.md', "---\ntitle: One\n---\nGuide body");

    $this->artisan('vellum:export')->assertSuccessful();

    $html = (string) file_get_contents($out.'/docs/guides/one/index.html');

    // Script data is not rewritten, so the dialog reads both from attributes.
    expect($html)->toContain('data-vellum-search-url="/handbook/docs/_vellum/answers.json"')
        ->and($html)->toMatch('/data-vellum-search-home="[^"]*docs"/')
        ->and($html)->toContain('static: true');

    $this->deleteDirectory($out);
});

it('exports the page an OAuth provider returns a reader to, where the pages say it is', function (): void {
    $out = $this->cachePath().'/export-oauth';
    config()->set('vellum.export.out', $out);
    config()->set('vellum.export.base_url', '/');
    $this->writeDoc('index.md', "---\ntitle: Home\n---\nHi");
    enableOpenApi($this->cachePath(), apiSpec());

    $this->artisan('vellum:export')->assertSuccessful();

    expect(file_get_contents($out.'/docs/_vellum/oauth/index.html'))->toContain('vellum-oauth')
        ->and(file_get_contents($out.'/docs/api/index.html'))->toContain('data-vellum-oauth-callback="../../docs/_vellum/oauth/"');
});
