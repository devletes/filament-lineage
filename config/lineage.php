<?php

return [

    // Default canvas height, any CSS length; override per entry with ->canvasHeight().
    'height' => '32rem',

    // Bounds for wheel and button zoom; fit-to-view may go below `min` so a large tree still frames whole.
    'zoom' => [
        'min' => 0.25,
        'max' => 2.0,
    ],

];
