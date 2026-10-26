document.addEventListener('alpine:init', () => {
    // Kept inside this callback: Filament assets share one global scope, and a clashing top-level const kills the file.

    // A blank slot between neighbouring roots, so a forest reads as separate trees.
    const ROOT_SEPARATION = 1

    const GRID_SIZE = 16
    const EDGE_CORNER_RADIUS = 12
    // How much of the tree must stay on screen while panning.
    const PAN_MARGIN = 96
    const MINIMAP_CHROME = (1 + 10) * 2

    /** A polyline with rounded corners, the radius capped at half the shorter segment. */
    const roundedPath = (points) => {
        // Zero-length segments have no direction to offset along.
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
        zoomRange: config.zoom ?? { min: 0.25, max: 2 },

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
        // Once the user pans or zooms, the canvas stops re-framing itself.
        touched: false,
        sizeObserver: null,
        visibilityObserver: null,
        autoFit: () => {},
        // Cached: measuring forces a layout of every card, so it happens once per gesture, not per frame.
        viewportBox: { width: 0, height: 0 },
        panTarget: null,
        panFrame: null,

        init() {
            this.index()
            this.applyInitialDepth()
            this.layout()

            // $refs are not populated until after the root's init().
            this.$nextTick(() => this.watchSize())
        },

        /** Re-frames on every settled resize: a canvas born in a hidden tab first reports a squeezed box, not 0×0. */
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

            // Held on the component, or an idle background tab can let it be collected.
            this.sizeObserver = new ResizeObserver(refit)
            this.sizeObserver.observe(element)

            // A tab being shown does not always fire a resize; intersection and pointerenter cover the gap.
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

        /** Parents arrive repaired server-side, so this walks without a cycle guard. */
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

        /** Counted in visible levels: `2` shows the roots and their children. */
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

        layout() {
            const positions = {}

            // Slides sibling subtrees together by the worst overlap across the depths they share; left/right are the running contour.
            const pack = (subtrees, separation = 0) => {
                const shifts = []
                const left = []
                const right = []

                subtrees.forEach((sub) => {
                    let shift = 0

                    // Only shared depths can collide; below the placed siblings the newcomer is free.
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

        /** One `d` for every connector: an x-for <template> inside <svg> lands in the SVG namespace and never renders. */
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

        // Expand and collapse all re-centre, since either moves most of the tree; the scale stays the reader's.
        expandAll() {
            this.collapsed = {}
            this.layout()
            this.center()
        },

        collapseAll() {
            // Roots stay open, or the canvas empties with nothing to click.
            this.nodes.forEach((node) => {
                if (this.hasChildren(node.id) && this.depthOf[node.id] > 0) {
                    this.collapsed[node.id] = true
                }
            })

            this.layout()
            this.center()
        },

        // ── viewport ─────────────────────────────────────────────────────────

        /** The cached surface size; measuring mid-pan would relayout every card each frame. */
        viewport() {
            return this.viewportBox
        },

        measureViewport() {
            const rect = this.$refs.viewport?.getBoundingClientRect()

            if (rect) {
                this.viewportBox = { width: rect.width, height: rect.height }
            }

            return this.viewportBox
        },

        /** May go below the zoom floor so a big tree still fits. */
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

        zoomBy(factor, anchor = null) {
            const next = clamp(this.scale * factor, this.zoomRange.min, this.zoomRange.max)

            if (next === this.scale) {
                return
            }

            this.touched = true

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
            this.measureViewport()
            this.$refs.viewport.setPointerCapture?.(event.pointerId)
        },

        /** Pointer moves outpace frames, so only the latest position is applied, once per frame. */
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

        /** Keeps PAN_MARGIN of the tree on screen, capped at the tree's own size. */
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

                // A tree wider than the surface crosses the bounds; any value is fine then.
                return upper < lower ? value : clamp(value, lower, upper)
            }

            this.offsetX = clampAxis(this.offsetX, this.bounds.width, box.width)
            this.offsetY = clampAxis(this.offsetY, this.bounds.height, box.height)
        },

        // ── minimap ──────────────────────────────────────────────────────────

        get minimapProjection() {
            const boxWidth = this.minimapWidth - MINIMAP_CHROME
            const boxHeight = this.minimapHeight - MINIMAP_CHROME
            const width = Math.max(this.bounds.width, 1)
            const height = Math.max(this.bounds.height, 1)
            const scale = Math.min(boxWidth / width, boxHeight / height)

            return {
                scale,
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

        /** The visible area in tree coordinates: the surface's top-left is -offset / scale. */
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

        /** Straight centre-to-centre lines, as markup for the same SVG-template reason as the main edges. */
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

        get gridStyle() {
            const size = GRID_SIZE * this.scale

            return `background-size:${size}px ${size}px;background-position:${this.offsetX}px ${this.offsetY}px`
        },
    }))
})
