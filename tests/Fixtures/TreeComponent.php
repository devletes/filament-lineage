<?php

namespace Devletes\Lineage\Tests\Fixtures;

use Devletes\Lineage\Infolists\Components\TreeEntry;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Livewire\Component;

class TreeComponent extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    /** @var array<int, array<string, mixed>> */
    public array $people = [];

    public bool $collapsible = true;

    public bool $minimap = true;

    public bool $links = false;

    public string $orientation = 'vertical';

    public function chart(Schema $schema): Schema
    {
        return $schema->components([
            TreeEntry::make('org')
                ->records(fn (): array => $this->people)
                ->parentKey('manager')
                ->collapsible(fn (): bool => $this->collapsible)
                ->minimap(fn (): bool => $this->minimap)
                ->orientation(fn (): string => $this->orientation)
                ->nodeUrl(fn (array $record): ?string => $this->links ? '/people/'.$record['id'] : null)
                ->nodeSchema([
                    TextEntry::make('name')->hiddenLabel(),
                    TextEntry::make('title')->hiddenLabel(),
                ]),
        ]);
    }

    public function render(): string
    {
        return <<<'BLADE'
            <div>
                {{ $this->chart }}
            </div>
        BLADE;
    }
}
