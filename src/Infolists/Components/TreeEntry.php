<?php

namespace Devletes\Lineage\Infolists\Components;

use Devletes\Lineage\Concerns\HasTreeNodes;
use Devletes\Lineage\Concerns\HasTreeOptions;
use Filament\Infolists\Components\Entry;

/**
 * A hierarchy drawn as a canvas: pan, zoom, collapse.
 *
 * Read-only by design. Connections here are *derived* from your records — a
 * parent attribute — rather than drawn by hand and stored, which is the line
 * between this and Circuit. If the edges are the data and a user should draw
 * them, that is a Circuit canvas, not a tree.
 *
 * Takes no state from the record it sits on; the tree comes from `records()`.
 */
class TreeEntry extends Entry
{
    use HasTreeNodes;
    use HasTreeOptions;

    protected string $view = 'lineage::tree';

    protected function setUp(): void
    {
        parent::setUp();

        // The canvas is the content; a label above it just crowds the page.
        $this->hiddenLabel();
    }

    /**
     * What Alpine needs, and nothing more.
     *
     * Deliberately without each node's rendered card: Blade draws those into
     * the DOM already, and carrying them here too would inline the entire
     * chart's HTML into an `x-data` attribute a second time.
     *
     * @return array<string, mixed>
     */
    public function getTreeConfig(): array
    {
        return [
            'nodes' => array_map(
                fn (array $node): array => ['id' => $node['id'], 'parentId' => $node['parentId']],
                $this->getTreeNodes(),
            ),
            'zoom' => config('lineage.zoom'),
            ...$this->getTreeOptions(),
        ];
    }
}
