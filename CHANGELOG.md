# Changelog

All notable changes to `devletes/filament-lineage` will be documented in this file.

## [Unreleased]

### Changed

- Requires PHP 8.3 or later. Filament versions that still install on PHP 8.2 have known security advisories, so Composer blocks them.

## [1.0.0] - 2026-10-26

First stable release.

### Added

- `TreeEntry`: an infolist entry that draws any hierarchy with a parent as a pannable, zoomable canvas — org charts, category trees, anything with a `parent_id`.
- Records from a collection, an array or a closure, as models or plain arrays; parents from `parentKey()` or `parentUsing()`, which may return a key or a model; `recordKey()` to namespace keys when a tree mixes several kinds of record.
- Cards are one shared `nodeSchema()` of ordinary Filament entries, rendered server-side; `nodeUrl()` makes a whole card a link.
- A contour-packed Reingold–Tilford layout over fixed-size cards (`nodeWidth()`, `nodeHeight()`, `nodeGap()`), so a deep branch tucks in beside a wide one and layout needs no measuring pass.
- Vertical or `horizontal()` orientation, with the collapse toggle on whichever edge the tree grows from.
- Collapsible branches, `initialDepth()` to open only the first few levels, and expand all / collapse all; cards in a collapsed branch are never mounted.
- Pan, wheel and pinch zoom around the cursor, fit-to-view, and a minimap showing where the visible area sits.
- Self-references, parents outside the set and cycles are repaired by demoting the node to a root, so every record still draws.
- Avatar helpers (`fi-lineage-avatar`, `fi-lineage-avatar-fallback`, `fi-lineage-bleed`) for content that straddles a card's edge.
- Themed off Filament's palette in light and dark, with `--fi-lineage-*` variables to override. Translatable, with publishable config, views and language files.
- Supports PHP 8.2+, Filament 5, and Laravel 12 and 13, tested in CI on each.
