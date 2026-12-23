const { chromium } = require("playwright");
const assert = require("node:assert/strict");
const ui = "http://127.0.0.1:18994",
    api = "http://127.0.0.1:18993";
(async () => {
    const launch = () =>
        chromium.launch({
            headless: true,
            executablePath: process.env.CHROMIUM_EXECUTABLE || undefined,
        });
    let b = await launch();
    const ctx = await b.newContext({
        locale: "en-US",
        serviceWorkers: "block",
    });
    let p = await ctx.newPage(),
        purchases = [],
        repeats = 0,
        dropped = false;
    p.setDefaultTimeout(18000);
    let submitted = 0,
        failure;
    async function intercept(route) {
        let req = route.request(),
            u = new URL(req.url());
        if (u.origin === ui) return route.continue();
        if (
            u.origin !== "http://localhost:8000" ||
            !u.pathname.startsWith("/api/user/v1/")
        )
            return route.abort();
        const h = {
            "access-control-allow-origin": ui,
            "access-control-allow-credentials": "true",
            "access-control-allow-headers":
                req.headers()["access-control-request-headers"] || "*",
            "access-control-allow-methods": "GET, POST, PUT, DELETE, OPTIONS",
        };
        if (req.method() === "OPTIONS")
            return route.fulfill({ status: 204, headers: h });
        if (req.method() === "POST" && u.pathname.endsWith("/checkout"))
            submitted++;
        try {
            const r = await route.fetch({
                url: api + u.pathname + u.search,
                maxRedirects: 0,
                timeout: 160000,
            });

            if (u.pathname.endsWith("/buy-again")) repeats++;
            if (
                u.pathname.endsWith("/checkout") &&
                req.method() === "POST" &&
                r.ok()
            ) {
                assert.equal(r.status(), 201);
                const inv = (await r.json()).data.invoice;
                purchases.push([inv.id, inv.orders.map((o) => o.id)]);
                if (!dropped) {
                    dropped = true;
                    console.log(
                        "deliberately dropping",
                        JSON.stringify(purchases),
                    );
                    return await route.abort("connectionreset");
                }
            }
            if (!r.ok()) {
                const err = await r.json().catch(() => ({}));
                console.log(
                    "errors",
                    Object.keys(err.errors || {}),
                    err.errors?.code || "",
                );
            }
            await route.fulfill({
                response: r,
                headers: { ...r.headers(), ...h },
            });
        } catch (e) {
            if (!/disposed|closed/i.test(e.message)) failure = e;
            await route.abort().catch(() => {});
        }
    }
    await ctx.route("**/*", intercept);
    async function place(account = false) {
        for (const [id, val] of Object.entries({
            first: "Test",
            last: "Buyer",
            line1: "12 Synthetic Street",
            postal: "12345",
            phone: "01012345678",
        }))
            await p.locator("#addr-" + id).fill(val);
        for (const id of ["country", "state", "city"])
            await p.locator("#addr-" + id).selectOption({ index: 1 });
        if (account)
            await p.locator('.new-address input[type="checkbox"]').uncheck();
        await p.locator("#co1 .next-btn").click();
        for (let n of [2, 3]) {
            await p
                .locator("#co" + n + " .radio.option")
                .first()
                .click();
            await p.locator("#co" + n + " .next-btn").click();
        }
        await p.locator(".agree").click();
        console.log("about to confirm");
        await p.locator("button.place").click();
    }
    async function fillCart(account = false) {
        await p.goto(ui + "/product/race-1");
        const ok = p.waitForResponse(
            (r) =>
                r
                    .url()
                    .endsWith(
                        account ? "/v1/cart/items" : "/guest/cart/items",
                    ) &&
                r.request().method() === "POST" &&
                r.ok(),
            { timeout: 37000 },
        );
        ok.catch(() => {});
        await p
            .getByRole("button", { name: /add to cart/i })
            .first()
            .click();
        await ok;
        await p.goto(ui + "/checkout");
    }
    try {
        await fillCart();
        await place();
        await p
            .locator(".purchase-notice button,app-checkout-recovery li a")
            .first()
            .waitFor();
        assert.equal(dropped, true);
        await p.reload();
        const view = p.getByRole("link", { name: "View order" }).first();
        await view.waitFor();
        assert.equal(purchases.length, 1);
        assert.equal(
            await view.getAttribute("href"),
            "/checkout/confirm/" + purchases[0][0],
        );
        console.log("reload found A");
        await view.click();
        await p.waitForURL("**/checkout/confirm/*");
        await p.getByText("Vendor 1", { exact: true }).first().waitFor();
        await p.goto(ui + "/checkout");
        await p.getByRole("button", { name: "Buy again" }).first().dblclick();
        await place();
        await p.waitForURL("**/checkout/confirm/*");
        assert.equal(repeats, 1);
        assert.equal(purchases.length, 2);
        assert.notEqual(purchases[0][0], purchases[1][0]);
        await p.goto(ui + "/checkout");
        await p.getByRole("link", { name: "View order" }).nth(1).waitFor();
        assert.equal(purchases.length, 2);
        const another = await ctx.newPage();
        await another.goto(ui + "/checkout");
        const orders = another.getByRole("link", { name: "View order" });
        await orders.nth(1).waitFor();
        assert.deepEqual(
            (
                await orders.evaluateAll((links) =>
                    links.map((a) => a.getAttribute("href")),
                )
            ).sort(),
            purchases.map(([id]) => "/checkout/confirm/" + id).sort(),
        );
        assert.equal(purchases.length, 2);
        const state = await ctx.storageState();
        await b.close();
        b = await launch();
        const restored = await b.newContext({
            locale: "en-US",
            serviceWorkers: "block",
            storageState: state,
        });
        await restored.route("**/*", intercept);
        p = await restored.newPage();
        p.setDefaultTimeout(23000);
        await p.goto(ui + "/checkout");
        const restoredOrders = p.getByRole("link", { name: "View order" });
        await restoredOrders.nth(1).waitFor();
        assert.equal(await restoredOrders.count(), 2);
        assert.equal(submitted, 2);
        await p.evaluate(() => {
            sessionStorage.clear();
            localStorage.clear();
        });
        await p.reload();
        await p.locator('app-checkout-recovery a[href="/track"]').waitFor();
        assert.equal(await restoredOrders.count(), 0);
        assert.equal(purchases.length, 2);
        console.log(
            "PASSED guest recovery, new tab, cleared storage, invoice/order IDs",
            JSON.stringify(purchases),
            "repeat requests",
            repeats,
        );
        await p.goto(ui + "/auth/sign-in");
        await p.locator("#identity").fill("01012345677");
        await p.locator("#password").fill("TestBuyer@123");
        await p.locator('form button[type="submit"]').click();
        await p.waitForURL((u) => !u.pathname.startsWith("/auth/"));
        await fillCart(true);
        dropped = false;
        await place(true);
        await p
            .locator(".purchase-notice button,app-checkout-recovery li a")
            .first()
            .waitFor();
        await p.waitForLoadState("networkidle");
        assert.equal(dropped, true);
        await p.reload();
        const id = purchases[2][0];
        await p
            .locator(
                'app-checkout-recovery a[href="/account/invoices/' + id + '"]',
            )
            .waitFor();
        assert.equal(submitted, 3);
        assert.equal(purchases.length, 3);
        if (failure) throw failure;
        console.log(
            "PASSED signed-in dropped response and recovery",
            JSON.stringify(purchases[2]),
        );
    } catch (e) {
        console.log("failure:", e.message.slice(0, 450));

        process.exitCode = 1;
    } finally {
        await b.close();
    }
})().catch((e) => {
    console.log(e.message.slice(0, 300));
    process.exitCode = 1;
});
