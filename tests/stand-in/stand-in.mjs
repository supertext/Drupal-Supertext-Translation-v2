#!/usr/bin/env node
/**
 * Stand-in for the parts of the Supertext API v2 (api-platform.supertext.com/v1) this module uses,
 * for local runs, the demo without a key, CI and screenshots. Node 22+, no dependencies.
 *
 * - GET account (the key check), GET/POST/DELETE webhooks.
 * - AI files: POST translate/ai/file → status → translation → DELETE.
 * - Verification/Optimisation: POST translate/fused/file/quote and translate/fused/file → status →
 *   translation. A briefing makes it Optimisation (higher price).
 * - "Translations": each `<div data-st-id>` comes back with `[<target_lang>] ` in front of its text
 *   (`[<target_lang> ✓]` for Verification/Optimisation).
 * - When a job is finished (AI after AI_DELAY ms, default 1500; fused after FUSED_DELAY ms, default
 *   4000, or POST /__stand-in/complete/<id>), every webhook subscribed to the event is called, signed
 *   the Standard Webhooks way, like Supertext does.
 * - Authorization must be `Bearer <key>`; the key `invalid` gets 401.
 * - POST /report accepts Supertext Plugin Health's version reports (they never go to the live one).
 *
 * CLI: `node tests/stand-in/stand-in.mjs` listens on PORT (default 8766): base URL http://127.0.0.1:8766/v1/
 */
import http from 'node:http';
import { createHmac, randomBytes, randomUUID } from 'node:crypto';

const AI_DELAY = Number(process.env.AI_DELAY ?? 1500);
const FUSED_DELAY = Number(process.env.FUSED_DELAY ?? 4000);

export function createStandIn({ log = () => {} } = {}) {
  const files = new Map();
  const fused = new Map();
  const webhooks = new Map();
  const deliveries = [];

  const translate = (html, target, mark) =>
    html.replace(/(<div data-st-id="\d+">)((?:\s*<[^/>][^>]*>)*)/g, `$1$2[${target}${mark}] `);

  function problem(res, status, code, detail) {
    const body = JSON.stringify({ type: 'about:blank', title: code, status, code, detail, error_id: randomUUID() });
    res.writeHead(status, { 'content-type': 'application/problem+json' }).end(body);
  }

  function json(res, status, value) {
    res.writeHead(status, { 'content-type': 'application/json' }).end(JSON.stringify(value));
  }

  async function deliver(type, data) {
    for (const hook of webhooks.values()) {
      if (!hook.event_types.includes(type) || hook.status !== 'enabled') continue;
      const id = 'msg_' + randomBytes(8).toString('hex');
      const ts = Math.floor(Date.now() / 1000);
      const body = JSON.stringify({ type, timestamp: new Date().toISOString(), data });
      const key = Buffer.from(hook.secret.slice('whsec_'.length), 'base64');
      const sig = createHmac('sha256', key).update(`${id}.${ts}.${body}`).digest('base64');
      try {
        const r = await fetch(hook.url, {
          method: 'POST',
          headers: { 'content-type': 'application/json', 'webhook-id': id, 'webhook-timestamp': String(ts), 'webhook-signature': `v1,${sig}` },
          body,
        });
        deliveries.push({ url: hook.url, type, status: r.status });
        log(`webhook ${type} → ${hook.url}: ${r.status}`);
      } catch (e) {
        deliveries.push({ url: hook.url, type, error: String(e) });
        log(`webhook ${type} → ${hook.url}: ${e}`);
      }
    }
  }

  function complete(id) {
    const job = fused.get(id);
    if (job && job.status === 'in_progress') {
      job.status = 'completed';
      deliver('translation.fused_file.completed', { translation_id: id });
      return true;
    }
    return false;
  }

  function multipart(req, body) {
    const m = /boundary=(?:"([^"]+)"|([^;]+))/.exec(req.headers['content-type'] ?? '');
    const out = {};
    if (!m) return out;
    const boundary = '--' + (m[1] ?? m[2]);
    for (const part of body.toString('utf8').split(boundary)) {
      const idx = part.indexOf('\r\n\r\n');
      if (idx < 0) continue;
      const head = part.slice(0, idx);
      const name = /name="([^"]+)"/.exec(head)?.[1];
      if (!name) continue;
      out[name] = part.slice(idx + 4).replace(/\r\n$/, '');
    }
    return out;
  }

  function quote(form, briefing) {
    const words = (form.file ?? '').replace(/<head>[\s\S]*<\/head>/, '').replace(/<[^>]+>/g, ' ').split(/\s+/).filter(Boolean).length;
    const price = Math.max(briefing ? 60 : 40, Math.round(words * (briefing ? 0.35 : 0.2) * 100) / 100);
    return { prices: { CHF: price }, estimated_duration_in_seconds: briefing ? 2 * 86400 : 86400, word_count: words, character_count: (form.file ?? '').length, briefing_applied: Boolean(briefing), service_label: briefing ? 'Optimisation' : 'Verification' };
  }

  const server = http.createServer(async (req, res) => {
    const chunks = [];
    for await (const c of req) chunks.push(c);
    const body = Buffer.concat(chunks);
    const url = new URL(req.url, 'http://x');
    const path = url.pathname.replace(/^\/v1/, '');
    log(`${req.method} ${url.pathname}`);

    // Supertext Plugin Health's report endpoint (SUPERTEXT_REPORT_URL=http://127.0.0.1:8766/report).
    if (req.method === 'POST' && url.pathname === '/report') return json(res, 202, { ok: true });
    if (path === '/__stand-in/stats') return json(res, 200, { files: files.size, fused: fused.size, webhooks: [...webhooks.values()].map(({ secret, ...w }) => w), deliveries });
    let m = /^\/__stand-in\/complete\/(.+)$/.exec(path);
    if (req.method === 'POST' && m) return json(res, complete(m[1]) ? 200 : 404, {});

    const auth = req.headers.authorization ?? '';
    if (!/^Bearer \S+$/.test(auth) || auth === 'Bearer invalid') return problem(res, 401, 'unauthorized', 'Invalid API key');

    if (req.method === 'GET' && path === '/account') {
      return json(res, 200, { workspace_id: 'ws_standin', workspace_name: 'Stand-in workspace', api_key_name: 'Stand-in', api_key_prefix: auth.slice(7, 15), api_key_expires_at: '2099-01-01T00:00:00Z' });
    }

    if (path === '/webhooks' && req.method === 'GET') return json(res, 200, { items: [...webhooks.values()].map(({ secret, ...w }) => w) });
    if (path === '/webhooks' && req.method === 'POST') {
      const input = JSON.parse(body.toString() || '{}');
      const hook = { id: 'wh_' + randomBytes(6).toString('hex'), url: input.url, event_types: input.event_types ?? [], description: input.description ?? null, status: 'enabled', disabled_reason: null, created_at: new Date().toISOString(), last_delivery_at: null, last_failure_at: null, last_failure_reason: null, consecutive_failures: 0, secret: 'whsec_' + randomBytes(24).toString('base64') };
      webhooks.set(hook.id, hook);
      return json(res, 201, hook);
    }
    m = /^\/webhooks\/([^/]+)$/.exec(path);
    if (m && req.method === 'DELETE') {
      webhooks.delete(m[1]);
      res.writeHead(204).end();
      return;
    }

    if (req.method === 'POST' && path === '/translate/ai/file') {
      const form = multipart(req, body);
      if (!form.file || !form.target_lang) return problem(res, 422, 'validation_error', 'file and target_lang are required');
      const id = 'file_' + randomBytes(8).toString('hex');
      const job = { status: 'translating', content: translate(form.file, form.target_lang, '') };
      files.set(id, job);
      setTimeout(() => {
        job.status = form.file.includes('STAND-IN:error') ? 'error' : 'done';
        deliver(job.status === 'done' ? 'translation.ai_file.completed' : 'translation.ai_file.failed', job.status === 'done' ? { file_id: id } : { file_id: id, error: 'Stand-in error' });
      }, AI_DELAY);
      return json(res, 202, { file_id: id });
    }
    m = /^\/translate\/ai\/file\/([^/]+)(\/status|\/translation)?$/.exec(path);
    if (m) {
      const job = files.get(m[1]);
      if (!job) return problem(res, 404, 'not_found', 'No such file');
      if (req.method === 'DELETE' && !m[2]) {
        files.delete(m[1]);
        res.writeHead(204).end();
        return;
      }
      if (m[2] === '/status') return json(res, 200, { status: job.status, error: job.status === 'error' ? 'Stand-in error' : null, estimated_duration_left_in_seconds: job.status === 'translating' ? 2 : 0, detected_source_lang: null });
      if (job.status !== 'done') {
        res.writeHead(202).end();
        return;
      }
      res.writeHead(200, { 'content-type': 'text/html; charset=utf-8', 'content-disposition': 'attachment; filename="translation.html"' }).end(job.content);
      return;
    }

    if (req.method === 'POST' && (path === '/translate/fused/file/quote' || path === '/translate/fused/file')) {
      const form = multipart(req, body);
      if (!form.file || !form.target_lang || !form.source_lang) return problem(res, 422, 'validation_error', 'file, source_lang and target_lang are required');
      const briefing = (form.briefing ?? '').trim();
      if (path.endsWith('/quote')) return json(res, 200, quote(form, briefing));
      const id = randomUUID();
      fused.set(id, { status: 'in_progress', content: translate(form.file, form.target_lang, ' ✓') });
      setTimeout(() => complete(id), FUSED_DELAY);
      return json(res, 202, { translation_id: id, briefing_applied: Boolean(briefing), service_label: briefing ? 'Optimisation' : 'Verification', request_id: randomUUID() });
    }
    m = /^\/translate\/fused\/file\/([^/]+)\/(status|translation)$/.exec(path);
    if (m && req.method === 'GET') {
      const job = fused.get(m[1]);
      if (!job) return problem(res, 404, 'not_found', 'No such translation');
      if (m[2] === 'status') return json(res, 200, { status: job.status, detected_source_lang: null, estimated_duration_left_in_seconds: job.status === 'in_progress' ? 3600 : 0, error: null });
      if (job.status !== 'completed') {
        res.writeHead(202).end();
        return;
      }
      res.writeHead(200, { 'content-type': 'text/html; charset=utf-8', 'content-disposition': 'attachment; filename="translation.html"' }).end(job.content);
      return;
    }
    problem(res, 404, 'not_found', `Not simulated: ${req.method} ${path}`);
  });
  return server;
}

if (import.meta.url === `file://${process.argv[1]}`) {
  const port = Number(process.env.PORT ?? 8766);
  createStandIn({ log: (l) => console.log(l) }).listen(port, '127.0.0.1', () => console.log(`Supertext API v2 stand-in: http://127.0.0.1:${port}/v1/`));
}
