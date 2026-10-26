<?php

namespace Devletes\Lineage\Tests\Unit;

use Devletes\Lineage\Tests\TestCase;

class TreeOptionsTest extends TestCase
{
    public function test_the_defaults(): void
    {
        $this->assertSame([
            'nodeWidth' => 240,
            'nodeHeight' => 96,
            'horizontalGap' => 24,
            'verticalGap' => 56,
            'orientation' => 'vertical',
            'collapsible' => true,
            'initialDepth' => null,
            'minimap' => true,
            'minimapWidth' => 160,
            'minimapHeight' => 110,
        ], $this->tree()->getTreeOptions());

        $this->assertSame('32rem', $this->tree()->getCanvasHeight());
    }

    public function test_every_option_can_be_set(): void
    {
        $tree = $this->tree()
            ->nodeWidth(200)
            ->nodeHeight(64)
            ->nodeGap(16, 40)
            ->horizontal()
            ->collapsible(false)
            ->initialDepth(2)
            ->minimap(false, 200, 120)
            ->canvasHeight('40rem');

        $this->assertSame([
            'nodeWidth' => 200,
            'nodeHeight' => 64,
            'horizontalGap' => 16,
            'verticalGap' => 40,
            'orientation' => 'horizontal',
            'collapsible' => false,
            'initialDepth' => 2,
            'minimap' => false,
            'minimapWidth' => 200,
            'minimapHeight' => 120,
        ], $tree->getTreeOptions());

        $this->assertSame('40rem', $tree->getCanvasHeight());
    }

    public function test_options_accept_closures(): void
    {
        $tree = $this->tree()
            ->nodeWidth(fn (): int => 180)
            ->orientation(fn (): string => 'horizontal')
            ->initialDepth(fn (): int => 1)
            ->canvasHeight(fn (): string => '20rem');

        $this->assertSame(180, $tree->getNodeWidth());
        $this->assertSame('horizontal', $tree->getOrientation());
        $this->assertSame(1, $tree->getInitialDepth());
        $this->assertSame('20rem', $tree->getCanvasHeight());
    }

    public function test_node_gap_sets_one_axis_without_touching_the_other(): void
    {
        $tree = $this->tree()->nodeGap(vertical: 80);

        $this->assertSame(24, $tree->getHorizontalGap());
        $this->assertSame(80, $tree->getVerticalGap());
    }

    public function test_sizes_and_gaps_are_clamped(): void
    {
        $tree = $this->tree()->nodeWidth(0)->nodeHeight(-5)->nodeGap(-1, -1)->initialDepth(-3);

        $this->assertSame(1, $tree->getNodeWidth());
        $this->assertSame(1, $tree->getNodeHeight());
        $this->assertSame(0, $tree->getHorizontalGap());
        $this->assertSame(0, $tree->getVerticalGap());
        $this->assertSame(0, $tree->getInitialDepth());
    }

    public function test_an_unknown_orientation_falls_back_to_vertical(): void
    {
        $this->assertSame('vertical', $this->tree()->orientation('diagonal')->getOrientation());
    }

    public function test_the_canvas_height_falls_back_to_config(): void
    {
        config()->set('lineage.height', '50vh');

        $this->assertSame('50vh', $this->tree()->getCanvasHeight());
    }

    public function test_the_entry_hides_its_label(): void
    {
        $this->assertTrue($this->tree()->isLabelHidden());
    }
}
