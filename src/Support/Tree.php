<?php

namespace Devletes\Lineage\Support;

/**
 * Turns a flat list of `[id, parentId]` pairs into a forest, defensively.
 *
 * Real hierarchies arrive broken in three ways, and none of them should take a
 * page down: a node pointing at itself, a node pointing at an id that is not in
 * the set (filtered out, soft-deleted, outside the tenant), and a genuine cycle
 * — A reports to B reports to A, which happens more often in HR data than
 * anyone admits. Each is demoted to a root rather than dropped, so the tree
 * still renders every record it was given.
 */
class Tree
{
    /**
     * @param  array<int, array{id: string, parentId: string|null}>  $nodes
     * @return array{nodes: array<int, array{id: string, parentId: string|null}>, detached: array<int, string>}
     */
    public static function normalize(array $nodes): array
    {
        $known = [];

        foreach ($nodes as $node) {
            $known[$node['id']] = true;
        }

        $parents = [];
        $detached = [];

        foreach ($nodes as $node) {
            $id = $node['id'];
            $parent = $node['parentId'] ?? null;

            if ($parent === null) {
                $parents[$id] = null;

                continue;
            }

            if ($parent === $id || ! isset($known[$parent])) {
                $parents[$id] = null;
                $detached[] = $id;

                continue;
            }

            $parents[$id] = $parent;
        }

        // Walk each node's ancestry; the first id seen twice closes a loop, and
        // that node becomes a root so the rest of its branch still draws.
        foreach (array_keys($parents) as $id) {
            $seen = [$id => true];
            $cursor = $parents[$id];

            while ($cursor !== null) {
                if (isset($seen[$cursor])) {
                    $parents[$cursor] = null;
                    $detached[] = $cursor;

                    break;
                }

                $seen[$cursor] = true;
                $cursor = $parents[$cursor] ?? null;
            }
        }

        $normalized = [];

        foreach ($nodes as $node) {
            $normalized[] = [
                'id' => $node['id'],
                'parentId' => $parents[$node['id']],
            ];
        }

        return [
            'nodes' => $normalized,
            'detached' => array_values(array_unique($detached)),
        ];
    }
}
