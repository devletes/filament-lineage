/**
 * Lineage — hierarchies as a canvas for Filament. (rev 3)
 *
 * Every card is the same size, declared up front, and that is what keeps this
 * small: layout is arithmetic over known constants, so there is no render →
 * measure → reposition cycle and no layout shift on first paint. It also means
 * collapsing a branch is a pure recompute — prune, lay out again, done — with
 * no round trip to the server.
 *
 * The one thing measured is the viewport, and only to frame the tree inside it
 * ({@see watchSize}); no node is ever measured.
 *
 * The tidy-tree pass is Reingold-Tilford: lay each subtree out in its own
 * coordinates, then slide siblings together by the worst overlap across the
 * depths they actually share, and centre each parent over its children.
 *
 * That contour step is what keeps a tree narrow. Hand every leaf its own
 * column instead — the obvious approach — and a node with three children
 * shoves its siblings three columns apart, even when those siblings have
 * nothing on the row where the children sit. Uniform boxes do not remove the
 * need for contours; they only make each one a plain min/max per depth,
 * instead of the threaded outline d3-flextree needs for variable sizes.
 */

document.addEventListener('alpine:init', () => {
    /*
     * Everything lives inside this callback deliberately: Filament serves
     * package assets as classic scripts, which share one global lexical
     * scope. A top-level `const` here that another package also declares —
     * `clamp` is the obvious one — is a parse-time redeclaration, and the
     * whole file silently fails to execute. No runtime error, no registered
     * component, just an x-data that cannot resolve.
     */

    // A blank slot between neighbouring roots, so two trees in one forest read
    // as two trees rather than one with a wide top row.
    const ROOT_SEPARATION = 1

    // Matches Circuit's defaults, so the two canvases read as one family.
    const GRID_SIZE = 16
    const EDGE_CORNER_RADIUS = 12
    // How much of the tree has to stay on screen. Pan until only this much is
    // left and the canvas stops going.
    const PAN_MARGIN = 96
    // What the minimap's frame spends on its border and inset, subtracted to
    // get the box the tree is projected into.
    const MINIMAP_CHROME = (1 + 10) * 2

    /**
     * A polyline with its corners rounded — ported from Circuit so connectors
     * are drawn identically in both.
     *
     * Each interior corner is cut back by the radius along both segments and
     * bridged with a quadratic through the original point. The radius is
     * clamped to half of the shorter segment, so a short run rounds as far as
     * it can rather than overshooting into the next corner.
     */
    const roundedPath = (points) => {
        // Collapse repeated points: a child directly below its parent gives a
        // straight line, and a zero-length segment has no direction to offset
        // along (its unit vector would be NaN).
        const pts = points.filter((point, index) => index === 0
            || Math.abs(point.x - points[index - 1].x) > 0.01
            || Math.abs(point.y - points[index - 1].y) > 0.01)

        if (pts.length < 2) {
            return ''
        }

        let d = `M ${pts[0].x},${pts[0].y}`

        for (let i = 1; i < pts.length - 1; i++) {
            const previous = pts[i - 1]
            const corner = pts[i]
            const next = pts[i + 1]

            const inLength = Math.hypot(corner.x - previous.x, corner.y - previous.y)
            const outLength = Math.hypot(next.x - corner.x, next.y - corner.y)
            const radius = Math.min(EDGE_CORNER_RADIUS, inLength / 2, outLength / 2)

            const inUnit = { x: (corner.x - previous.x) / inLength, y: (corner.y - previous.y) / inLength }
            const outUnit = { x: (next.x - corner.x) / outLength, y: (next.y - corner.y) / outLength }

            d += ` L ${corner.x - inUnit.x * radius},${corner.y - inUnit.y * radius}`
            d += ` Q ${corner.x},${corner.y} ${corner.x + outUnit.x * radius},${corner.y + outUnit.y * radius}`
        }

        const last = pts[pts.length - 1]

        return `${d} L ${last.x},${last.y}`
    }

    const clamp = (value, min, max) => Math.min(Math.max(value, min), max)

    window.Alpine.data('lineageTree', (config = {}) => ({
        nodes: config.nodes ?? [],
        nodeWidth: config.nodeWidth ?? 240,
        nodeHeight: config.nodeHeight ?? 96,
        horizontalGap: config.horizontalGap ?? 24,
        verticalGap: config.verticalGap ?? 56,
        orientation: config.orientation ?? 'vertical',
        collapsible: config.collapsible ?? true,
        initialDepth: config.initialDepth ?? null,
        showMinimap: config.minimap ?? true,
        minimapWidth: config.minimapWidth ?? 160,
        minimapHeight: config.minimapHeight ?? 110,
        zoomRange: config.zoom ?? { min: 0.25, max: 2, step: 0.15 },

        childrenOf: {},
        roots: [],
        depthOf: {},
        collapsed: {},
        positions: {},
        bounds: { width: 0, height: 0 },

        scale: 1,
        offsetX: 0,
        offsetY: 0,
        panning: false,
        panOrigin: null,
        // Set once the user pans or zooms, after which the canvas stops
        // re-framing itself behind their back.
        touched: false,
        sizeObserver: null,
        visibilityObserver: null,
        autoFit: () => {},
        // The surface's size, cached. Measuring it is a forced synchronous
        // layout of every card on the canvas, so it is read once per gesture
        // rather than once per frame — see viewport().
        viewportBox: { width: 0, height: 0 },
        panTarget: null,
        panFrame: null,

        init() {
            this.index()
            this.applyInitialDepth()
            this.layout()

            // $refs are not populated while the root's own init() runs —
            // Alpine walks children afterwards — so the viewport has to be
            // waited for or every measurement here reads undefined.
            this.$nextTick(() => this.watchSize())
        },

        /**
         * Re-frame the tree whenever the viewport settles at a new size.
         *
         * Deliberately not a one-shot on the first non-zero measurement: a
         * canvas born in a hidden tab reports a *collapsed* box rather than
         * 0×0, so fitting once frames the tree to a width it will never have
         * again — a whole org chart rendered at 0.4%. The observer stays
         * attached, and stands down the moment the user pans or zooms.
         */
        watchSize() {
            const element = this.$refs.viewport

            if (! element) {
                return
            }

            const refit = () => {
                const box = this.measureViewport()

                if (box.width > 0 && box.height > 0 && ! this.touched) {
                    this.fit()
                }
            }

            // Held on the component on purpose. An observer with no reference
            // of its own is collectable, and a canvas in a background tab can
            // sit long enough for that to happen before its tab is ever shown.
            this.sizeObserver = new ResizeObserver(refit)
            this.sizeObserver.observe(element)

            // A canvas built inside an inactive tab does not reliably receive
            // resize notifications when that tab is finally shown — it is
            // never `display: none`, it is merely squeezed, so there is no
            // render-state change to report. Intersection covers being shown,
            // and the pointer covers whatever neither of them caught.
            this.visibilityObserver = new IntersectionObserver((entries) => {
                if (entries.some((entry) => entry.isIntersecting)) {
                    refit()
                }
            })
            this.visibilityObserver.observe(element)

            this.autoFit = refit

            refit()
        },

        destroy() {
            this.sizeObserver?.disconnect()
            this.visibilityObserver?.disconnect()

            if (this.panFrame !== null) {
                cancelAnimationFrame(this.panFrame)
            }
        },

        // ── structure ────────────────────────────────────────────────────────

        /**
         * Children by parent, roots, and each node's depth. Parents arrive
         * already repaired server-side (self-references, dangling parents and
         * cycles are demoted to roots), so this can walk without a guard.
         */
        index() {
            this.childrenOf = {}
            this.roots = []

            this.nodes.forEach((node) => {
                if (node.parentId === null || node.parentId === undefined) {
                    this.roots.push(node.id)

                    return
                }

                ;(this.childrenOf[node.parentId] ??= []).push(node.id)
            })

            this.depthOf = {}

            const walk = (id, depth) => {
                this.depthOf[id] = depth
                ;(this.childrenOf[id] ?? []).forEach((child) => walk(child, depth + 1))
            }

            this.roots.forEach((id) => walk(id, 0))
        },

        /**
         * Open only the first `initialDepth` levels.
         *
         * Counted in levels *visible*, not in the depth at which collapsing
         * starts: `2` shows the roots and their children, which is what a
         * reader means by "the top two layers". So the nodes that close are
         * the ones one level shallower than that.
         */
        applyInitialDepth() {
            if (this.initialDepth === null || ! this.collapsible) {
                return
            }

            const closeFrom = Math.max(0, this.initialDepth - 1)

            this.nodes.forEach((node) => {
                if (this.depthOf[node.id] >= closeFrom && this.hasChildren(node.id)) {
                    this.collapsed[node.id] = true
                }
            })
        },

        hasChildren(id) {
            return (this.childrenOf[id] ?? []).length > 0
        },

        isCollapsed(id) {
            return this.collapsed[id] === true
        },

        visibleChildren(id) {
            return this.isCollapsed(id) ? [] : (this.childrenOf[id] ?? [])
        },

        // ── layout ───────────────────────────────────────────────────────────

        /**
         * Slots on the cross axis, depth on the main axis. `place` returns the
         * slot a node settled on so its parent can centre between its first
         * and last child.
         */
        layout() {
            const positions = {}

            /*
             * Slide a run of sibling subtrees together, left to right.
             *
             * Each one moves only as far as it has to: the separation is the
             * worst overlap across the depths the two actually share, so a
             * deep narrow subtree tucks in beside a shallow wide one instead
             * of reserving columns of its own for its whole width.
             *
             * `left` and `right` are the running contour — the leftmost and
             * rightmost slot occupied at each depth. Because a subtree is
             * contiguous at every depth, the min/max pair *is* the outline,
             * and no thread-pointer bookkeeping is needed to walk it.
             */
            const pack = (subtrees, separation = 0) => {
                const shifts = []
                const left = []
                const right = []

                subtrees.forEach((sub) => {
                    let shift = 0

                    // Only the depths both occupy can collide. Where the
                    // placed siblings have nothing, the newcomer is free to
                    // extend underneath them.
                    const shared = Math.min(right.length, sub.left.length)

                    for (let d = 0; d < shared; d++) {
                        shift = Math.max(shift, right[d] - sub.left[d] + 1)
                    }

                    if (shifts.length) {
                        shift += separation
                    }

                    shifts.push(shift)

                    for (let d = 0; d < sub.left.length; d++) {
                        const l = sub.left[d] + shift
                        const r = sub.right[d] + shift

                        if (d < left.length) {
                            left[d] = Math.min(left[d], l)
                            right[d] = Math.max(right[d], r)
                        } else {
                            left[d] = l
                            right[d] = r
                        }
                    }
                })

                return { shifts, left, right }
            }

            /** A subtree laid out in its own coordinates, with its contour. */
            const build = (id) => {
                const children = this.visibleChildren(id)

                if (children.length === 0) {
                    return { x: 0, left: [0], right: [0], nodes: [{ id, x: 0, depth: 0 }] }
                }

                const subs = children.map(build)
                const { shifts, left, right } = pack(subs)

                const first = subs[0].x + shifts[0]
                const last = subs[subs.length - 1].x + shifts[subs.length - 1]
                const x = (first + last) / 2

                const nodes = [{ id, x, depth: 0 }]

                subs.forEach((sub, index) => {
                    sub.nodes.forEach((node) => nodes.push({
                        id: node.id,
                        x: node.x + shifts[index],
                        depth: node.depth + 1,
                    }))
                })

                // The parent sits alone on its own row, so its contour there is
                // just itself; everything below is the children's, one deeper.
                return { x, left: [x, ...left], right: [x, ...right], nodes }
            }

            const forest = this.roots.map(build)
            const { shifts } = pack(forest, ROOT_SEPARATION)

            let origin = Infinity

            forest.forEach((sub, index) => {
                sub.nodes.forEach((node) => {
                    const slot = node.x + shifts[index]

                    positions[node.id] = { slot, depth: node.depth }
                    origin = Math.min(origin, slot)
                })
            })

            // Contours are relative, so the leftmost node can land below zero.
            if (origin !== 0 && origin !== Infinity) {
                Object.values(positions).forEach((at) => {
                    at.slot -= origin
                })
            }

            const horizontal = this.orientation === 'horizontal'
            const crossPitch = horizontal
                ? this.nodeHeight + this.verticalGap
                : this.nodeWidth + this.horizontalGap
            const mainPitch = horizontal
                ? this.nodeWidth + this.horizontalGap
                : this.nodeHeight + this.verticalGap

            const resolved = {}
            let maxX = 0
            let maxY = 0

            Object.entries(positions).forEach(([id, at]) => {
                const cross = at.slot * crossPitch
                const main = at.depth * mainPitch

                const x = horizontal ? main : cross
                const y = horizontal ? cross : main

                resolved[id] = { x, y }
                maxX = Math.max(maxX, x + this.nodeWidth)
                maxY = Math.max(maxY, y + this.nodeHeight)
            })

            this.positions = resolved
            this.bounds = { width: maxX, height: maxY }
        },

        isVisible(id) {
            return this.positions[id] !== undefined
        },

        styleFor(id) {
            const at = this.positions[id]

            if (! at) {
                return 'display:none'
            }

            return `transform:translate(${at.x}px, ${at.y}px);width:${this.nodeWidth}px;height:${this.nodeHeight}px`
        },

        // ── connectors ───────────────────────────────────────────────────────

        /**
         * Orthogonal elbows, the shape an org chart is read in: leave the
         * parent from the centre of its trailing edge, turn once halfway down
         * the gap, and arrive at the centre of the child's leading edge.
         */
        get connectors() {
            const horizontal = this.orientation === 'horizontal'
            const paths = []

            Object.keys(this.positions).forEach((id) => {
                const from = this.positions[id]

                this.visibleChildren(id).forEach((childId) => {
                    const to = this.positions[childId]

                    if (! to) {
                        return
                    }

                    if (horizontal) {
                        const x1 = from.x + this.nodeWidth
                        const y1 = from.y + this.nodeHeight / 2
                        const x2 = to.x
                        const y2 = to.y + this.nodeHeight / 2
                        const mid = x1 + (x2 - x1) / 2

                        paths.push({
                            id: `${id}-${childId}`,
                            d: roundedPath([
                                { x: x1, y: y1 },
                                { x: mid, y: y1 },
                                { x: mid, y: y2 },
                                { x: x2, y: y2 },
                            ]),
                        })

                        return
                    }

                    const x1 = from.x + this.nodeWidth / 2
                    const y1 = from.y + this.nodeHeight
                    const x2 = to.x + this.nodeWidth / 2
                    const y2 = to.y
                    const mid = y1 + (y2 - y1) / 2

                    paths.push({
                        id: `${id}-${childId}`,
                        d: roundedPath([
                            { x: x1, y: y1 },
                            { x: x1, y: mid },
                            { x: x2, y: mid },
                            { x: x2, y: y2 },
                        ]),
                    })
                })
            })

            return paths
        },

        /**
         * Every connector as one `d`. A path may hold any number of `M`
         * subpaths, and one element beats an `x-for`: Alpine's template
         * directive needs an HTML `<template>`, but a template written inside
         * `<svg>` is parsed into the SVG namespace and never renders.
         */
        get connectorPath() {
            return this.connectors.map((edge) => edge.d).join(' ')
        },

        // ── collapse ─────────────────────────────────────────────────────────

        toggle(id) {
            if (! this.collapsible || ! this.hasChildren(id)) {
                return
            }

            this.collapsed[id] = ! this.isCollapsed(id)
            this.layout()
        },

        /*
         * Both re-centre, because either one moves most of the tree: the
         * bounding box changes underneath a pan that was aimed at the old one,
         * and whatever you were looking at ends up off to one side.
         *
         * Centred, not fitted — the scale is the reader's, and `fit()` is its
         * own button for when they want it back.
         */
        expandAll() {
            this.collapsed = {}
            this.layout()
            this.center()
        },

        collapseAll() {
            // Roots stay open, or the canvas empties and there is nothing to
            // click to get back.
            this.nodes.forEach((node) => {
                if (this.hasChildren(node.id) && this.depthOf[node.id] > 0) {
                    this.collapsed[node.id] = true
                }
            })

            this.layout()
            this.center()
        },

        // ── viewport ─────────────────────────────────────────────────────────

        /**
         * The cached surface size. Never measures.
         *
         * Reading it during a pan is what made large trees crawl: the pan
         * writes the layer's transform, `getBoundingClientRect` then has to
         * flush that write to answer, and flushing means laying out every card
         * on the canvas — a full relayout per frame, once for `clampPan` and
         * again for the minimap's frame.
         */
        viewport() {
            return this.viewportBox
        },

        /** Refresh the cache. Only on the events that can actually resize the surface. */
        measureViewport() {
            const rect = this.$refs.viewport?.getBoundingClientRect()

            if (rect) {
                this.viewportBox = { width: rect.width, height: rect.height }
            }

            return this.viewportBox
        },


        /** Frame the whole tree. Allowed below the zoom floor — a big tree should still fit. */
        fit() {
            const box = this.viewport()

            if (! this.bounds.width || ! this.bounds.height || ! box.width) {
                return
            }

            const padding = 32
            const scale = Math.min(
                (box.width - padding * 2) / this.bounds.width,
                (box.height - padding * 2) / this.bounds.height,
                this.zoomRange.max,
            )

            this.scale = scale > 0 ? scale : 1
            this.center()
        },

        center() {
            const box = this.viewport()

            this.offsetX = (box.width - this.bounds.width * this.scale) / 2
            this.offsetY = (box.height - this.bounds.height * this.scale) / 2
            this.clampPan()
        },

        /** Multiplicative, like Circuit: each press is a fixed proportion, not a fixed amount. */
        zoomBy(factor, anchor = null) {
            const next = clamp(this.scale * factor, this.zoomRange.min, this.zoomRange.max)

            if (next === this.scale) {
                return
            }

            this.touched = true

            // Keep whatever sits under the cursor pinned while the scale changes.
            if (anchor) {
                const ratio = next / this.scale

                this.offsetX = anchor.x - (anchor.x - this.offsetX) * ratio
                this.offsetY = anchor.y - (anchor.y - this.offsetY) * ratio
            }

            this.scale = next
            this.clampPan()
        },

        onWheel(event) {
            if (! event.ctrlKey && ! event.metaKey && Math.abs(event.deltaY) < 2) {
                return
            }

            event.preventDefault()

            const box = this.$refs.viewport.getBoundingClientRect()

            this.zoomBy(
                event.deltaY > 0 ? 0.9 : 1.1,
                { x: event.clientX - box.left, y: event.clientY - box.top },
            )
        },

        onPointerDown(event) {
            // Let clicks through to cards and their links.
            if (event.target.closest('[data-lineage-node]')) {
                return
            }

            this.touched = true
            this.panning = true
            this.panOrigin = { x: event.clientX - this.offsetX, y: event.clientY - this.offsetY }
            // The one point in a pan where measuring is safe and worth it.
            this.measureViewport()
            this.$refs.viewport.setPointerCapture?.(event.pointerId)
        },

        /**
         * Pointer moves arrive faster than the screen redraws — a 120Hz mouse
         * over a 60Hz display sends two for every frame that can show them, and
         * more still when the browser replays coalesced ones. Only the latest
         * position matters, so record it and do the work once, on the frame.
         */
        onPointerMove(event) {
            if (! this.panning) {
                return
            }

            this.panTarget = { x: event.clientX, y: event.clientY }

            if (this.panFrame !== null) {
                return
            }

            this.panFrame = requestAnimationFrame(() => {
                this.panFrame = null

                if (! this.panning || ! this.panTarget) {
                    return
                }

                this.offsetX = this.panTarget.x - this.panOrigin.x
                this.offsetY = this.panTarget.y - this.panOrigin.y
                this.clampPan()
            })
        },

        onPointerUp(event) {
            this.panning = false
            this.panTarget = null

            if (this.panFrame !== null) {
                cancelAnimationFrame(this.panFrame)
                this.panFrame = null
            }

            this.$refs.viewport.releasePointerCapture?.(event.pointerId)
        },

        /**
         * Keep the tree from being panned off the screen entirely.
         *
         * Nothing about the canvas says how far it goes, so panning into empty
         * space has no natural stop — and a tree you can no longer see is one
         * you cannot navigate back to. The visible area has to keep overlapping
         * the tree's box by PAN_MARGIN, capped at the tree's own size so a
         * single small node cannot demand more overlap than it has to give.
         */
        clampPan() {
            const box = this.viewport()

            if (! this.nodes.length || ! box.width) {
                return
            }

            const clampAxis = (value, extent, surface) => {
                const span = extent * this.scale
                const keep = Math.min(PAN_MARGIN, span)
                const lower = keep - span
                const upper = surface - keep

                // A tree wider than the surface makes these cross over; then
                // any value between them is fine and clamping is a no-op.
                return upper < lower ? value : clamp(value, lower, upper)
            }

            this.offsetX = clampAxis(this.offsetX, this.bounds.width, box.width)
            this.offsetY = clampAxis(this.offsetY, this.bounds.height, box.height)
        },

        // ── minimap ──────────────────────────────────────────────────────────

        /** Scale and centring that fit the whole tree inside the minimap frame. */
        get minimapProjection() {
            const boxWidth = this.minimapWidth - MINIMAP_CHROME
            const boxHeight = this.minimapHeight - MINIMAP_CHROME
            const width = Math.max(this.bounds.width, 1)
            const height = Math.max(this.bounds.height, 1)
            const scale = Math.min(boxWidth / width, boxHeight / height)

            return {
                scale,
                // Fitting to the tighter axis leaves slack on the other; split
                // it so the tree sits centred rather than hugging one corner.
                offsetX: (boxWidth - width * scale) / 2,
                offsetY: (boxHeight - height * scale) / 2,
            }
        },

        get minimapNodes() {
            if (! this.nodes.length) {
                return []
            }

            const { scale, offsetX, offsetY } = this.minimapProjection

            return Object.entries(this.positions).map(([id, at]) => ({
                id,
                left: at.x * scale + offsetX,
                top: at.y * scale + offsetY,
                width: Math.max(3, this.nodeWidth * scale),
                height: Math.max(3, this.nodeHeight * scale),
            }))
        },

        /**
         * Where the visible area sits within the whole tree. The layer is drawn
         * at `translate(offset) scale(scale)`, so the tree coordinate at the
         * surface's top-left is `-offset / scale`, and what is on screen spans
         * `surface / scale`.
         */
        get minimapViewport() {
            const box = this.viewport()

            if (! this.nodes.length || ! box.width) {
                return null
            }

            const { scale, offsetX, offsetY } = this.minimapProjection

            return {
                left: (-this.offsetX / this.scale) * scale + offsetX,
                top: (-this.offsetY / this.scale) * scale + offsetY,
                width: (box.width / this.scale) * scale,
                height: (box.height / this.scale) * scale,
            }
        },

        /**
         * Connections as straight centre-to-centre lines — at a fifteenth of
         * the size the orthogonal bends collapse into noise, and what the
         * minimap shows is the tree's shape.
         *
         * Built as markup rather than an x-for for the same reason the main
         * edges are: a <template> inside an <svg> is parsed into the SVG
         * namespace and has no `.content` for Alpine to clone.
         */
        get minimapEdgesMarkup() {
            const { scale, offsetX, offsetY } = this.minimapProjection
            const halfWidth = (this.nodeWidth / 2) * scale
            const halfHeight = (this.nodeHeight / 2) * scale
            let markup = ''

            Object.keys(this.positions).forEach((id) => {
                const from = this.positions[id]

                this.visibleChildren(id).forEach((childId) => {
                    const to = this.positions[childId]

                    if (! to) {
                        return
                    }

                    const x1 = from.x * scale + offsetX + halfWidth
                    const y1 = from.y * scale + offsetY + halfHeight
                    const x2 = to.x * scale + offsetX + halfWidth
                    const y2 = to.y * scale + offsetY + halfHeight

                    markup += `<line x1="${x1}" y1="${y1}" x2="${x2}" y2="${y2}" />`
                })
            })

            return markup
        },

        get layerStyle() {
            return `transform:translate(${this.offsetX}px, ${this.offsetY}px) scale(${this.scale});width:${this.bounds.width}px;height:${this.bounds.height}px`
        },

        /** The grid scrolls and scales with the layer, so it reads as the surface the cards sit on. */
        get gridStyle() {
            const size = GRID_SIZE * this.scale

            return `background-size:${size}px ${size}px;background-position:${this.offsetX}px ${this.offsetY}px`
        },
    }))
})
