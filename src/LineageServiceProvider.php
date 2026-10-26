<?php

namespace Devletes\Lineage;

use Devletes\Lineage\Assets\HashedCss;
use Devletes\Lineage\Assets\HashedJs;
use Filament\Support\Facades\FilamentAsset;
use Illuminate\Support\ServiceProvider;

class LineageServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/lineage.php', 'lineage');
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'lineage');
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'lineage');

        $this->publishes([
            __DIR__.'/../config/lineage.php' => config_path('lineage.php'),
        ], 'lineage-config');

        $this->publishes([
            __DIR__.'/../resources/views' => resource_path('views/vendor/lineage'),
        ], 'lineage-views');

        $this->publishes([
            __DIR__.'/../resources/lang' => lang_path('vendor/lineage'),
        ], 'lineage-translations');

        FilamentAsset::register([
            HashedCss::make('lineage', __DIR__.'/../resources/css/lineage.css'),
            HashedJs::make('lineage', __DIR__.'/../resources/js/lineage.js'),
        ], package: 'devletes/filament-lineage');
    }
}
