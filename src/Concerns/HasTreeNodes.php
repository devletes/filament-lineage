<?php

namespace Devletes\Lineage\Concerns;

use Closure;
use Devletes\Lineage\Support\Tree;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/** Cards are rendered server-side per record, because Alpine draws the canvas and cannot emit Filament components. */
trait HasTreeNodes
{
    protected mixed $records = null;

    protected string|Closure|null $parentKey = null;

    protected ?Closure $parentUsing = null;

    protected string|Closure|null $recordKey = null;

    protected ?Closure $nodeUrl = null;

    /** Cached: rendering a schema per node is expensive and the view asks twice. */
    protected ?array $resolvedNodes = null;

    /** @param  Collection<int, mixed>|array<int, mixed>|Closure  $records */
    public function records(mixed $records): static
    {
        $this->records = $records;

        return $this;
    }

    public function parentKey(string|Closure $attribute): static
    {
        $this->parentKey = $attribute;

        return $this;
    }

    /** Return a key, a model, or null for a root. */
    public function parentUsing(Closure $callback): static
    {
        $this->parentUsing = $callback;

        return $this;
    }

    /** A closure lets a tree mixing several models namespace keys that would otherwise collide. */
    public function recordKey(string|Closure $attribute): static
    {
        $this->recordKey = $attribute;

        return $this;
    }

    /**
     * Kept as the entry's child schema and cloned per record, like RepeatableEntry's rows.
     *
     * @param  array<mixed>|Closure  $components
     */
    public function nodeSchema(array|Closure $components): static
    {
        $this->schema($components);

        return $this;
    }

    public function nodeUrl(Closure $callback): static
    {
        $this->nodeUrl = $callback;

        return $this;
    }

    /** @return Collection<int, mixed> */
    public function getRecords(): Collection
    {
        $records = $this->evaluate($this->records);

        if ($records instanceof Collection) {
            return $records;
        }

        return collect(is_array($records) ? $records : []);
    }

    /** @return array<int, array<string, mixed>> */
    public function getTreeNodes(): array
    {
        if ($this->resolvedNodes !== null) {
            return $this->resolvedNodes;
        }

        $records = $this->getRecords();

        $pairs = [];
        $byId = [];

        foreach ($records as $record) {
            $id = $this->resolveKey($record);

            if ($id === null) {
                continue;
            }

            $pairs[] = ['id' => $id, 'parentId' => $this->resolveParentKey($record)];
            $byId[$id] = $record;
        }

        ['nodes' => $normalized] = Tree::normalize($pairs);

        $nodes = [];

        foreach ($normalized as $node) {
            $record = $byId[$node['id']];

            $nodes[] = [
                'id' => $node['id'],
                'parentId' => $node['parentId'],
                'html' => $this->renderNode($record, $node['id']),
                'url' => $this->nodeUrl ? $this->evaluate($this->nodeUrl, ['record' => $record]) : null,
            ];
        }

        return $this->resolvedNodes = $nodes;
    }

    protected function resolveKey(mixed $record): ?string
    {
        if ($this->recordKey instanceof Closure) {
            $key = $this->evaluate($this->recordKey, ['record' => $record]);
        } elseif (is_string($this->recordKey)) {
            $key = data_get($record, $this->recordKey);
        } else {
            $key = $record instanceof Model ? $record->getKey() : data_get($record, 'id');
        }

        return $key === null ? null : (string) $key;
    }

    protected function resolveParentKey(mixed $record): ?string
    {
        if ($this->parentUsing !== null) {
            $parent = $this->evaluate($this->parentUsing, ['record' => $record]);

            if ($parent instanceof Model) {
                return $this->resolveKey($parent);
            }

            return $parent === null ? null : (string) $parent;
        }

        $attribute = $this->evaluate($this->parentKey);

        if (! is_string($attribute)) {
            return null;
        }

        $parent = data_get($record, $attribute);

        return $parent === null ? null : (string) $parent;
    }

    protected function renderNode(mixed $record, string $id): string
    {
        $child = $this->getChildSchema();

        if ($child === null) {
            return '';
        }

        // No gap: a schema's default spacing alone overflows a fixed-height card.
        $schema = $child->getClone()->key('lineage-node-'.$id)->gap(false);

        $schema = $record instanceof Model
            ? $schema->record($record)
            : $schema->constantState((array) $record);

        return $schema->toHtml();
    }
}
