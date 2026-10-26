<?php

namespace Devletes\Lineage\Assets;

use Filament\Support\Assets\Js;

/** Versioned by content hash, so an edit between releases busts browser caches. */
class HashedJs extends Js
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
