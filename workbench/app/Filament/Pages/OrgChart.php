<?php

namespace Workbench\App\Filament\Pages;

use BackedEnum;
use Devletes\Lineage\Infolists\Components\TreeEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\TextSize;
use Filament\Support\Icons\Heroicon;
use Workbench\App\Models\Employee;

class OrgChart extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?string $navigationLabel = 'Org chart';

    protected static ?string $title = 'Org chart';

    protected static ?string $slug = 'org-chart';

    protected static ?int $navigationSort = 1;

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->extraAttributes(['data-demo' => 'org-chart'])
                ->schema([
                    TreeEntry::make('org')
                        ->records(fn () => Employee::query()->orderBy('id')->get())
                        ->parentKey('manager_id')
                        ->nodeWidth(232)
                        ->nodeHeight(96)
                        ->nodeGap(vertical: 72)
                        ->initialDepth(2)
                        ->canvasHeight('38rem')
                        ->nodeSchema([
                            ViewEntry::make('avatar')->view('avatar'),

                            TextEntry::make('name')
                                ->hiddenLabel()
                                ->alignCenter()
                                ->size(TextSize::Small)
                                ->weight(FontWeight::SemiBold)
                                ->lineClamp(1),

                            TextEntry::make('title')
                                ->hiddenLabel()
                                ->alignCenter()
                                ->size(TextSize::ExtraSmall)
                                ->color('gray')
                                ->lineClamp(1),
                        ]),
                ]),
        ]);
    }
}
