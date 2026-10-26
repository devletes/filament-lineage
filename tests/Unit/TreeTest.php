<?php

namespace Devletes\Lineage\Tests\Unit;

use Devletes\Lineage\Support\Tree;
use Devletes\Lineage\Tests\TestCase;

class TreeTest extends TestCase
{
    public function test_a_sound_hierarchy_is_left_alone(): void
    {
        $nodes = $this->pairs([['1', null], ['2', '1'], ['3', '1'], ['4', '2']]);

        $this->assertSame(['nodes' => $nodes, 'detached' => []], Tree::normalize($nodes));
    }

    public function test_several_roots_are_allowed(): void
    {
        $result = Tree::normalize($this->pairs([['a', null], ['b', null], ['c', 'b']]));

        $this->assertSame([null, null, 'b'], array_column($result['nodes'], 'parentId'));
        $this->assertSame([], $result['detached']);
    }

    public function test_a_node_pointing_at_itself_becomes_a_root(): void
    {
        $result = Tree::normalize($this->pairs([['1', null], ['2', '2']]));

        $this->assertNull($result['nodes'][1]['parentId']);
        $this->assertSame(['2'], $result['detached']);
    }

    public function test_a_parent_outside_the_set_makes_the_node_a_root(): void
    {
        $result = Tree::normalize($this->pairs([['1', null], ['2', '99'], ['3', '2']]));

        $this->assertSame([null, null, '2'], array_column($result['nodes'], 'parentId'));
        $this->assertSame(['2'], $result['detached']);
    }

    public function test_a_cycle_is_broken_and_every_node_kept(): void
    {
        $result = Tree::normalize($this->pairs([['a', 'b'], ['b', 'c'], ['c', 'a'], ['d', 'a']]));

        $this->assertCount(4, $result['nodes']);
        $this->assertCount(1, $result['detached']);

        $roots = array_filter($result['nodes'], fn (array $node): bool => $node['parentId'] === null);
        $this->assertCount(1, $roots);

        $this->assertSame($result['detached'], array_column($roots, 'id'));
    }

    public function test_a_two_node_loop_is_broken(): void
    {
        $result = Tree::normalize($this->pairs([['a', 'b'], ['b', 'a']]));

        $this->assertCount(1, array_filter(array_column($result['nodes'], 'parentId'), 'is_null'));
    }

    public function test_input_order_is_kept(): void
    {
        $result = Tree::normalize($this->pairs([['3', '1'], ['1', null], ['2', '1']]));

        $this->assertSame(['3', '1', '2'], array_column($result['nodes'], 'id'));
    }

    public function test_an_empty_set_is_fine(): void
    {
        $this->assertSame(['nodes' => [], 'detached' => []], Tree::normalize([]));
    }
}
