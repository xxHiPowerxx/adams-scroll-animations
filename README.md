# Adams Scroll Animations

A lightweight WordPress plugin that lets any Gutenberg block opt into a scroll-triggered entrance animation, configured entirely from the block inspector — no theme edits, no page builder, no JavaScript knowledge required.

Built to be portable across WordPress projects. Zero dependencies on any specific theme or plugin.

## What it does

- Adds a **"Scroll Animation"** panel to the block inspector for every block type in the editor
- Each block can independently enable an animation, choose its type, and choose a delay
- On the frontend, the animation fires once when the block scrolls into view, using `IntersectionObserver`
- Respects `prefers-reduced-motion` — users with that OS/browser setting see content immediately, with no animation

## Animation types

| Animation | Effect |
|-----------|--------|
| Fade in | Opacity transitions from 0 to 1 |
| Slide up | Slides up into place while fading in |
| Slide left | Slides in from the right while fading in |
| Slide right | Slides in from the left while fading in |

## The animation config schema

Both config surfaces — per-block (the inspector panel) and selector groups (the settings page) — share one canonical schema:

| Field | Type | Notes |
|-------|------|-------|
| `selectors` | string[] | Selector groups only. A block omits this; the block itself is the target. |
| `animation` | string | `fade-in` \| `slide-up` \| `slide-left` \| `slide-right` |
| `trigger` | string | `scroll` (animate when the element/group enters view) or `dom-ready` (animate at page load) |
| `delay` | int | Base delay in ms before the element/group starts |
| `stagger` | bool | Cascade matched elements in one after another |
| `staggerIncrement` | int | ms between elements, no cap |
| `minWidth` | int\|null | Optional px — gates the whole group/block via `matchMedia` |
| `maxWidth` | int\|null | Optional px |

### Behavior guarantees

- **Group-anchored stagger.** For a `scroll`-trigger group with `stagger` on, the clock starts when the *first* element of the group crosses the viewport threshold. Every matched element then animates in at `staggerIncrement` intervals from that single moment, in **document order**. For `dom-ready`, the clock starts at DOM ready.
- **Media gating is evaluated once, at apply time** (page load) — not re-evaluated on resize/rotation.
- **Above-the-viewport elements always reveal.** Any `scroll`-trigger element already scrolled past on load is shown immediately, so it can never be stuck hidden waiting for a scroll that will not bring it back into view.
- **Block config wins over selector groups.** If a block config and a settings-group selector both match the same element, the block config applies and the group pass skips it.

## Installation

1. Upload the `adams-scroll-animations` folder to `wp-content/plugins/`
2. Activate **Adams Scroll Animations** from the WordPress Plugins screen
3. No configuration needed — the inspector panel appears automatically on every block

## Usage in the editor

1. Select any block (heading, paragraph, group, image, etc.)
2. Open the block settings sidebar (gear icon)
3. Expand the **Scroll Animation** panel
4. Toggle **Enable scroll animation** on
5. Choose an **Animation** type and an optional **Delay**
6. Save/update the page — the animation is live on the frontend immediately

The editor canvas itself does not preview the animation (blocks stay fully visible and editable while editing). Preview on the live site or in the block preview pane.

## How it works (architecture)

- **Editor:** two JS filters — `blocks.registerBlockType` injects the animation attributes into every block's attribute schema; `editor.BlockEdit` adds the inspector panel. No build step — plain JS using WordPress globals (`wp.element`, `wp.blocks`, `wp.hooks`, etc.).
- **Storage:** animation settings are saved as block attributes inside the block comment delimiters (e.g. `<!-- wp:heading {"adamsScrollEnabled":true,...} -->`) — never written into the saved block markup itself, so there is no risk of Gutenberg block-validation errors.
- **Frontend rendering:** a PHP `render_block` filter reads the block's attributes at render time and injects `data-adams-scroll`, `data-adams-animation`, and `data-adams-delay` attributes onto the block's outer HTML tag.
- **Frontend behavior:** a small vanilla JS file observes every `[data-adams-scroll]` element with `IntersectionObserver` and adds an `.adams-is-visible` class once it scrolls into view. CSS handles the actual animation via `opacity`/`transform` transitions, keyed off `[data-adams-animation]` and `[data-adams-delay]`.

## Selector groups (for markup with no block attributes)

Some markup has no per-block attributes to toggle — most commonly dynamic blocks that render repeated inner content in a single batch (e.g. WooCommerce's product-collection block renders every product card as one chunk of HTML per page render, not as separately parsed Gutenberg blocks). For these cases, use a **selector group**: a set of CSS selectors plus the shared animation config.

### Settings page (no code)

Go to **Scroll Animations** in the wp-admin menu. Add a group, list one or more CSS selectors, pick the animation/trigger/delay/stagger/media-width settings, and save. Groups are stored in the `adams_scroll_groups` option. Use the **Duplicate** button to clone a group (handy for interleaving two staggered passes over the same markup).

### Filter (code, optional)

The legacy `adams_scroll_selector_groups` PHP filter still works and is merged in alongside admin-defined groups, so a consuming site can ship code-defined groups in a small site-specific file:

```php
add_filter( 'adams_scroll_selector_groups', function( $groups ) {
	$groups[] = [
		'selector'         => '.my-repeated-card',  // single selector (legacy flat shape)
		'animation'        => 'slide-up',
		'delay'            => 0,
		'staggerIncrement' => 75,                    // > 0 implies stagger on
	];
	return $groups;
} );
```

Both sources are normalized into the canonical schema and feed the same frontend logic. The frontend matches selectors on page load and again on any DOM mutation (so cards inserted or re-rendered after the initial load — common with WooCommerce blocks — are still caught), and all timing/gating is applied client-side per the schema above.

## Releasing updates

This plugin is versioned independently and consumed by other repositories as a Git submodule. See the consuming repository's own documentation for its specific submodule-bump procedure. In general:

1. Make changes, bump the `Version:` header in `adams-scroll-animations.php`
2. Commit and tag the release (e.g. `git tag 1.1.0 && git push --tags`)
3. In any consuming repo, update the submodule reference to the new tag and commit that bump as a plugin-update commit

## License

GPL-2.0+
