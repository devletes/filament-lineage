<?php

namespace Devletes\Lineage\Support;

/** Repairs self-references, dangling parents and cycles by demoting the node to a root, so every record still draws. */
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

        // The first ancestor seen twice closes a loop and becomes a root.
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
