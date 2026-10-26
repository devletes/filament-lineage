<?php

namespace Devletes\Lineage\Tests\Feature;

use Devletes\Lineage\Tests\Fixtures\Person;
use Devletes\Lineage\Tests\Fixtures\TreeComponent;
use Devletes\Lineage\Tests\TestCase;
use Filament\Infolists\Components\TextEntry;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

class TreeEntryTest extends TestCase
{
    /** @var array<int, array<string, mixed>> */
    protected array $people = [
        ['id' => 1, 'name' => 'Salman Hijazi', 'title' => 'Chief Executive Officer', 'manager' => null],
        ['id' => 2, 'name' => 'Ayesha Malik', 'title' => 'Chief Technology Officer', 'manager' => 1],
        ['id' => 3, 'name' => 'Omar Farooq', 'title' => 'Engineering Manager', 'manager' => 2],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('people', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->foreignId('manager_id')->nullable();
        });
    }

    public function test_it_renders_a_card_per_record(): void
    {
        Livewire::test(TreeComponent::class, ['people' => $this->people])
            ->assertSee('lineageTree', escape: false)
            ->assertSee('Salman Hijazi')
            ->assertSee('Chief Technology Officer')
            ->assertSee('Omar Farooq')
            ->assertSeeHtmlInOrder(['data-lineage-node', 'data-lineage-node', 'data-lineage-node']);
    }

    public function test_the_toolbar_is_translated(): void
    {
        Livewire::test(TreeComponent::class, ['people' => $this->people])
            ->assertSee('Expand all')
            ->assertSee('Collapse all')
            ->assertSee('Zoom in')
            ->assertSee('Fit to view')
            ->assertDontSee('lineage::lineage', escape: false);
    }

    public function test_only_parents_get_a_branch_toggle(): void
    {
        $html = Livewire::test(TreeComponent::class, ['people' => $this->people])->html();

        $this->assertSame(2, substr_count($html, 'fi-lineage-toggle'));
    }

    public function test_a_tree_that_cannot_collapse_has_no_toggles(): void
    {
        Livewire::test(TreeComponent::class, ['people' => $this->people, 'collapsible' => false])
            ->assertDontSee('fi-lineage-toggle', escape: false)
            ->assertDontSee('Expand all');
    }

    public function test_the_minimap_can_be_turned_off(): void
    {
        Livewire::test(TreeComponent::class, ['people' => $this->people])
            ->assertSee('fi-lineage-minimap', escape: false);

        Livewire::test(TreeComponent::class, ['people' => $this->people, 'minimap' => false])
            ->assertDontSee('fi-lineage-minimap', escape: false);
    }

    public function test_a_horizontal_tree_is_marked_for_its_toggle_placement(): void
    {
        Livewire::test(TreeComponent::class, ['people' => $this->people])
            ->assertDontSee('fi-lineage-horizontal', escape: false);

        Livewire::test(TreeComponent::class, ['people' => $this->people, 'orientation' => 'horizontal'])
            ->assertSee('fi-lineage-horizontal', escape: false);
    }

    public function test_a_node_url_makes_the_card_a_link(): void
    {
        Livewire::test(TreeComponent::class, ['people' => $this->people])
            ->assertDontSee('href="/people/2"', escape: false);

        Livewire::test(TreeComponent::class, ['people' => $this->people, 'links' => true])
            ->assertSee('href="/people/2"', escape: false);
    }

    public function test_broken_records_still_draw(): void
    {
        $people = [
            ['id' => 1, 'name' => 'Loops to herself', 'title' => '', 'manager' => 1],
            ['id' => 2, 'name' => 'Reports to nobody here', 'title' => '', 'manager' => 404],
            ['id' => 3, 'name' => 'Cycle A', 'title' => '', 'manager' => 4],
            ['id' => 4, 'name' => 'Cycle B', 'title' => '', 'manager' => 3],
        ];

        Livewire::test(TreeComponent::class, ['people' => $people])
            ->assertSee('Loops to herself')
            ->assertSee('Reports to nobody here')
            ->assertSee('Cycle A')
            ->assertSee('Cycle B');
    }

    public function test_an_empty_tree_renders(): void
    {
        Livewire::test(TreeComponent::class)
            ->assertSee('lineageTree', escape: false)
            ->assertDontSee('data-lineage-node', escape: false);
    }

    public function test_models_are_keyed_and_parented_by_attribute(): void
    {
        $root = Person::query()->create(['name' => 'Salman Hijazi']);
        $child = Person::query()->create(['name' => 'Ayesha Malik', 'manager_id' => $root->id]);

        $nodes = $this->tree()
            ->records(fn () => Person::query()->orderBy('id')->get())
            ->parentKey('manager_id')
            ->nodeSchema([TextEntry::make('name')])
            ->getTreeNodes();

        $this->assertSame([(string) $root->id, (string) $child->id], array_column($nodes, 'id'));
        $this->assertSame([null, (string) $root->id], array_column($nodes, 'parentId'));
        $this->assertStringContainsString('Ayesha Malik', $nodes[1]['html']);
    }

    public function test_parent_using_may_return_a_model(): void
    {
        $root = Person::query()->create(['name' => 'Salman Hijazi']);
        Person::query()->create(['name' => 'Ayesha Malik', 'manager_id' => $root->id]);

        $nodes = $this->tree()
            ->records(fn () => Person::query()->with('manager')->orderBy('id')->get())
            ->parentUsing(fn (Person $record): ?Person => $record->manager)
            ->getTreeNodes();

        $this->assertSame([null, (string) $root->id], array_column($nodes, 'parentId'));
    }

    public function test_a_record_key_closure_namespaces_mixed_records(): void
    {
        $records = [
            ['type' => 'team', 'id' => 1, 'parent' => null],
            ['type' => 'person', 'id' => 1, 'parent' => 'team:1'],
        ];

        $nodes = $this->tree()
            ->records($records)
            ->recordKey(fn (array $record): string => $record['type'].':'.$record['id'])
            ->parentKey('parent')
            ->getTreeNodes();

        $this->assertSame(['team:1', 'person:1'], array_column($nodes, 'id'));
        $this->assertSame([null, 'team:1'], array_column($nodes, 'parentId'));
    }

    public function test_records_without_a_key_are_skipped(): void
    {
        $nodes = $this->tree()
            ->records([['id' => 1], ['name' => 'no key']])
            ->getTreeNodes();

        $this->assertSame(['1'], array_column($nodes, 'id'));
    }

    public function test_the_alpine_config_carries_no_card_html(): void
    {
        $config = $this->tree()
            ->records($this->people)
            ->parentKey('manager')
            ->nodeSchema([TextEntry::make('name')])
            ->getTreeConfig();

        $this->assertSame(['id' => '2', 'parentId' => '1'], $config['nodes'][1]);
        $this->assertStringNotContainsString('Ayesha', json_encode($config));
        $this->assertSame(['min' => 0.25, 'max' => 2.0], $config['zoom']);
        $this->assertSame(240, $config['nodeWidth']);
    }
}
