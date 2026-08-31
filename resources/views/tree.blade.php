@php
    $collapsible = $isCollapsible();
    $nodes = $getTreeNodes();

    // Which nodes have children is fixed by the data, so it is settled here
    // rather than costing a reactive binding per card on every layout.
    $parents = array_flip(array_filter(array_column($nodes, 'parentId')));
@endphp

<x-filament-infolists::entry-wrapper :entry="$entry">
    <div
        x-data="lineageTree(@js($getTreeConfig()))"
        class="fi-lineage"
        style="--fi-lineage-height: {{ $getCanvasHeight() }}"
    >
        <div class="fi-lineage-toolbar">
            {{-- Every control sits together on the trailing edge. --}}
            <div class="fi-lineage-toolbar-spacer"></div>

            @if ($collapsible)
                <x-filament::icon-button
                    icon="heroicon-m-arrows-pointing-out"
                    :label="__('Expand all')"
                    size="sm"
                    color="gray"
                    x-on:click="expandAll()"
                />

                <x-filament::icon-button
                    icon="heroicon-m-arrows-pointing-in"
                    :label="__('Collapse all')"
                    size="sm"
                    color="gray"
                    x-on:click="collapseAll()"
                />
            @endif

            <x-filament::icon-button
                icon="heroicon-m-magnifying-glass-plus"
                :label="__('Zoom in')"
                size="sm"
                color="gray"
                x-on:click="zoomBy(1.2)"
            />

            <x-filament::icon-button
                icon="heroicon-m-magnifying-glass-minus"
                :label="__('Zoom out')"
                size="sm"
                color="gray"
                x-on:click="zoomBy(0.8)"
            />

            <x-filament::icon-button
                icon="heroicon-m-viewfinder-circle"
                :label="__('Fit to view')"
                size="sm"
                color="gray"
                x-on:click="fit()"
            />
        </div>

        <div
            x-ref="viewport"
            class="fi-lineage-surface"
            x-bind:class="panning ? 'fi-lineage-surface-panning' : null"
            x-on:pointerenter="autoFit()"
            x-on:wheel="onWheel($event)"
            x-on:pointerdown="onPointerDown($event)"
            x-on:pointermove="onPointerMove($event)"
            x-on:pointerup="onPointerUp($event)"
            x-on:pointercancel="onPointerUp($event)"
        >
            <div class="fi-lineage-grid" x-bind:style="gridStyle"></div>

            <div class="fi-lineage-layer" x-bind:style="layerStyle">
                {{-- One path for every connector; see connectorPath() for why not x-for. --}}
                <svg class="fi-lineage-edges" x-bind:width="bounds.width" x-bind:height="bounds.height">
                    <path x-bind:d="connectorPath" class="fi-lineage-edge" fill="none" />
                </svg>

                {{--
                    Cards are drawn server-side because their contents are a
                    Filament schema, which cannot be emitted inside an Alpine
                    template. Position and visibility both come from
                    `styleFor()`; using x-show as well would fight it, since
                    each writes the same style attribute.
                --}}
                {{--
                    `x-if`, not `x-show`: a card inside a collapsed branch is
                    not merely hidden, it is never built. Cards are ~24 elements
                    each, so on a large tree keeping them all mounted costs tens
                    of thousands of elements the reader cannot see — and every
                    one of them is laid out and painted on each pan.

                    The markup still ships in the response, inert inside the
                    template, so opening a branch needs no round trip.
                --}}
                @foreach ($nodes as $node)
                    <template x-if="isVisible(@js($node['id']))">
                        <div
                            data-lineage-node
                            class="fi-lineage-node"
                            x-bind:style="styleFor(@js($node['id']))"
                        >
                            @if (filled($node['url']))
                                <a href="{{ $node['url'] }}" class="fi-lineage-card">
                                    {!! $node['html'] !!}
                                </a>
                            @else
                                <div class="fi-lineage-card">
                                    {!! $node['html'] !!}
                                </div>
                            @endif

                            @if ($collapsible && isset($parents[$node['id']]))
                                <button
                                    type="button"
                                    class="fi-lineage-toggle"
                                    x-on:click.stop.prevent="toggle(@js($node['id']))"
                                    x-text="isCollapsed(@js($node['id'])) ? '+' : '−'"
                                ></button>
                            @endif
                        </div>
                    </template>
                @endforeach
            </div>

            @if ($hasMinimap())
                <div
                    class="fi-lineage-minimap"
                    x-cloak
                    x-show="showMinimap && nodes.length"
                    style="--fi-lineage-minimap-w: {{ $getMinimapWidth() }}px; --fi-lineage-minimap-h: {{ $getMinimapHeight() }}px"
                >
                    {{-- Markup rather than x-for: a <template> inside an <svg> is parsed into the SVG namespace. --}}
                    <svg class="fi-lineage-minimap-edges" x-html="minimapEdgesMarkup"></svg>

                    <template x-for="node in minimapNodes" x-bind:key="node.id">
                        <div
                            class="fi-lineage-minimap-node"
                            x-bind:style="`left:${node.left}px;top:${node.top}px;width:${node.width}px;height:${node.height}px`"
                        ></div>
                    </template>

                    <div
                        class="fi-lineage-minimap-viewport"
                        x-show="minimapViewport"
                        x-bind:style="minimapViewport && `left:${minimapViewport.left}px;top:${minimapViewport.top}px;width:${minimapViewport.width}px;height:${minimapViewport.height}px`"
                    ></div>
                </div>
            @endif
        </div>
    </div>
</x-filament-infolists::entry-wrapper>
