---
title: Theming
description: Three contrast-tested presets, a brand accent, corner radius, and a light, dark or system default.
---

```php
'theme' => [
    'preset' => 'neutral',
    'primary' => null,
    'accent' => null,
    'radius' => '0.5rem',
    'default' => 'system',
    'font' => 'inter',
],
```

## Presets

| Preset | Notes |
| --- | --- |
| `neutral` | The default grey, with no tint. `primary` (an oklch hue) tints it and only applies to this preset. |
| `ocean` | Cool blue page and a deep navy accent, with a near-black navy dark mode. |
| `laravel` | The laravel.com colours: warm sand neutrals and the Laravel red. |

An unknown preset name falls back to `neutral`.

Every preset defines the same set of tokens and is contrast-tested in light and dark mode.
See [Surfaces](#surfaces) and [Contrast](#contrast).

:::note
0.5 removed nine presets: `black`, `vitepress`, `dusk`, `catppuccin`, `purple`, `solar`,
`emerald`, `ruby` and `aspen`. A config that still names one falls back to `neutral`. Most of these presets only changed the
accent colour, which you can now set on any preset with `accent`.
:::

## Surfaces

Every preset uses the same three surface layers in both modes:

| Token | Used for | Position |
| --- | --- | --- |
| `--background` | prose | the canvas, at the light or dark extreme |
| `--card` | sidebar, tab groups, the next-page card, popovers | one step toward mid-grey |
| `--muted` | code blocks, code tabs, table headers, image mats, step markers | a second step |

Each layer steps away from the canvas in one direction: darker in light mode and lighter
in dark mode. The reading surface stays the cleanest part of the page, and nested elements
go one step deeper, so a code block among the prose of a tab group sits below the group. The contrast
test checks both the direction and the order.

## Accent

`accent` recolours links, buttons and the focus ring on any preset. Set one colour for
both modes, or one per mode:

```php
'accent' => '#7c3aed',
```

```php
'accent' => [
    'light' => '#1d4ed8',
    'dark' => '#bfdbfe',
],
```

Hex, `hsl()` and `oklch()` values are accepted. The button label colour is derived from
the accent: a light accent gets dark text and a dark accent gets white text. A value that
cannot be parsed is ignored and the page renders with the preset's own colours.

`primary` is the older option and still works, but it only sets an oklch hue on
`neutral`. Use `accent` instead.

## Contrast

Every shipped preset meets WCAG AA (4.5:1) in both modes for:

- body text on the page background
- secondary text (sidebar items, breadcrumbs, table of contents, page meta)
- link and accent text
- button labels on a filled button

Syntax highlighting uses one palette for light mode and one for dark, shared by every
preset. Each token colour clears 4.5:1 on every preset's code surface, so a preset changes
the code block background and leaves the token colours alone.

`tests/View/PresetContrastTest.php` reads the shipped stylesheets and fails if a palette
change drops below these ratios. A custom `accent` is not covered by that test, so choose
one that clears 4.5:1 against your page background.

## Default mode

`default` sets the mode a first-time reader gets: `light`, `dark` or `system`, which
follows the operating system. Readers can change it from the theme menu. Their choice is
stored in `localStorage` and takes precedence over this setting from then on.

## Radius

`radius` sets the `--radius` CSS variable on the document. The rounded corners of the
layout are derived from it, so cards, buttons, code blocks and the search dialog change
together. Only a few small inline details, such as inline code and task checkboxes, keep a
fixed radius. Any CSS length works.

Surfaces such as code blocks, tab groups, cards, tables and the search dialog are rounded
4px past `radius`. Anything set inside a surface, like the method label in the endpoint bar
of an API reference page, follows the surface's curve: its radius is the surface's less the
gap between them, so the two corners nest evenly at any `radius`.

```php
'radius' => '0.25rem',
```

## Fonts

`font` is `inter` by default: Inter, bundled with the package, so no page asks another
host for it. `system` uses the reader's own UI font. A layout published from an earlier
release keeps the system font until it is published again.

The bundled files cover the Latin script, including the accented letters of languages such
as Polish, Czech and Turkish. The extra letters are a second file, fetched only by a page
that uses them. Other scripts, such as Cyrillic and Greek, and some Vietnamese letters use
the reader's system font.

```php
'font' => 'system',
```

`fonts` is a top-level config key, separate from `theme`. Its value is added to the layout
head as raw HTML, so you can load a web font without publishing the layout:

```php
'fonts' => '<link rel="stylesheet" href="https://example.com/brand.css">',
```

Loading the font does not apply it. Set the family in a stylesheet the layout already
loads, or add a `<style>` block to the same value. Either wins over `font`; set `font` to
`system` too, so Inter is not preloaded for nothing:

```php
'fonts' => '<link rel="stylesheet" href="https://example.com/brand.css">'
    .'<style>body { font-family: Brand, sans-serif }</style>',
```

## Where search sits

`layout.search` is either `sidebar` (the default, which also removes the top header) or
`header`.

With `sidebar`, the site name, the version switcher, search and the button that collapses the
sidebar are all in the sidebar. With `header`, they move to a bar across the top, and the
sidebar holds only the navigation.

## Table of contents

The table of contents beside each page comes in two styles. Choose one with
`layout.toc`, or set `VELLUM_LAYOUT_TOC`:

```php
'layout' => [
    'toc' => 'window', // or 'line'
],
```

`window` is the default. One highlight sits behind every entry whose section is on screen,
so it shows how much of the page you are looking at. As you scroll, its edges hold on to
whole entries and spring to the next one when a section leaves the screen or a new one
comes onto it. Nested entries hang from a guide line.

![The window style: one highlight behind the sections on screen](images/toc-window.png)

`line` draws a line beside the entries and lights the part next to the sections on
screen, bending in and out with nested entries.

![The line style: a line lit beside the sections on screen](images/toc-line.png)

In both styles, a step from a [steps](/docs/components/steps) block shows its number, filled
while the step is on screen. In the line style the numbers sit on the line.
