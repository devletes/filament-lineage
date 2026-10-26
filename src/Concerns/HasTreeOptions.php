<?php

namespace Devletes\Lineage\Concerns;

use Closure;

trait HasTreeOptions
{
    protected int|Closure $nodeWidth = 240;

    protected int|Closure $nodeHeight = 96;

    protected int|Closure $horizontalGap = 24;

    protected int|Closure $verticalGap = 56;

    protected string|Closure $orientation = 'vertical';

    protected bool|Closure $collapsible = true;

    protected int|Closure|null $initialDepth = null;

    protected bool|Closure $minimap = true;

    protected int|Closure $minimapWidth = 160;

    protected int|Closure $minimapHeight = 110;

    protected string|Closure|null $canvasHeight = null;

    public function nodeWidth(int|Closure $width): static
    {
        $this->nodeWidth = $width;

        return $this;
    }

    public function nodeHeight(int|Closure $height): static
    {
        $this->nodeHeight = $height;

        return $this;
    }

    /** Not `gap()`, which Filament's Component already owns. */
    public function nodeGap(int|Closure|null $horizontal = null, int|Closure|null $vertical = null): static
    {
        if ($horizontal !== null) {
            $this->horizontalGap = $horizontal;
        }

        if ($vertical !== null) {
            $this->verticalGap = $vertical;
        }

        return $this;
    }

    public function orientation(string|Closure $orientation): static
    {
        $this->orientation = $orientation;

        return $this;
    }

    public function horizontal(): static
    {
        return $this->orientation('horizontal');
    }

    public function collapsible(bool|Closure $condition = true): static
    {
        $this->collapsible = $condition;

        return $this;
    }

    /** Null opens everything. */
    public function initialDepth(int|Closure|null $depth): static
    {
        $this->initialDepth = $depth;

        return $this;
    }

    public function minimap(bool|Closure $condition = true, int|Closure|null $width = null, int|Closure|null $height = null): static
    {
        $this->minimap = $condition;

        if ($width !== null) {
            $this->minimapWidth = $width;
        }

        if ($height !== null) {
            $this->minimapHeight = $height;
        }

        return $this;
    }

    public function canvasHeight(string|Closure|null $height): static
    {
        $this->canvasHeight = $height;

        return $this;
    }

    public function getNodeWidth(): int
    {
        return max(1, (int) $this->evaluate($this->nodeWidth));
    }

    public function getNodeHeight(): int
    {
        return max(1, (int) $this->evaluate($this->nodeHeight));
    }

    public function getHorizontalGap(): int
    {
        return max(0, (int) $this->evaluate($this->horizontalGap));
    }

    public function getVerticalGap(): int
    {
        return max(0, (int) $this->evaluate($this->verticalGap));
    }

    public function getOrientation(): string
    {
        return $this->evaluate($this->orientation) === 'horizontal' ? 'horizontal' : 'vertical';
    }

    public function isCollapsible(): bool
    {
        return (bool) $this->evaluate($this->collapsible);
    }

    public function getInitialDepth(): ?int
    {
        $depth = $this->evaluate($this->initialDepth);

        return $depth === null ? null : max(0, (int) $depth);
    }

    public function hasMinimap(): bool
    {
        return (bool) $this->evaluate($this->minimap);
    }

    public function getMinimapWidth(): int
    {
        return max(1, (int) $this->evaluate($this->minimapWidth));
    }

    public function getMinimapHeight(): int
    {
        return max(1, (int) $this->evaluate($this->minimapHeight));
    }

    public function getCanvasHeight(): string
    {
        return (string) ($this->evaluate($this->canvasHeight) ?? config('lineage.height', '32rem'));
    }

    /** @return array<string, mixed> */
    public function getTreeOptions(): array
    {
        return [
            'nodeWidth' => $this->getNodeWidth(),
            'nodeHeight' => $this->getNodeHeight(),
            'horizontalGap' => $this->getHorizontalGap(),
            'verticalGap' => $this->getVerticalGap(),
            'orientation' => $this->getOrientation(),
            'collapsible' => $this->isCollapsible(),
            'initialDepth' => $this->getInitialDepth(),
            'minimap' => $this->hasMinimap(),
            'minimapWidth' => $this->getMinimapWidth(),
            'minimapHeight' => $this->getMinimapHeight(),
        ];
    }
}
