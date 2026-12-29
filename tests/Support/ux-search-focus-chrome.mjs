import assert from 'node:assert/strict';
import { mkdir } from 'node:fs/promises';
import { join } from 'node:path';
import { pathToFileURL } from 'node:url';

const origin = new URL(process.env.WMS_UX_ORIGIN);
assert.equal(origin.protocol, 'http:');
assert.equal(origin.hostname, '127.0.0.1');
assert.ok(process.env.WMS_UX_EMAIL && process.env.WMS_UX_PASSWORD && process.env.WMS_UX_REFERENCE);
const { chromium } = await import(pathToFileURL(process.env.WMS_PLAYWRIGHT_MODULE));
const browser = await chromium.launch({
    channel: 'chrome',
    headless: true,
    args: ['--disable-background-networking'],
});
const desktop = { width: 1366, height: 768 };
const mobile = { width: 390, height: 844 };
const out = process.env.WMS_UX_REPORT_DIR;
if (out) await mkdir(out, { recursive: true });

function hasFocus(locator) {
    return locator.evaluate(element => element === document.activeElement);
}

try {
    const context = await browser.newContext({ viewport: desktop });
    await context.route('**/*', route => {
        return new URL(route.request().url()).origin === origin.origin ? route.continue() : route.abort();
    });
    const page = await context.newPage();
    await page.goto(new URL('/login', origin).href);
    await page.locator('input[name=email]').fill(process.env.WMS_UX_EMAIL);
    await page.locator('input[name=password]').fill(process.env.WMS_UX_PASSWORD);
    await page.locator('button[type=submit]').first().click();
    await page.waitForURL(new URL('/dashboard', origin).href);

    const search = page.getByRole('button', { name: 'Buscar', exact: true });
    const dialog = page.getByRole('dialog', { name: 'Buscar en MAXIMO' });
    const input = dialog.getByRole('searchbox', { name: 'Referencia o nombre' });
    const close = dialog.getByRole('button', { name: 'Cerrar búsqueda' });
    const desktopMenu = page.locator('[data-drawer-desktop]');
    const mobileMenu = page.locator('[data-drawer-toggle]').first();
    const wrongRestorations = [];

    for (const [size, nextSize, menu] of [[desktop, mobile, desktopMenu], [mobile, desktop, mobileMenu]]) {
        await page.setViewportSize(size);
        await menu.waitFor();
        await menu.focus();
        assert.ok(await hasFocus(menu));

        await page.keyboard.press('Control+k');
        await input.waitFor();
        assert.ok(await hasFocus(input));
        await page.keyboard.press('Shift+Tab');
        assert.ok(await hasFocus(close));
        await page.keyboard.press('Tab');
        assert.ok(await hasFocus(input));
        await page.keyboard.press('Escape');
        await dialog.waitFor({ state: 'hidden' });
        assert.ok(await hasFocus(menu), 'Escape conserva el control visible al mismo ancho');

        await page.keyboard.press('Control+k');
        await input.waitFor();
        assert.ok(await hasFocus(input));
        await page.setViewportSize(nextSize);
        await menu.waitFor({ state: 'hidden' });
        await page.keyboard.press('Escape');
        await dialog.waitFor({ state: 'hidden' });
        const active = await page.evaluate(() => {
            const element = document.activeElement;
            return element.matches('[data-global-search-open]') ? 'Buscar' : element.tagName;
        });
        console.log(`Cruce ${size.width} → ${nextSize.width}, foco tras Escape: ${active}`);
        if (active !== 'Buscar') wrongRestorations.push(`${size.width} → ${nextSize.width}: ${active}`);
        if (out) await page.screenshot({ path: join(out, `escape-${size.width}-${nextSize.width}.png`) });
    }

    for (const size of [desktop, mobile]) {
        await page.setViewportSize(size);
        await search.focus();
        await page.keyboard.press('Enter');
        await input.waitFor();
        assert.ok(await hasFocus(input));
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));

        const lookup = page.waitForResponse(response => {
            return response.request().method() === 'POST'
                && response.request().resourceType() === 'fetch'
                && response.request().postDataJSON()?.q === process.env.WMS_UX_REFERENCE;
        });
        await input.fill(process.env.WMS_UX_REFERENCE);
        assert.ok((await lookup).ok(), 'Búsqueda real en la base aislada');
        const results = dialog.locator('[data-search-results] a');
        await results.nth(1).waitFor();
        await page.keyboard.press('ArrowDown');
        assert.ok(await hasFocus(results.nth(0)));
        await page.keyboard.press('ArrowDown');
        assert.ok(await hasFocus(results.nth(1)));
        await page.keyboard.press('ArrowUp');
        assert.ok(await hasFocus(results.nth(0)));
        if (out) await page.screenshot({ path: join(out, `resultados-${size.width}.png`) });
        const destination = new URL(await results.first().getAttribute('href'), origin).href;
        await page.keyboard.press('Enter');
        await page.waitForURL(destination);
        await page.locator('.order-code').waitFor();
        console.log(`${size.width} px: teclado, dos pedidos reales de prueba, Intro abre ${new URL(destination).pathname}`);
        await page.goto(new URL('/dashboard', origin).href);
    }

    await page.setViewportSize(mobile);
    await mobileMenu.press('Enter');
    await page.locator('[data-app-drawer] [data-drawer-close]').waitFor();
    await page.keyboard.press('Control+k');
    await input.waitFor();
    await page.keyboard.press('Escape');
    await dialog.waitFor({ state: 'hidden' });
    assert.ok(await hasFocus(search), 'El menú móvil entrega el foco a Buscar');
    console.log('Menú móvil → Ctrl+K → Escape: Buscar');

    assert.deepEqual(wrongRestorations, [], 'El cierre debe recuperar un foco accionable tras cada cambio de ancho');
} finally {
    await browser.close();
}
