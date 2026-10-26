<?php

namespace Devletes\Lineage\Infolists\Components;

use Devletes\Lineage\Concerns\HasTreeNodes;
use Devletes\Lineage\Concerns\HasTreeOptions;
use Filament\Infolists\Components\Entry;

class TreeEntry extends Entry
{
    use HasTreeNodes;
    use HasTreeOptions;

    protected string $view = 'lineage::tree';

    protected function setUp(): void
    {
        parent::setUp();

        $this->hiddenLabel();
    }

    /**
     * Ids and options only: Blade draws the cards, so their HTML stays out of x-data.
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
