// Cross-checks every endpoint line in documentation/api-reference.md against the live route list.
// Usage: php artisan route:list --json > _routes_check.json && node _verify_apiref.cjs
const fs = require('fs');

const doc = fs.readFileSync(__dirname + '/../api-reference.md', 'utf8');
const routes = JSON.parse(fs.readFileSync(__dirname + '/_routes_check.json', 'utf8'));

// Current surface section -> prefix. Endpoint lines look like "GET    /path  ?query" or "GET    /api/webhooks/x/{p}".
const surfaces = [
  ['## Admin API', 'api/admin/v1/'],
  ['## Tenant API', 'api/tenant/v1/'],
  ['## User API', 'api/user/v1/'],
  ['## Vendor Admin API', 'api/vendor/v1/'],
];
const lines = doc.split('\n');
let prefix = null;
const docRoutes = new Set();
for (const line of lines) {
  const h = surfaces.find(([head]) => line.startsWith(head));
  if (h) { prefix = h[1]; continue; }
  if (line.startsWith('## ')) { prefix = null; continue; }
  if (!prefix) continue;
  const m = line.match(/^(GET|POST|PUT|PATCH|DELETE)\s+(\/\S+)/);
  if (!m) continue;
  const p = m[2].startsWith('/api/') ? m[2].slice(1) : prefix + m[2].replace(/^\//, '');
  docRoutes.add(m[1] + '|' + p);
}

const real = new Set(routes.map((r) => {
  const method = r.method.split('|')[0];
  const uri = r.uri.replace(/\{[^}]+\}/g, '{}');
  return method + '|' + uri;
}));
const norm = (s) => s.replace(/\{[^}]+\}/g, '{}');

let missing = 0;
for (const dr of docRoutes) {
  if (!real.has(norm(dr))) { console.log('  STALE IN DOC: ' + dr.replace('|', ' ')); missing++; }
}
const docNorm = new Set([...docRoutes].map(norm));
let uncovered = 0;
for (const r of real) {
  if (!docNorm.has(r)) { console.log('  ROUTE NOT IN DOC: ' + r.replace('|', ' ')); uncovered++; }
}
console.log('doc endpoint lines: ' + docRoutes.size + '; stale: ' + missing + '; live routes not in doc: ' + uncovered + ' (of ' + real.size + ')');
