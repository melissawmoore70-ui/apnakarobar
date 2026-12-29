#!/usr/bin/env node
// ==============================================================================
// APNA KAROBAR - Node.js web server
// Serves the EXACT same website files (no design/content change) with:
//   - gzip / brotli compression (cached in memory)
//   - ETag + Last-Modified, correct cache rules
//   - same routing rules as the Apache .htaccess files
//   - /api/*  forwarded to the PHP backend (PHP_BACKEND_URL)
//
// Env vars:
//   PORT              default 3000
//   PHP_BACKEND_URL   e.g. https://yourdomain.com  (where api/*.php is hosted)
//
// Pure Node.js built-ins only (no npm install needed).
// ==============================================================================

'use strict';

const http = require('http');
const fs = require('fs');
const path = require('path');
const zlib = require('zlib');
const crypto = require('crypto');
const { URL } = require('url');

const ROOT = path.resolve(__dirname, '..');           // site root (index.html lives here)
const PORT = parseInt(process.env.PORT || '3000', 10);
const PHP_BACKEND_URL = (process.env.PHP_BACKEND_URL || '').replace(/\/+$/, '');

// Never serve these as static files (secrets, source code, dumps, dotfiles)
const BLOCKED_EXT = new Set(['.php', '.sql', '.env', '.log', '.md', '.zip', '.lock', '.map']);
const BLOCKED_TOP = new Set(['api', 'node-server', 'uploads', '.git', '.ssh', 'node_modules']);

const MIME = {
  '.html': 'text/html; charset=utf-8',
  '.htm': 'text/html; charset=utf-8',
  '.js': 'application/javascript; charset=utf-8',
  '.mjs': 'application/javascript; charset=utf-8',
  '.css': 'text/css; charset=utf-8',
  '.json': 'application/json; charset=utf-8',
  '.webmanifest': 'application/manifest+json',
  '.svg': 'image/svg+xml',
  '.png': 'image/png',
  '.jpg': 'image/jpeg',
  '.jpeg': 'image/jpeg',
  '.webp': 'image/webp',
  '.gif': 'image/gif',
  '.ico': 'image/x-icon',
  '.woff2': 'font/woff2',
  '.woff': 'font/woff',
  '.txt': 'text/plain; charset=utf-8',
};

const COMPRESSIBLE = /^(text\/|application\/(javascript|json|manifest\+json|xml)|image\/svg\+xml)/;

// Same CORS headers as the original .htaccess
const CORS = {
  'Access-Control-Allow-Origin': '*',
  'Access-Control-Allow-Methods': 'GET, POST, PUT, DELETE, OPTIONS',
  'Access-Control-Allow-Headers': 'Content-Type, Authorization, X-Requested-With',
};

const NO_CACHE = {
  'Cache-Control': 'max-age=0, no-cache, no-store, must-revalidate',
  'Pragma': 'no-cache',
  'Expires': 'Wed, 11 Jan 1984 05:00:00 GMT',
};

// ---- in-memory cache of (file bytes + compressed variants) keyed by path+mtime
const cache = new Map();

function cacheKeyFor(file, st) { return file + '|' + st.mtimeMs + '|' + st.size; }

function getEntry(file, st) {
  const key = cacheKeyFor(file, st);
  let e = cache.get(key);
  if (!e) {
    e = { raw: fs.readFileSync(file), gzip: null, br: null, etag: null };
    e.etag = '"' + crypto.createHash('sha1').update(e.raw).digest('base64').slice(0, 27) + '"';
    cache.set(key, e);
  }
  return e;
}

function pickEncoding(req) {
  const ae = String(req.headers['accept-encoding'] || '');
  if (/\bbr\b/.test(ae)) return 'br';
  if (/\bgzip\b/.test(ae)) return 'gzip';
  return null;
}

function cacheControlFor(relPath, ext) {
  // HTML, JSON, service worker, PHP responses: never cache (live data / live updates)
  if (ext === '.html' || ext === '.htm' || ext === '.json' || ext === '.webmanifest' || relPath === 'sw.js') {
    return NO_CACHE;
  }
  // Static assets & icons: cache for 1 day (file names are not content-hashed for icons)
  return { 'Cache-Control': 'public, max-age=86400' };
}

function send(req, res, status, headers, body) {
  res.writeHead(status, Object.assign({}, CORS, headers));
  if (req.method === 'HEAD' || body == null) return res.end();
  res.end(body);
}

function serveFile(req, res, file, st) {
  const ext = path.extname(file).toLowerCase();
  const type = MIME[ext] || 'application/octet-stream';
  const rel = path.relative(ROOT, file).split(path.sep).join('/');
  const entry = getEntry(file, st);

  const headers = Object.assign({
    'Content-Type': type,
    'ETag': entry.etag,
    'Last-Modified': st.mtime.toUTCString(),
    'Vary': 'Accept-Encoding',
  }, cacheControlFor(rel, ext));

  if (req.headers['if-none-match'] === entry.etag) {
    return send(req, res, 304, headers, null);
  }

  let body = entry.raw;
  if (COMPRESSIBLE.test(type) && body.length > 860) {
    const enc = pickEncoding(req);
    if (enc === 'br') {
      if (!entry.br) entry.br = zlib.brotliCompressSync(entry.raw, {
        params: { [zlib.constants.BROTLI_PARAM_QUALITY]: 6 } });
      body = entry.br; headers['Content-Encoding'] = 'br';
    } else if (enc === 'gzip') {
      if (!entry.gzip) entry.gzip = zlib.gzipSync(entry.raw, { level: 6 });
      body = entry.gzip; headers['Content-Encoding'] = 'gzip';
    }
  }
  headers['Content-Length'] = body.length;
  send(req, res, 200, headers, body);
}

// Resolve a URL path to a real file inside ROOT, or null. Blocks traversal and secrets.
function resolveSafe(urlPath) {
  let p;
  try { p = decodeURIComponent(urlPath); } catch { return null; }
  if (p.includes('\0')) return null;
  const parts = p.split('/').filter(Boolean);
  for (const seg of parts) {
    if (seg === '..' || seg.startsWith('.')) return null;   // dotfiles / traversal
  }
  if (parts.length && BLOCKED_TOP.has(parts[0])) return null;
  const ext = path.extname(p).toLowerCase();
  if (BLOCKED_EXT.has(ext)) return null;
  const full = path.resolve(ROOT, '.' + path.sep + parts.join(path.sep));
  if (full !== ROOT && !full.startsWith(ROOT + path.sep)) return null;
  return full;
}

function statFile(file) {
  try {
    const st = fs.statSync(file);
    return st.isFile() ? st : null;
  } catch { return null; }
}

// Forward /api/* to the PHP backend (where api/*.php is hosted)
function proxyApi(req, res, urlObj) {
  if (!PHP_BACKEND_URL) {
    return send(req, res, 503, { 'Content-Type': 'application/json; charset=utf-8', ...NO_CACHE },
      JSON.stringify({ ok: false, error: 'PHP_BACKEND_URL is not configured on the Node server' }));
  }
  const target = new URL(PHP_BACKEND_URL + urlObj.pathname + urlObj.search);
  const lib = target.protocol === 'https:' ? require('https') : http;
  const chunks = [];
  req.on('data', (c) => chunks.push(c));
  req.on('end', () => {
    const body = Buffer.concat(chunks);
    const headers = { ...req.headers, host: target.host };
    delete headers['accept-encoding']; // let the backend answer plain; we keep it simple & correct
    if (body.length) headers['content-length'] = body.length;
    const pr = lib.request(target, { method: req.method, headers }, (pres) => {
      const outHeaders = Object.assign({}, CORS, NO_CACHE);
      for (const [k, v] of Object.entries(pres.headers)) {
        if (['transfer-encoding', 'connection', 'content-encoding'].includes(k)) continue;
        outHeaders[k] = v;
      }
      res.writeHead(pres.statusCode || 502, outHeaders);
      pres.pipe(res);
    });
    pr.on('error', () => {
      if (!res.headersSent) {
        send(req, res, 502, { 'Content-Type': 'application/json; charset=utf-8' },
          JSON.stringify({ ok: false, error: 'PHP backend unreachable' }));
      }
    });
    pr.end(body);
  });
}

const server = http.createServer((req, res) => {
  if (req.method === 'OPTIONS') return send(req, res, 204, {}, null);
  if (!['GET', 'HEAD', 'POST', 'PUT', 'DELETE'].includes(req.method)) {
    return send(req, res, 405, { 'Content-Type': 'text/plain' }, 'Method Not Allowed');
  }

  const urlObj = new URL(req.url, 'http://localhost');
  const pathname = urlObj.pathname;

  // 1) API -> PHP backend (never served as raw source)
  if (pathname === '/api' || pathname.startsWith('/api/')) {
    return proxyApi(req, res, urlObj);
  }

  // 2) Real static file / directory index
  const direct = resolveSafe(pathname);
  if (direct === null) {
    return send(req, res, 403, { 'Content-Type': 'text/plain' }, 'Forbidden');
  }
  const st = statFile(direct);
  if (st) return serveFile(req, res, direct, st);

  if (!path.extname(pathname)) {
    const dirIndex = statFile(path.join(direct, 'index.html'));
    if (dirIndex) {
      // Folder URLs need a trailing slash so relative paths (./manifest.json) resolve correctly
      if (!pathname.endsWith('/')) {
        const loc = pathname + '/' + (urlObj.search || '');
        return send(req, res, 301, { 'Location': loc, 'Content-Type': 'text/plain' }, 'Moved');
      }
      return serveFile(req, res, path.join(direct, 'index.html'), dirIndex);
    }
  }

  // 3) SPA fallbacks, same as the .htaccess rules
  if (pathname === '/64444' || pathname.startsWith('/64444/')) {
    const adm = statFile(path.join(ROOT, '64444', 'index.html'));
    if (adm) return serveFile(req, res, path.join(ROOT, '64444', 'index.html'), adm);
  }
  const rootIdx = statFile(path.join(ROOT, 'index.html'));
  if (rootIdx) return serveFile(req, res, path.join(ROOT, 'index.html'), rootIdx);

  return send(req, res, 404, { 'Content-Type': 'text/plain' }, 'Not Found');
});

server.keepAliveTimeout = 65000;
server.listen(PORT, '0.0.0.0', () => {
  console.log(`Apna Karobar Node server on http://0.0.0.0:${PORT}`);
  console.log(`Site root: ${ROOT}`);
  console.log(`PHP backend: ${PHP_BACKEND_URL || '(NOT SET - /api will return 503)'}`);
});
