<?php

namespace Devletes\Lineage\Assets;

use Filament\Support\Assets\Css;

/**
 * Content-hash asset versioning: Filament versions published assets by the
 * package version, so an edit between releases keeps its URL and sits stale in
 * browser caches. Hashing the file contents busts on every real change.
 */
class HashedCss extends Css
{
    public function getVersion(): string
    {
        $path = $this->getPath();

        if (filled($path) && ! $this->isRemote() && is_file($path)) {
            return md5_file($path) ?: parent::getVersion();
        }

        return parent::getVersion();
    }
}
