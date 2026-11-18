// Cross-checks every URL in the Postman collections against the real app routes.
// Usage:
//   php artisan route:list --json > documentation/postman/_routes_check.json
//   node documentation/postman/_verify_routes.cjs
//   rm documentation/postman/_routes_check.json   (temp file; gitignored)
const fs = require('fs');

const routes = JSON.parse(fs.readFileSync(__dirname + '/_routes_check.json', 'utf8'));
// route:list emits URIs with escaped slashes (api\/admin\/v1\/...) and route params
// as {id}; Postman collections use plain slashes and :id. Normalize both sides:
//   - strip backslashes
//   - collapse every path-parameter placeholder to a single token "*"
const norm = (s) => s.replace(/\\\//g, '/').replace(/\{[^}]+\}/g, '*').replace(/:[^/]+/g, '*');
const real = new Set(routes.flatMap((route) =>
  route.method.split('|').map((method) => method + '|' + norm(route.uri))
));

// Filenames use a space ("Admin APIs.postman_collection.json"), matching what the
// _build_*.cjs scripts actually write — not a hyphen.
const files = {
  Admin: ['Admin APIs', 'api/admin/'],
  Tenant: ['Tenant APIs', 'api/tenant/'],
  Vendor: ['Vendor APIs', 'api/vendor/'],
  User: ['User APIs', 'api/user/'],
  Platform: ['Platform APIs', 'api/platform/'],
};

let problems = 0, total = 0;
const missing = [];

for (const [surf, [fname, pfx]] of Object.entries(files)) {
  const col = JSON.parse(fs.readFileSync(__dirname + '/' + fname + '.postman_collection.json', 'utf8'));
  const walk = (items) => items.forEach((it) => {
    if (it.item) { walk(it.item); return; }
    total++;
    const m = it.request.method;
    const url = it.request.url;
    const raw = (typeof url === 'string' ? url : url.raw).split('?')[0];
    // {{adminUrl}}/v1/x -> api/admin/v1/x (surface vars carry the /api/<surface> part);
    // {{baseUrl}}/api/x -> api/x (root-host vars, e.g. inbound webhook receivers).
    const uri = norm(raw.replace('{{platformUrl}}/', 'api/platform/v1/').replace(/^\{\{\w+Url\}\}\/v1\//, pfx + 'v1/').replace(/^\{\{baseUrl\}\}\//, ''));
    if (!real.has(m + '|' + uri)) { missing.push(`MISSING [${surf}] ${m} ${raw.replace(/^\{\{\w+Url\}\}\//, pfx)}`); problems++; }
  });
  walk(col.item);
}

console.log(`Checked ${total} request URLs across ${Object.keys(files).length} collections.`);
if (problems === 0) {
  console.log('PASS: every generated URL matches a real route.');
} else {
  console.log(`FAIL: ${problems} URL(s) do not match real routes:`);
  missing.forEach((m) => console.log('  ' + m));
  process.exitCode = 1;
}
