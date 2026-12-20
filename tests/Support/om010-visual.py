"""OM-010 visual matrix. Run against the disposable loopback U15 laboratory."""
import argparse
import asyncio
import json
import os
from pathlib import Path
from urllib.parse import urlparse

from playwright.async_api import async_playwright

SCREENS = {
    "hoy": "/dashboard", "stock": "/stock", "reubicacion": "/stock/reubicar",
    "articulos": "/articulos", "articulo-alta": "/articulos/crear",
    "entradas": "/entradas", "entrada-alta": "/entradas/crear",
    "pedidos": "/solicitudes-mercancia", "pedido-alta": "/solicitudes-mercancia/crear",
    "carga": "/salidas/pedidos-pendientes", "expediciones": "/salidas/expediciones",
    "albaranes": "/gestion/albaranes", "clientes": "/clientes", "usuarios": "/usuarios",
    "deca": "/deca", "planificacion": "/planificacion-capacidad",
    "picking": "/gestion/preparacion-guiada", "panel-turno": "/gestion/panel-turno",
    "packing": "/gestion/packing", "recuentos": "/stock/recuentos",
    "devoluciones": "/devoluciones", "calidad": "/calidad/inspecciones",
    "almacen-visual": "/almacen-visual", "direccion": "/direccion/indicadores",
    "preliquidacion": "/operaciones-diarias/preliquidacion", "pda": "/terminal-pda",
}
SIZES = ((1920, 1080), (1536, 864), (1440, 900), (1366, 768),
         (1024, 768), (768, 1024), (390, 844))
CRITICAL = {"hoy", "stock", "reubicacion", "articulo-alta", "entrada-alta",
            "pedido-alta", "albaranes", "picking", "panel-turno", "packing", "pda"}
SUPPLEMENTAL = {
    "buscador": "/dashboard", "menu": "/dashboard", "portal": "/mi-portal/atencion",
    "entrada-distribucion": "/entradas/crear", "stock-acciones": "/stock", "stock-descarga": "/stock",
}
MEASURE = r"""() => {
    const viewport = document.documentElement.clientWidth;
    const visible = el => {
        const rect = el.getBoundingClientRect();
        const style = getComputedStyle(el);
        return rect.width && rect.height && style.visibility !== 'hidden' && style.display !== 'none';
    };
    const scrollParent = el => {
        for (let parent = el.parentElement; parent && parent !== document.body; parent = parent.parentElement) {
            if (/^(auto|scroll)$/.test(getComputedStyle(parent).overflowX)
                && parent.scrollWidth > parent.clientWidth + 2
                && parent.getBoundingClientRect().right <= viewport + 2) return parent;
        }
        return null;
    };
    const summary = el => ({
        tag: el.tagName, class: typeof el.className === 'string' ? el.className : '',
        left: Math.round(el.getBoundingClientRect().left),
        right: Math.round(el.getBoundingClientRect().right),
        text: (el.getAttribute('aria-label') || el.textContent || '').trim().replace(/\s+/g,' ').slice(0,55)
    });
    const main = document.querySelector('main') || document.body;
    const measurements = [...main.querySelectorAll('h1,h2,form,input,select,button,a,dialog,table')]
        .filter(visible)
        .filter(el => el.getBoundingClientRect().right > viewport + 2 && !scrollParent(el));
    const internal = [...main.querySelectorAll('table')].filter(visible).filter(scrollParent);
    const gutters = main.firstElementChild?.getBoundingClientRect() || main.getBoundingClientRect();
    const box = selector => {
        const el = document.querySelector(selector);
        if (!el || !visible(el)) return null;
        const rect = el.getBoundingClientRect();
        return {width: Math.round(rect.width), height: Math.round(rect.height),
            top: Math.round(rect.top), bottom: Math.round(rect.bottom), right: Math.round(rect.right)};
    };
    const overlaps = [];
    for (const [headingSelector, actionSelector] of [
        ['.app-topbar-copy strong, .app-topbar-meta', '.app-topbar-end :is(a,button)'],
        ['.ops-page-headline :is(h1,h2,.ops-page-meta)', '.ops-page-header .ops-page-actions :is(a,button)'],
    ]) {
        const actions = [...document.querySelectorAll(actionSelector)].filter(visible);
        for (const heading of [...document.querySelectorAll(headingSelector)].filter(visible)) {
            const range = document.createRange();
            range.selectNodeContents(heading);
            const intersects = [...range.getClientRects()].some(text => actions.some(action => {
                const button = action.getBoundingClientRect();
                return Math.min(text.right, button.right) - Math.max(text.left, button.left) > 2
                    && Math.min(text.bottom, button.bottom) - Math.max(text.top, button.top) > 2;
            }));
            if (intersects) overlaps.push(heading.textContent.trim().slice(0, 60));
        }
    }
    const luminance = rgb => rgb.slice(0, 3).map(value => value / 255)
        .map(value => value <= .04045 ? value / 12.92 : ((value + .055) / 1.055) ** 2.4)
        .reduce((sum, value, index) => sum + value * [.2126, .7152, .0722][index], 0);
    const rgb = color => color.match(/[\d.]+/g)?.map(Number) || [];
    const contrast = [...document.querySelectorAll(
        '.app-topbar-copy strong, .stock-intro-card .ops-toolbar-links a, ' +
        '#global-search-title, .app-drawer[aria-hidden="false"] .ops-nav-link strong'
    )].filter(visible).flatMap(el => {
        for (let surface = el; surface; surface = surface.parentElement) {
            const fill = rgb(getComputedStyle(surface).backgroundColor);
            if (fill.length < 3 || (fill.length === 4 && fill[3] < .95)) continue;
            const values = [luminance(rgb(getComputedStyle(el).color)), luminance(fill)].sort((a,b) => a-b);
            return [Math.round(1000 * (values[1] + .05) / (values[0] + .05)) / 1000];
        }
        return [];
    });
    return {
        viewport, viewportHeight: document.documentElement.clientHeight,
        pageWidth: document.documentElement.scrollWidth,
        innerWidth: Math.round(gutters.width), leftGutter: Math.round(gutters.left),
        offscreen: measurements.slice(0, 14).map(summary), offscreenTotal: measurements.length,
        overlaps,
        contrastMin: contrast.length ? Math.min(...contrast) : null,
        internalTables: internal.length, firstHeading: main.querySelector('h1,h2')?.textContent?.trim().slice(0,90) || '',
        topbar: box('.app-topbar'), breadcrumb: box('.ops-breadcrumb'),
        actions: box('.stock-intro-card .ops-toolbar-links'),
        transport: box('[data-transport-mode-fields]'), modal: box('dialog[open]'),
        drawer: box('.app-drawer[aria-hidden="false"] .app-drawer-panel'),
        forcedClipping: [...main.querySelectorAll('[title]')].filter(visible)
            .filter(el => el.scrollWidth > el.clientWidth + 2 && getComputedStyle(el).overflowX === 'hidden').length,
    };
}"""


async def audit(args):
    origin = urlparse(args.url)
    if origin.scheme != "http" or origin.hostname != "127.0.0.1" or not origin.port:
        raise ValueError("This runner accepts an explicit loopback HTTP laboratory only.")
    args.output.mkdir(parents=True, exist_ok=True)
    async with async_playwright() as pw:
        browser = await pw.chromium.launch(channel="chrome", headless=True)
        async def local_only(route):
            target = urlparse(route.request.url)
            if target.hostname == origin.hostname and target.port == origin.port:
                await route.continue_()
            else:
                await route.abort()
        async def authenticate(user):
            login = await browser.new_context()
            await login.route("**/*", local_only)
            page = await login.new_page()
            await page.goto(args.url + "/login", wait_until="domcontentloaded")
            await page.locator('input[name="email"]').fill(user)
            await page.locator('input[name="password"]').fill(os.environ["OM010_VISUAL_PASSWORD"])
            await page.locator('button[type="submit"]').first.click()
            await page.wait_for_url(lambda url: urlparse(url).path != "/login")
            state = await login.storage_state()
            await login.close()
            return state
        state = await authenticate(os.environ["OM010_VISUAL_USER"])
        client = os.environ.get("OM010_VISUAL_CLIENT")
        portal_state = await authenticate(client) if client and not args.only_base else None
        screens = {} if args.only_supplemental else SCREENS.copy()
        if not args.only_base:
            screens.update((name, path) for name, path in SUPPLEMENTAL.items()
                           if name != "portal" or portal_state)
        if args.screen:
            screens = {name: screens[name] for name in args.screen}
        results = []
        profiles = [(w, h, 1) for w, h in SIZES] + [(1440, 900, z) for z in (1.25, 1.5)]
        for width, height, zoom in profiles:
            context = await browser.new_context(storage_state=state,
                viewport={"width": round(width / zoom), "height": round(height / zoom)},
                device_scale_factor=zoom, reduced_motion="reduce")
            await context.route("**/*", local_only)
            page = await context.new_page()
            errors = []
            def observe(tab):
                tab.on("pageerror", lambda error: errors.append(str(error)))
                tab.on("console", lambda msg: errors.append(msg.text) if msg.type == "error"
                    and not msg.text.startswith("Failed to load resource:") else None)
                tab.on("requestfailed", lambda req: errors.append(f"{req.url}: {req.failure}")
                    if urlparse(req.url).hostname == origin.hostname
                    and not (req.failure == 'net::ERR_ABORTED'
                             and urlparse(req.url).path == '/brand/maximo-icon.png') else None)
                tab.on("response", lambda res: errors.append(f"{res.status} {res.url}")
                    if res.status >= 400 and res.request.resource_type in {"script", "stylesheet"} else None)
            observe(page)
            portal_context = None
            for name, path in screens.items():
                if zoom != 1 and name not in CRITICAL and name not in SUPPLEMENTAL:
                    continue
                if name == "menu" and width / zoom >= 1024:
                    continue
                tab = page
                if name == "portal":
                    portal_context = await browser.new_context(storage_state=portal_state,
                        viewport={"width": round(width / zoom), "height": round(height / zoom)},
                        device_scale_factor=zoom, reduced_motion="reduce")
                    await portal_context.route("**/*", local_only)
                    tab = await portal_context.new_page()
                    observe(tab)
                errors.clear()
                response = await tab.goto(args.url + path, wait_until="load")
                await tab.evaluate("document.fonts.ready")
                interaction = None
                if name == "buscador":
                    trigger = tab.locator("[data-global-search-open]")
                    await trigger.click()
                    await tab.locator("#global-search-query").fill("NIMBO")
                    await tab.locator("[data-search-results]").get_by_role("link").first.wait_for()
                elif name == "menu":
                    trigger = tab.locator("[data-drawer-toggle]")
                    await trigger.click()
                    await tab.locator('.app-drawer[aria-hidden="false"]').wait_for()
                elif name == "entrada-distribucion":
                    mode = tab.locator("[data-transport-mode]")
                    carrier = tab.locator('[name="transport[carrier_name]"]')
                    await mode.select_option("monge")
                    own_vehicle = await tab.locator("[data-transport-monge]").is_visible()
                    hides_carrier = not await carrier.is_visible()
                    await mode.select_option("subcontracted")
                    shows_carrier = await carrier.is_visible()
                    await mode.select_option("")
                    interaction = dict(transport_modes=own_vehicle and hides_carrier and shows_carrier)
                elif name == "stock-descarga":
                    client_id = await tab.locator('.stock-filters select[name="client_id"] option[value]:not([value=""])').first.get_attribute('value')
                    response = await tab.goto(args.url + path + f"?client_id={client_id}", wait_until="load")
                    trigger = tab.locator('[data-stock-export-trigger]')
                    await trigger.click()
                    await tab.locator('dialog[open]').wait_for()
                elif name == "pda":
                    await tab.locator('[data-pda-login-panel]:visible, [data-pda-work-panel]:visible').first.wait_for()
                metrics = await tab.evaluate(MEASURE)
                filename = f"{name}-{width}x{height}-{zoom:g}.jpg"
                if args.capture_all or name in CRITICAL or name in SUPPLEMENTAL or (width, height) in {(1440, 900), (390, 844)}:
                    await tab.screenshot(path=str(args.output / filename), type="jpeg", quality=76,
                                          animations="disabled")
                if name in {"buscador", "menu", "stock-descarga"}:
                    await tab.keyboard.press("Escape")
                    interaction = dict(restored_focus=await trigger.evaluate("el => el === document.activeElement"))
                results.append(dict(screen=name, path=path, status=response.status, zoom=zoom,
                                    landed=urlparse(tab.url).path, interaction=interaction,
                                    width=width, height=height, errors=errors.copy(), **metrics))
                if portal_context:
                    await portal_context.close()
                    portal_context = None
            await context.close()
        (args.output / "matrix.json").write_text(json.dumps(results, ensure_ascii=False, indent=2), encoding="utf-8")
        await browser.close()
        print(f"{len(results)} renders | non-200: {sum(row['status'] != 200 for row in results)}"
              f" | page overflow: {sum(row['pageWidth'] > row['viewport'] + 2 for row in results)}"
              f" | local errors: {sum(bool(row['errors']) for row in results)}", flush=True)
        if args.assert_layout:
            assert_layout(results)


def assert_layout(results):
    failures = []
    for row in results:
        screen = row["screen"]
        case = f"{screen}@{row['width']}x{row['height']}:{row['zoom']}"
        if row["status"] != 200 or row["landed"] != row["path"] or row["errors"]:
            failures.append(case + " route or console")
        if row["pageWidth"] > row["viewport"] + 2 or row["offscreenTotal"]:
            failures.append(case + " horizontal overflow")
        if row["overlaps"]:
            failures.append(case + " heading overlaps actions: " + ", ".join(row["overlaps"]))
        for surface in (row["modal"], row["drawer"]):
            if surface and (surface["top"] < -2 or surface["right"] > row["viewport"] + 2
                            or surface["bottom"] > row["viewportHeight"] + 2):
                failures.append(case + " overlay outside viewport")
        if row["interaction"] and not all(row["interaction"].values()):
            failures.append(case + " focus or transport controls")
        if screen == "stock-acciones" and row["width"] == 390:
            if row["topbar"]["height"] > 140 or row["actions"]["height"] > 300:
                failures.append(case + " mobile stock layout")
        if screen == "stock-acciones" and row["breadcrumb"]["top"] - row["topbar"]["bottom"] > 24:
            failures.append(case + " excess breadcrumb gap")
        if screen == "entrada-distribucion" and row["viewport"] >= 1200:
            if row["transport"]["width"] < row["innerWidth"] * .75:
                failures.append(case + " receipt transport confined to one column")
    if failures:
        raise SystemExit("\n".join(failures))


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--url", required=True)
    parser.add_argument("--output", type=Path, required=True)
    parser.add_argument("--capture-all", action="store_true")
    parser.add_argument("--assert-layout", action="store_true")
    parser.add_argument("--screen", action="append", choices=sorted(SCREENS.keys() | SUPPLEMENTAL.keys()))
    scope = parser.add_mutually_exclusive_group()
    scope.add_argument("--only-supplemental", action="store_true")
    scope.add_argument("--only-base", action="store_true")
    asyncio.run(audit(parser.parse_args()))
