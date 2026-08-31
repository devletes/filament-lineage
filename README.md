# Lineage

Hierarchies as a canvas for Filament — org charts, category trees, anything with a parent. Cards are an infolist, laid out and drawn natively in Livewire and Alpine.

```php
use Devletes\Lineage\Infolists\Components\TreeEntry;

TreeEntry::make('chart')
    ->records(fn () => User::query()->where('active', true)->with('manager')->get())
    ->parentKey('manager_id')
    ->nodeUrl(fn (User $record) => UserResource::getUrl('view', ['record' => $record]))
    ->nodeSchema([
        TextEntry::make('name')->hiddenLabel()->weight(FontWeight::SemiBold),
        TextEntry::make('title')->hiddenLabel()->color('gray'),
    ]);
```

## Where this sits next to Circuit

| | |
|---|---|
| **[Circuit](https://github.com/devletes/filament-circuit)** | An editable DAG. The connections *are* the data — a user draws them and they are saved. |
| **Lineage** | A read-only hierarchy *derived* from your records. One parent per node, no drawing. |

If someone should be able to draw the edges, you want Circuit. If the edges fall out of a `manager_id`, you want this.

## Node size is fixed, deliberately

Every card is the same size, declared up front:

```php
->nodeWidth(240)->nodeHeight(96)
```

That single constraint is what keeps the package small. Layout becomes arithmetic over known constants — no render → measure → reposition cycle, no `ResizeObserver`, no layout shift on first paint, and collapsing a branch is a pure recompute with no round trip.

It does not, however, remove the need for the contour step in Reingold–Tilford. Subtrees are laid out in their own coordinates and then slid together by the worst overlap across the depths they actually share, so a deep narrow branch tucks in beside a shallow wide one rather than reserving columns for its full width. Skip that and a node with three children pushes its siblings three columns apart, leaving a gap the row below could have filled. What uniform sizing buys is the *shape* of the contour: a plain min/max per depth, rather than the threaded outline `d3-flextree` needs to track variable-size boxes.

The trade is that content has to fit its box — the layout has no measuring pass to notice a card that grew, so keep node schemas short and lean on `lineClamp()`. Node schemas render with their gap collapsed for the same reason; a schema's default spacing will overflow a fixed-height card on its own.

### Breaking the box on purpose

Sometimes you *want* content outside the card — an avatar straddling the top edge, with the connector from the parent ending behind it. Edges are drawn beneath the cards, so a circle with a ring in the card's own colour masks the join.

A `ViewEntry` renders its partial with no entry wrapper around it, which is what you want here — nothing to clip the overhang:

```php
ViewEntry::make('avatar')->view('org-chart.avatar')
```

```blade
<div class="fi-lineage-avatar">
    <x-filament::avatar :src="$getState()" size="lg" />
</div>
```

`fi-lineage-avatar` carries the geometry: it rises by its overhang plus the card's own padding, and rings whatever it wraps in `--fi-lineage-node-bg`. Override `--fi-lineage-avatar-overhang` to change how far it stands proud. For records with no picture, `fi-lineage-avatar-fallback` is a matching disc for initials, coloured from the panel's primary — override `--fi-lineage-avatar-bg` and `--fi-lineage-avatar-color` to take it elsewhere. Give the row enough `nodeGap()` to hold whatever overhangs.

If the content has to be a `TextEntry` instead, mark it `fi-lineage-bleed`. Filament's text item is a `-webkit-box` with `overflow: hidden` (its line-clamp machinery) and clips overhang by default; the class frees it. Opt-in per entry rather than global, because freeing every entry's overflow would break `lineClamp()` everywhere.

## Broken hierarchies

Real reporting data arrives broken, and none of it should take a page down. Three cases are repaired before anything is drawn, each demoted to a root so the record still appears:

- a node pointing at itself
- a node pointing at an id that is not in the set — filtered out, soft-deleted, outside the tenant
- a genuine cycle, A reports to B reports to A

## Options

| Method | Default | |
|---|---|---|
| `records()` | — | A flat collection, not a `children` closure — that reads better and costs an N+1 per node. |
| `parentKey()` | — | Attribute holding the parent's key. |
| `parentUsing()` | — | Resolve the parent yourself; return a key, a model, or `null` for a root. |
| `recordKey()` | primary key | |
| `nodeSchema()` | — | One schema, shared by every card. |
| `nodeUrl()` | — | Makes the whole card a link. |
| `nodeWidth()` / `nodeHeight()` | `240` / `96` | Per tree, never per node. |
| `nodeGap()` | `24` / `56` | Between siblings, and between rows. |
| `orientation()` / `horizontal()` | `vertical` | |
| `collapsible()` | `true` | |
| `initialDepth()` | `null` | Depth to open on first paint; `null` opens everything. |
| `canvasHeight()` | `32rem` | |

## Installation

```bash
composer require devletes/filament-lineage
```

Assets register themselves. Publish the config or views if you need them:

```bash
php artisan vendor:publish --tag=lineage-config
php artisan vendor:publish --tag=lineage-views
```

## License

MIT.
