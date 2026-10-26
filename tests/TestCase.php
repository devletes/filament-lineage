<?php

namespace Devletes\Lineage\Tests;

use BladeUI\Heroicons\BladeHeroiconsServiceProvider;
use BladeUI\Icons\BladeIconsServiceProvider;
use Devletes\Lineage\Infolists\Components\TreeEntry;
use Devletes\Lineage\LineageServiceProvider;
use Devletes\Lineage\Tests\Fixtures\TreeComponent;
use Filament\Actions\ActionsServiceProvider;
use Filament\FilamentServiceProvider;
use Filament\Forms\FormsServiceProvider;
use Filament\Infolists\InfolistsServiceProvider;
use Filament\Notifications\NotificationsServiceProvider;
use Filament\Schemas\Schema;
use Filament\Schemas\SchemasServiceProvider;
use Filament\Support\SupportServiceProvider;
use Filament\Tables\TablesServiceProvider;
use Filament\Widgets\WidgetsServiceProvider;
use Livewire\LivewireServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    /**
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [
            BladeIconsServiceProvider::class,
            BladeHeroiconsServiceProvider::class,
            SupportServiceProvider::class,
            ActionsServiceProvider::class,
            SchemasServiceProvider::class,
            FormsServiceProvider::class,
            InfolistsServiceProvider::class,
            TablesServiceProvider::class,
            NotificationsServiceProvider::class,
            WidgetsServiceProvider::class,
            FilamentServiceProvider::class,
            // Must follow Filament, which rebinds Livewire's DataStore with a plain bind().
            LivewireServiceProvider::class,
            LineageServiceProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
    }

    /** Attached to a schema: node rendering clones the entry's child schema, which needs a container. */
    protected function tree(string $name = 'chart'): TreeEntry
    {
        return TreeEntry::make($name)->container(Schema::make(new TreeComponent));
    }

    /**
     * @param  array<int, array{0: string, 1: string|null}>  $pairs
     * @return array<int, array{id: string, parentId: string|null}>
     */
    protected function pairs(array $pairs): array
    {
        return array_map(fn (array $pair): array => ['id' => $pair[0], 'parentId' => $pair[1]], $pairs);
    }
}
