// Generates api-reference.md endpoint listings from the (verified) Postman collections.
// Usage: node documentation/postman/_gen_apiref.cjs            (writes _apiref_out.md)
// Temporary tooling for the 2026-08-15 api-reference refresh — not a permanent builder.
const fs = require('fs');

const surfaces = [
  ['Admin APIs', 'adminUrl', 'admin'],
  ['Tenant APIs', 'tenantUrl', 'tenant'],
  ['User APIs', 'userUrl', 'user'],
  ['Vendor APIs', 'vendorUrl', 'vendor'],
];

function bodyKeys(bodyObj) {
  let raw;
  try { raw = JSON.parse(bodyObj.raw); } catch (e) { return null; }
  const parts = [];
  const seen = new Set();
  for (const [k, v] of Object.entries(raw)) {
    let key = k.replace(/^(en|ar)\./, '{locale}.');
    if (seen.has(key)) continue;
    seen.add(key);
    if (v !== null && typeof v === 'object' && !Array.isArray(v)) {
      key += '{ ' + Object.keys(v).join(', ') + ' }';
    } else if (Array.isArray(v)) {
      key += (typeof v[0] === 'object' && v[0] !== null) ? '[{ ' + Object.keys(v[0]).join(', ') + ' }]' : '[]';
    }
    parts.push(key);
  }
  return parts.length ? '{ ' + parts.join(', ') + ' }' : '';
}

function pathOf(url, urlVar) {
  let raw = url.raw.split('?')[0];
  if (raw.startsWith('{{baseUrl}}/')) return raw.replace('{{baseUrl}}', '').replace(/\/:[^/]+/g, (m) => '/{' + m.slice(2) + '}'); // full /api/... path (inbound webhook receivers)
  raw = raw.replace(new RegExp('^{{' + urlVar + '}}/v1'), '').replace(/\/:[^/]+/g, (m) => '/{' + m.slice(2) + '}');
  return raw;
}

const out = [];
for (const [fname, urlVar, label] of surfaces) {
  const col = JSON.parse(fs.readFileSync(__dirname + '/' + fname + '.postman_collection.json', 'utf8'));
  out.push('\n===== ' + label.toUpperCase() + ' =====\n');
  for (const folder of col.item) {
    out.push('### ' + folder.name + '\n');
    out.push('```');
    const seenPaths = new Set();
    for (const it of folder.item) {
      const m = it.request.method;
      const p = pathOf(it.request.url, urlVar);
      const dk = m + ' ' + p;
      if (seenPaths.has(dk)) continue; // single/batch + inline/clone variants share a URL
      seenPaths.add(dk);
      let line = (m + ' ').padEnd(7) + p;
      if (it.request.url.query && it.request.url.query.length) {
        line += '  ?' + it.request.url.query.map((q) => q.key.replace(/\[\]$/, '') + (q.key.endsWith('[]') ? '[]' : '=')).join('&');
      }
      if (it.request.body && it.request.body.mode === 'raw') {
        const bk = bodyKeys(it.request.body);
        if (bk) line += '  ' + bk;
      } else if (it.request.body && it.request.body.mode === 'formdata') {
        const keys = it.request.body.formdata.map((f) => f.type === 'file' ? f.key + ' (file)' : f.key).join(', ');
        line += '  { ' + keys + ' }  (multipart)';
      }
      out.push(line);
    }
    out.push('```');
    if (folder.description) {
      out.push('');
      String(folder.description).split('\n').forEach((l) => out.push('> ' + l));
    }
    out.push('');
  }
}
fs.writeFileSync(__dirname + '/_apiref_out.md', out.join('\n'));
console.log('written _apiref_out.md, lines:', out.length);
