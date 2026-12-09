<?php

declare(strict_types=1);

use Vellum\View\Theme;

it('resolves a known palette regardless of case', function (): void {
    config()->set('vellum.theme.preset', 'Ocean');

    expect(Theme::preset())->toBe('ocean');
});

it('ships three named colour presets', function (): void {
    expect(Theme::PRESETS)->toHaveCount(3)
        ->and(Theme::PRESETS)->toBe(['neutral', 'ocean', 'laravel']);
});

it('falls back to neutral when the preset is missing or unknown', function (): void {
    config()->set('vellum.theme.preset', null);
    expect(Theme::preset())->toBe('neutral');

    config()->set('vellum.theme.preset', 'paper');
    expect(Theme::preset())->toBe('neutral');
});

it('uses the bundled font unless the system font is chosen', function (): void {
    config()->set('vellum.theme.font', null);
    expect(Theme::font())->toBe('inter');

    config()->set('vellum.theme.font', ' System ');
    expect(Theme::font())->toBe('system');

    config()->set('vellum.theme.font', 'comic-sans');
    expect(Theme::font())->toBe('inter');
});

it('reads one accent colour for both modes', function (): void {
    config()->set('vellum.theme.accent', '#e32c03');

    expect(Theme::accent())->toBe([
        'light' => ['color' => '#e32c03', 'foreground' => '#ffffff'],
        'dark' => ['color' => '#e32c03', 'foreground' => '#ffffff'],
    ]);
});

it('reads a per-mode accent and picks a readable label', function (): void {
    config()->set('vellum.theme.accent', ['light' => '#1d4ed8', 'dark' => '#bfdbfe']);

    $accent = Theme::accent();

    expect($accent['light']['foreground'])->toBe('#ffffff')
        ->and($accent['dark']['foreground'])->toBe('#171717');
});

it('ignores an accent it cannot parse', function (): void {
    config()->set('vellum.theme.accent', 'rebeccapurple');
    expect(Theme::accent())->toBeNull();

    config()->set('vellum.theme.accent', null);
    expect(Theme::accent())->toBeNull();
});
