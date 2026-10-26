#!/usr/bin/env node

import { chromium } from 'playwright';
import { mkdir } from 'node:fs/promises';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = dirname(fileURLToPath(import.meta.url));
const outDir = resolve(__dirname, '..', 'docs/images');
const baseUrl = process.env.WORKBENCH_URL ?? 'http://127.0.0.1:8767';

// Each target crops one data-demo section; `then` drives the tree through Alpine before the shot.
const tree = (fn) => (section) => section.locator('.fi-lineage').evaluate(fn);
// Node ids are the seeded employee keys: 2 is Ayesha Malik, the CTO.
const expand = (...ids) => (section) => section.locator('.fi-lineage').evaluate((el, ids) => {
    const data = window.Alpine.$data(el);

    ids.forEach((id) => data.toggle(id));
    data.fit();
}, ids);

const targets = [
    { file: 'org_chart', path: '/admin/org-chart', demo: 'org-chart' },
    { file: 'expanded', path: '/admin/org-chart', demo: 'org-chart', then: expand('2') },
    { file: 'whole_org', path: '/admin/org-chart', demo: 'org-chart', then: tree((el) => { const d = window.Alpine.$data(el); d.expandAll(); d.fit() }) },
    { file: 'categories', path: '/admin/categories', demo: 'categories' },
    { file: 'layout', path: '/admin/org-chart', demo: 'org-chart', viewport: true },
];

const modes = ['light', 'dark'];
const padding = 0;
const viewport = { width: 1280, height: 900 };

async function main() {
    await mkdir(outDir, { recursive: true });

    const browser = await browserWithSession();

    for (const target of targets) {
        for (const mode of modes) {
            const page = await browser.newPage();

            // Filament follows the system scheme by default, so emulating it themes the panel from first paint.
            await page.emulateMedia({ colorScheme: mode });
            await page.addInitScript(() => localStorage.setItem('theme', 'system'));
            await page.goto(`${baseUrl}${target.path}`);
            await page.waitForLoadState('networkidle');
            await page.addStyleTag({ content: 'html { scrollbar-width: none; } ::-webkit-scrollbar { display: none; }' });

            const section = page.locator(`[data-demo="${target.demo}"]`);
            await section.locator('[data-lineage-node]').first().waitFor({ state: 'visible' });

            if (target.then) {
                await target.then(section);
            }

            await page.mouse.move(0, 0);
            await page.waitForTimeout(500);

            const outPath = resolve(outDir, `${target.file}_${mode}.png`);

            if (target.viewport) {
                await page.screenshot({ path: outPath });
            } else {
                const box = await section.locator('.fi-lineage').boundingBox();

                await page.screenshot({
                    path: outPath,
                    clip: { x: box.x - padding, y: box.y - padding, width: box.width + padding * 2, height: box.height + padding * 2 },
                });
            }

            console.log(`saved ${outPath}`);
            await page.close();
        }
    }

    await browser.close();
}

// Signs in once through the workbench's local-only route and shares the session across pages.
async function browserWithSession() {
    const browser = await chromium.launch();
    const context = await browser.newContext({ viewport, deviceScaleFactor: 2 });
    const page = await context.newPage();

    await page.goto(`${baseUrl}/dev-login/${encodeURIComponent('salman@example.com')}`);
    await page.waitForURL((url) => url.toString().includes('/admin'));
    await page.close();

    return { newPage: () => context.newPage(), close: () => browser.close() };
}

main().catch((err) => {
    console.error(err);
    process.exit(1);
});
