@php
    $collapsible = $isCollapsible();
    $nodes = $getTreeNodes();

    $parents = array_flip(array_filter(array_column($nodes, 'parentId')));
@endphp

<x-filament-infolists::entry-wrapper :entry="$entry">
    <div
        x-data="lineageTree(@js($getTreeConfig()))"
        @class(['fi-lineage', 'fi-lineage-horizontal' => $getOrientation() === 'horizontal'])
        style="--fi-lineage-height: {{ $getCanvasHeight() }}"
    >
        <div class="fi-lineage-toolbar">
            <div class="fi-lineage-toolbar-spacer"></div>

            @if ($collapsible)
                <x-filament::icon-button
                    icon="heroicon-m-arrows-pointing-out"
                    :label="__('lineage::lineage.expand_all')"
                    size="sm"
                    color="gray"
                    x-on:click="expandAll()"
                />

                <x-filament::icon-button
                    icon="heroicon-m-arrows-pointing-in"
                    :label="__('lineage::lineage.collapse_all')"
                    size="sm"
                    color="gray"
                    x-on:click="collapseAll()"
                />
            @endif

            <x-filament::icon-button
                icon="heroicon-m-magnifying-glass-plus"
                :label="__('lineage::lineage.zoom_in')"
                size="sm"
                color="gray"
                x-on:click="zoomBy(1.2)"
            />

            <x-filament::icon-button
                icon="heroicon-m-magnifying-glass-minus"
                :label="__('lineage::lineage.zoom_out')"
                size="sm"
                color="gray"
                x-on:click="zoomBy(0.8)"
            />

            <x-filament::icon-button
                icon="heroicon-m-viewfinder-circle"
                :label="__('lineage::lineage.fit')"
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
                <svg class="fi-lineage-edges" x-bind:width="bounds.width" x-bind:height="bounds.height">
                    <path x-bind:d="connectorPath" class="fi-lineage-edge" fill="none" />
                </svg>

                {{-- x-if, not x-show: collapsed cards are never mounted, yet ship inert so opening needs no round trip. --}}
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
                                    x-bind:aria-label="isCollapsed(@js($node['id'])) ? @js(__('lineage::lineage.expand_branch')) : @js(__('lineage::lineage.collapse_branch'))"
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
