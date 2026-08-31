<?php

namespace Devletes\Lineage\Concerns;

use Closure;
use Devletes\Lineage\Support\Tree;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Where the records come from, how they point at their parent, and what each
 * card shows.
 *
 * The records are a flat list plus a parent reference — deliberately not a
 * `children` closure, which reads better and costs an N+1 per node. Callers
 * eager-load once and hand the whole set over.
 *
 * Card content is one schema shared by every node, rendered server-side per
 * record into `id => html`. Alpine draws the canvas, so Filament components
 * cannot be emitted inside its template; this is the same trick Circuit uses
 * for node bodies.
 */
trait HasTreeNodes
{
    protected mixed $records = null;

    protected string|Closure|null $parentKey = null;

    protected ?Closure $parentUsing = null;

    protected string|Closure|null $recordKey = null;

    protected ?Closure $nodeUrl = null;

    /** Rendering a schema per node is the expensive part; the view asks twice. */
    protected ?array $resolvedNodes = null;

    /** @param  Collection<int, Model>|array<int, Model>|Closure  $records */
    public function records(mixed $records): static
    {
        $this->records = $records;

        return $this;
    }

    /** The attribute holding the parent's key, e.g. `manager_id`. */
    public function parentKey(string|Closure $attribute): static
    {
        $this->parentKey = $attribute;

        return $this;
    }

    /** Resolve the parent yourself; return a key, a model, or null for a root. */
    public function parentUsing(Closure $callback): static
    {
        $this->parentUsing = $callback;

        return $this;
    }

    /**
     * The attribute holding each record's key, or a closure returning it.
     *
     * A closure is what makes a mixed tree possible: when nodes are drawn from
     * several models, their primary keys collide, and the key has to be
     * namespaced per record rather than read from one shared attribute.
     */
    public function recordKey(string|Closure $attribute): static
    {
        $this->recordKey = $attribute;

        return $this;
    }

    /**
     * The card's contents — one schema, shared by every node.
     *
     * Stored as this entry's own child schema and cloned per record, the way
     * RepeatableEntry builds its rows. Building a fresh `Schema::make()`
     * instead leaves it unbound from the Livewire component and every entry
     * inside it fails to resolve.
     *
     * @param  array<mixed>|Closure  $components
     */
    public function nodeSchema(array|Closure $components): static
    {
        $this->schema($components);

        return $this;
    }

    /** Makes the whole card a link. */
    public function nodeUrl(Closure $callback): static
    {
        $this->nodeUrl = $callback;

        return $this;
    }

    /** @return Collection<int, Model> */
    public function getRecords(): Collection
    {
        $records = $this->evaluate($this->records);

        if ($records instanceof Collection) {
            return $records;
        }

        return collect(is_array($records) ? $records : []);
    }

    /**
     * The tree as the canvas needs it: flat nodes carrying their parent and
     * their rendered card, already repaired against self-references, dangling
     * parents and cycles.
     *
     * @return array<int, array<string, mixed>>
     */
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

            // A returned model is keyed the same way as any other record, so a
            // namespaced key stays consistent on both ends of the edge.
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

    /** One card: the shared child schema, cloned and bound to this record. */
    protected function renderNode(mixed $record, string $id): string
    {
        $child = $this->getChildSchema();

        if ($child === null) {
            return '';
        }

        // No gap: a schema's default spacing between components is generous
        // enough to overflow a fixed-height card on its own. Cards this size
        // want their spacing set deliberately, in the node schema itself.
        $schema = $child->getClone()->key('lineage-node-'.$id)->gap(false);

        $schema = $record instanceof Model
            ? $schema->record($record)
            : $schema->constantState((array) $record);

        return $schema->toHtml();
    }
}
