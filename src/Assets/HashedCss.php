<?php

namespace Devletes\Lineage\Assets;

use Filament\Support\Assets\Css;

/** Versioned by content hash, so an edit between releases busts browser caches. */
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
