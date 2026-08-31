<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Canvas height
    |--------------------------------------------------------------------------
    |
    | Default height of the viewport a tree is drawn in. Any CSS length; the
    | tree itself pans and zooms inside it. Override per component with
    | `->canvasHeight()`.
    |
    */

    'height' => '32rem',

    /*
    |--------------------------------------------------------------------------
    | Zoom range
    |--------------------------------------------------------------------------
    |
    | How far the canvas may be scaled by wheel or the zoom controls. Zooming
    | is multiplicative, so each press is a fixed proportion rather than a
    | fixed amount. Fit-to-view is allowed to go below `min` so a large tree
    | can still be framed whole — these bound deliberate zooming, not the
    | automatic fit.
    |
    */

    'zoom' => [
        'min' => 0.25,
        'max' => 2.0,
    ],

];
