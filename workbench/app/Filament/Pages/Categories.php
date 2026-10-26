<?php

namespace Workbench\App\Filament\Pages;

use BackedEnum;
use Devletes\Lineage\Infolists\Components\TreeEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Workbench\App\Models\Category;

class Categories extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $navigationLabel = 'Categories';

    protected static ?string $title = 'Product categories';

    protected static ?string $slug = 'categories';

    protected static ?int $navigationSort = 2;

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->extraAttributes(['data-demo' => 'categories'])
                ->schema([
                    TreeEntry::make('categories')
                        ->records(fn (): Collection => $this->categories())
                        ->parentKey('parent_id')
                        ->horizontal()
                        ->nodeWidth(200)
                        ->nodeHeight(64)
                        ->nodeGap(horizontal: 64, vertical: 16)
                        ->canvasHeight('38rem')
                        ->nodeSchema([
                            TextEntry::make('name')
                                ->hiddenLabel()
                                ->weight(FontWeight::SemiBold)
                                ->lineClamp(1),

                            TextEntry::make('total')
                                ->hiddenLabel()
                                ->color('gray')
                                ->size('xs')
                                ->formatStateUsing(fn (int $state): string => number_format($state).' products'),
                        ]),
                ]),
        ]);
    }

    /** Each category carries the products in its whole branch, not just its own. */
    protected function categories(): Collection
    {
        $categories = Category::query()->orderBy('id')->get();
        $children = $categories->groupBy('parent_id');

        $total = function (Category $category) use (&$total, $children): int {
            return $category->products + $children->get($category->getKey(), collect())->sum($total);
        };

        return $categories->each(fn (Category $category) => $category->setAttribute('total', $total($category)));
    }
}
