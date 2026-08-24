// Reverse check: real surface routes that are NOT covered by any Postman collection.
// Usage: node documentation/postman/_reverse_check.cjs   (requires _routes_check.json)
const fs = require('fs');

const routes = JSON.parse(fs.readFileSync(__dirname + '/_routes_check.json', 'utf8'));
const norm = (s) => s.replace(/\\\//g, '/').replace(/\{[^}]+\}/g, '*').replace(/:[^/]+/g, '*');
const files = {
  'api/admin/': 'Admin APIs',
  'api/tenant/': 'Tenant APIs',
  'api/user/': 'User APIs',
  'api/vendor/': 'Vendor APIs',
};

const covered = new Set();
for (const [pfx, fname] of Object.entries(files)) {
  const col = JSON.parse(fs.readFileSync(__dirname + '/' + fname + '.postman_collection.json', 'utf8'));
  const walk = (items) => items.forEach((it) => {
    if (it.item) { walk(it.item); return; }
    const raw = it.request.url.raw.split('?')[0];
    covered.add(it.request.method + '|' + norm(raw.replace(/^\{\{\w+Url\}\}\//, pfx)));
  });
  walk(col.item);
}

const missing = [];
const bySurface = { admin: [], tenant: [], user: [], vendor: [] };
for (const r of routes) {
  const m = r.method.split('|')[0];
  const uri = norm(r.uri);
  if (covered.has(m + '|' + uri)) continue;
  const surf = uri.startsWith('api/admin/') ? 'admin' : uri.startsWith('api/tenant/') ? 'tenant' : uri.startsWith('api/user/') ? 'user' : uri.startsWith('api/vendor/') ? 'vendor' : null;
  if (!surf) continue;
  const act = r.action.as || (r.action.controller ? r.action.controller + '@' + r.action.method : 'closure');
  const line = m + ' /' + r.uri + ' <- ' + act;
  missing.push(line);
  bySurface[surf].push(line);
}
console.log('MISSING FROM COLLECTIONS (' + missing.length + '):');
missing.sort().forEach((x) => console.log('  ' + x));
for (const k of Object.keys(bySurface)) {
  bySurface[k].sort();
  fs.writeFileSync(__dirname + '/_missing_' + k + '.txt', bySurface[k].join('\n') + '\n');
}
