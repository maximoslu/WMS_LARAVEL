import csv
import os
from pathlib import Path
from urllib.parse import urlparse

from playwright.sync_api import sync_playwright


PORT = int(os.environ.get("WMS_UX_PORT", "19534"))
BASE = f"http://127.0.0.1:{PORT}"
SIZES = [(1920, 1080), (1536, 864), (1440, 900), (1366, 768),
         (1024, 768), (768, 1024), (390, 844)]
OUT = Path(os.environ["WMS_UX_REPORT_DIR"])
PHASE = os.environ["WMS_UX_PHASE"]
assert PHASE in ("antes", "despues")
OUT.mkdir(parents=True, exist_ok=True)


def local_only(route):
    parsed = urlparse(route.request.url)
    if parsed.scheme == "http" and parsed.netloc == f"127.0.0.1:{PORT}":
        route.continue_()
    else:
        route.abort()


def get(page, path):
    response = page.goto(BASE + path)
    assert response.status == 200 and urlparse(page.url).path == urlparse(path).path


def sign_in(browser, user):
    context = browser.new_context()
    context.route("**/*", local_only)
    page = context.new_page()
    page.goto(BASE + "/login")
    page.locator("input[name=email]").fill(user + "-u15@example.test")
    page.locator("input[name=password]").fill(os.environ["WMS_U15_DEMO_PASSWORD"])
    page.locator("button[type=submit]").first.click()
    page.wait_for_url(lambda url: urlparse(url).path != "/login")
    state = context.storage_state()
    context.close()
    return state


def measures(page):
    return page.locator("#main-content").evaluate("""main => {
        const table = document.querySelector('#operational-stock');
        const area = table.closest('.table-wrapper') ?? table.parentElement;
        return {
            main: Math.round(main.getBoundingClientRect().width),
            table_area: Math.round(area.getBoundingClientRect().width),
            page_overflow: document.documentElement.scrollWidth - document.documentElement.clientWidth
        };
    }""")


def menu_links(page):
    return page.locator(".app-drawer-nav a").evaluate_all(
        "(links) => links.map(link => new URL(link.href).pathname).sort().join('|')"
    )


def search(page, term, keyboard):
    if keyboard:
        page.keyboard.press("Control+k")
    else:
        page.locator("[data-global-search-open]").click()
    field = page.locator("#global-search-query")
    field.wait_for()
    with page.expect_response(lambda response: "/busqueda" in response.url or
                              response.request.resource_type == "fetch") as found:
        field.fill(term)
    assert found.value.ok
    page.locator("[data-search-results]").get_by_text(term, exact=False).first.wait_for()
    page.keyboard.press("Escape")
    assert not field.is_visible()


def capture(page, name):
    page.screenshot(path=str(OUT / (name + ".jpg")), type="jpeg", quality=83)


def check_desktop(page, before, capture_admin):
    control = page.locator("[data-drawer-desktop]")
    section = page.locator("[data-navigation-section=transport]")
    section.locator("summary").click()
    assert section.get_attribute("open") is None
    control.focus()
    control.press("Space")
    assert control.get_attribute("aria-expanded") == "false"
    assert page.locator("#app-drawer").evaluate("drawer => drawer.inert")
    assert not page.locator("#app-drawer").is_visible()
    wide = measures(page)
    assert wide["main"] - before["main"] == 252, (before, wide)
    assert wide["page_overflow"] <= 2, wide
    if capture_admin and page.viewport_size["width"] in (1366, 1024):
        capture(page, "despues-stock-" + str(page.viewport_size["width"]))
    page.reload()
    assert control.get_attribute("aria-expanded") == "false"
    control.press("Enter")
    assert control.get_attribute("aria-expanded") == "true"
    assert page.locator("details.is-active-section").first.get_attribute("open") is not None
    assert section.get_attribute("open") is None
    section.locator("summary").click()
    assert section.get_attribute("open") is not None
    return wide


def check_mobile(page):
    control = page.locator("[data-drawer-toggle]")
    control.click()
    assert control.get_attribute("aria-expanded") == "true"
    page.keyboard.press("Escape")
    assert control.get_attribute("aria-expanded") == "false"
    assert control.evaluate("control => document.activeElement === control")


def check_route(page, path):
    with page.expect_navigation() as response:
        page.locator(f".app-drawer-nav a[href$='{path}']:visible").first.click()
    assert response.value.ok and urlparse(page.url).path == path


def check_order_flow(page, width):
    get(page, "/dashboard")
    if width < 1024:
        page.locator("[data-drawer-toggle]").click()
        orders = page.locator(".app-drawer-nav summary").filter(has_text="Pedidos y salidas").locator("..")
        if orders.get_attribute("open") is None:
            orders.locator("summary").click()
    check_route(page, "/solicitudes-mercancia")
    get(page, "/solicitudes-mercancia?search=U15-NIMBO-01")
    with page.expect_navigation() as order:
        page.locator("a[href$='/solicitudes-mercancia/1']:visible").first.click()
    assert order.value.ok
    with page.expect_navigation() as dispatch:
        page.get_by_role("link", name="Ver salida", exact=False).first.click()
    assert dispatch.value.ok and urlparse(page.url).path.startswith("/salidas/")
    page.go_back()
    page.go_back()
    assert page.url.endswith("?search=U15-NIMBO-01")


def check_breakpoint(page):
    width = page.viewport_size["width"]
    height = page.viewport_size["height"]
    desktop = page.locator("[data-drawer-desktop]")
    desktop.click()
    assert desktop.get_attribute("aria-expanded") == "false"
    page.set_viewport_size({"width": 390, "height": 844})
    mobile = page.locator("[data-drawer-toggle]")
    mobile.click()
    assert mobile.get_attribute("aria-expanded") == "true"
    page.set_viewport_size({"width": width, "height": height})
    page.wait_for_function("document.activeElement.matches('[data-drawer-desktop]')")
    assert desktop.get_attribute("aria-expanded") == "false"


rows = []
with sync_playwright() as pw:
    browser = pw.chromium.launch(channel="chrome", headless=True)
    for user in ("admin", "manana"):
        state = sign_in(browser, user)
        for width, height in SIZES:
            context = browser.new_context(storage_state=state, viewport={"width": width, "height": height},
                                          reduced_motion="reduce")
            context.route("**/*", local_only)
            page = context.new_page()
            errors = []
            page.on("pageerror", lambda error: errors.append(str(error)))
            get(page, "/stock?search=U15-NIMBO-01")
            role = "Administracion" if user == "admin" else "Almacen"
            assert page.locator(".app-role-chip").text_content() == role
            assert page.locator("main").get_by_text("U15-NIMBO-01", exact=False).count() > 0
            start = measures(page)
            assert start["page_overflow"] <= 2, start
            links = menu_links(page)
            assert "/salidas/expediciones" in links and "/deca" in links
            if user == "admin" and PHASE == "antes" and width in (1366, 1024, 390):
                capture(page, "antes-stock-" + str(width))
            if user == "admin" and PHASE == "despues" and width == 390:
                capture(page, "despues-stock-390")
            wide = check_desktop(page, start, user == "admin") if PHASE == "despues" and width >= 1024 else start
            if width < 1024:
                check_mobile(page)
            if user == "admin" and width in (1366, 390):
                search(page, "U15-NIMBO-01", width >= 1024)
                assert page.url.endswith("?search=U15-NIMBO-01")
            if width >= 1024:
                check_route(page, "/salidas/expediciones")
                check_route(page, "/deca")
                page.go_back()
                page.go_back()
                assert page.url.endswith("?search=U15-NIMBO-01")
            if user == "admin" and width in (1366, 390):
                check_order_flow(page, width)
                if PHASE == "despues" and width >= 1024:
                    check_breakpoint(page)
            assert not errors, errors
            rows.append({"role": user, "width": width, "height": height,
                         "main": start["main"], "table_area": start["table_area"],
                         "main_wide": wide["main"], "table_area_wide": wide["table_area"],
                         "overflow": wide["page_overflow"], "allowed_links": links})
            context.close()
    client = browser.new_context(storage_state=sign_in(browser, "nimbo"))
    client.route("**/*", local_only)
    page = client.new_page()
    get(page, "/stock")
    assert "/salidas/expediciones" not in menu_links(page)
    assert page.goto(BASE + "/salidas/expediciones").status == 403
    client.close()
    browser.close()

if PHASE == "despues":
    with (OUT / "medidas-antes.csv").open(encoding="utf-8", newline="") as file:
        for old, new in zip(csv.DictReader(file), rows, strict=True):
            for key in ("role", "width", "height", "main", "table_area", "allowed_links"):
                assert old[key] == str(new[key]), (key, old[key], new[key])

with (OUT / f"medidas-{PHASE}.csv").open("w", encoding="utf-8", newline="") as file:
    writer = csv.DictWriter(file, fieldnames=rows[0].keys())
    writer.writeheader()
    writer.writerows(rows)
print(f"{PHASE}: {len(rows)} combinaciones de rol y formato, y permiso de cliente verificado.")
