<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title>CartJoin API</title>
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>🛒</text></svg>">
    <style>
        :root {
            --bg: #0b0d10;
            --panel: #12151a;
            --line: #23272f;
            --text: #e8eaed;
            --muted: #9aa0a8;
            --accent: #2dd4a7;
            --accent-2: #4f8cff;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            background: radial-gradient(1200px 600px at 80% -10%, rgba(79,140,255,.12), transparent 60%),
                        radial-gradient(900px 500px at 10% 110%, rgba(45,212,167,.10), transparent 60%),
                        var(--bg);
            color: var(--text);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }
        .wrap {
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 48px 24px;
            gap: 28px;
        }
        .logo {
            width: 72px; height: 72px;
            border-radius: 20px;
            background: linear-gradient(135deg, var(--accent), var(--accent-2));
            display: grid; place-items: center;
            font-size: 34px;
            box-shadow: 0 8px 40px rgba(45,212,167,.25);
        }
        h1 { font-size: clamp(28px, 5vw, 44px); font-weight: 800; letter-spacing: -0.5px; }
        h1 span { background: linear-gradient(90deg, var(--accent), var(--accent-2)); -webkit-background-clip: text; background-clip: text; color: transparent; }
        .tagline { color: var(--muted); font-size: 16px; max-width: 560px; text-align: center; line-height: 1.6; }
        .badge {
            display: inline-flex; align-items: center; gap: 8px;
            background: var(--panel); border: 1px solid var(--line);
            border-radius: 999px; padding: 8px 16px;
            font-size: 13px; color: var(--muted);
        }
        .dot { width: 8px; height: 8px; border-radius: 50%; background: var(--accent); box-shadow: 0 0 10px var(--accent); animation: pulse 2s infinite; }
        @keyframes pulse { 0%,100% { opacity: 1 } 50% { opacity: .4 } }
        .grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 14px;
            width: 100%;
            max-width: 860px;
        }
        .card {
            background: var(--panel);
            border: 1px solid var(--line);
            border-radius: 14px;
            padding: 18px;
            transition: transform .15s ease, border-color .15s ease;
        }
        .card:hover { transform: translateY(-2px); border-color: rgba(45,212,167,.4); }
        .card h3 { font-size: 13px; text-transform: uppercase; letter-spacing: 1px; color: var(--accent); margin-bottom: 8px; }
        .card p { font-size: 14px; color: var(--muted); line-height: 1.55; }
        .card code { color: var(--text); font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 13px; }
        .stack { display: flex; gap: 20px; flex-wrap: wrap; justify-content: center; color: var(--muted); font-size: 13px; }
        .stack b { color: var(--text); font-weight: 600; }
        footer { padding: 22px; text-align: center; color: #565d66; font-size: 12.5px; border-top: 1px solid var(--line); }
        footer a { color: var(--muted); text-decoration: none; }
        footer a:hover { color: var(--accent); }
    </style>
    <link rel="stylesheet" href="{{ asset('page-loaders/loader.css') }}">
    <script async src="{{ asset('page-loaders/loader.js') }}"></script>
</head>
<body>
    <cj-page-loader></cj-page-loader>
    <script>
        window.addEventListener('load', () => document.querySelector('cj-page-loader')?.remove(), { once: true });
    </script>
    <div class="wrap">
        <div class="logo">🛒</div>
        <h1>CartJoin <span>API</span></h1>
        <p class="tagline">Multi-tenant, multi-vendor marketplace core — one Laravel 12 modular monolith serving the storefront, tenant, vendor and admin surfaces.</p>
        <div class="badge"><span class="dot"></span> All systems operational</div>
        <div class="grid">
            <div class="card">
                <h3>Storefront</h3>
                <p><code>/api/user/v1/*</code> — catalog, cart, checkout, orders &amp; wallet for shoppers.</p>
            </div>
            <div class="card">
                <h3>Tenant</h3>
                <p><code>/api/tenant/v1/*</code> — store operators manage catalog, orders &amp; CMS.</p>
            </div>
            <div class="card">
                <h3>Vendor</h3>
                <p><code>/api/vendor/v1/*</code> — vendor products, inventory, settlements &amp; payouts.</p>
            </div>
            <div class="card">
                <h3>Admin</h3>
                <p><code>/api/admin/v1/*</code> — platform-wide tenancy, finance &amp; reporting.</p>
            </div>
        </div>
        <div class="stack">
            <span><b>Laravel 12</b> · PHP 8.2+</span>
            <span><b>50</b> domain modules</span>
            <span><b>4</b> JWT guards</span>
            <span><b>Single-DB</b> multitenancy</span>
        </div>
    </div>
    <footer>
        Part of <a href="https://github.com/mahmoudkhairy159/Laravel-Multitenancy-Ecommerce-Single-DB">CartJoin</a> — built by Mahmoud Khairy
    </footer>
</body>
</html>
