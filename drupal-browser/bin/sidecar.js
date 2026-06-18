'use strict';

const { chromium } = require('playwright');
const readline = require('readline');
const path = require('path');
const fs = require('fs');
const crypto = require('crypto');

const sessions = new Map();
let browser = null;
const artifactsDir = process.env.ARTIFACTS_DIR || path.resolve(__dirname, '..', 'artifacts');
fs.mkdirSync(artifactsDir, { recursive: true });

async function ensureBrowser() {
  if (!browser) browser = await chromium.launch({ headless: true });
  return browser;
}

function genId() { return crypto.randomUUID(); }
function imgPath(prefix) {
  return path.join(artifactsDir, `${prefix}_${Date.now()}_${genId().slice(0,8)}.png`);
}

async function handle(cmd) {
  const { id, action, params } = cmd;
  try {
    let result;
    switch (action) {
      case 'open_session': {
        const br = await ensureBrowser();
        const ctx = await br.newContext({
          viewport: { width: params.width || 1280, height: params.height || 720 },
          userAgent: 'Mozilla/5.0 (Forge MCP Server; Browser Observation)',
        });
        const page = await ctx.newPage();
        await page.goto(params.url, { waitUntil: params.wait_until || 'networkidle', timeout: 30000 });
        const sid = genId();
        sessions.set(sid, { id: sid, ctx, page, url: params.url });
        result = { session_id: sid, url: params.url, title: await page.title(), viewport: { width: params.width || 1280, height: params.height || 720 } };
        break;
      }
      case 'screenshot_full': {
        const s = sessions.get(params.session_id);
        if (!s) throw new Error('Session not found: ' + params.session_id);
        const p = imgPath('full');
        await s.page.screenshot({ path: p, fullPage: true });
        const sz = s.page.viewportSize();
        result = { image_path: p, width: sz?.width, height: sz?.height, full_page: true };
        break;
      }
      case 'screenshot_viewport': {
        const s = sessions.get(params.session_id);
        if (!s) throw new Error('Session not found: ' + params.session_id);
        const p = imgPath('viewport');
        await s.page.screenshot({ path: p });
        const sz = s.page.viewportSize();
        result = { image_path: p, width: sz?.width, height: sz?.height };
        break;
      }
      case 'screenshot_region': {
        const s = sessions.get(params.session_id);
        if (!s) throw new Error('Session not found: ' + params.session_id);
        let clip = undefined, source = 'coordinates';
        if (params.selector) {
          const el = await s.page.$(params.selector);
          if (el) { const box = await el.boundingBox(); if (box) { clip = box; source = 'selector:' + params.selector; } }
        } else if (params.x !== undefined && params.y !== undefined) {
          clip = { x: params.x, y: params.y, width: params.width || 100, height: params.height || 100 };
        }
        const p = imgPath('region');
        await s.page.screenshot({ path: p, clip });
        result = { image_path: p, bounds: clip || null, source };
        break;
      }
      case 'dom_excerpt': {
        const s = sessions.get(params.session_id);
        if (!s) throw new Error('Session not found: ' + params.session_id);
        const sel = params.selector || 'body';
        const lim = params.max_chars || 2000;
        const ex = await s.page.evaluate(({ sel, lim, outer }) => {
          const el = document.querySelector(sel);
          if (!el) return null;
          const html = outer ? el.outerHTML : el.innerHTML;
          return { text: html.length > lim ? html.slice(0, lim) : html, truncated: html.length > lim };
        }, { sel, lim, outer: !!params.include_outer_html });
        result = ex ? { source: sel, found: true, excerpt: ex.text, truncated: ex.truncated } : { source: sel, found: false };
        break;
      }
      case 'inspect_layout': {
        const s = sessions.get(params.session_id);
        if (!s) throw new Error('Session not found: ' + params.session_id);
        const items = await s.page.evaluate((sels) => sels.map(sel => {
          const el = document.querySelector(sel);
          if (!el) return { selector: sel, found: false };
          const r = el.getBoundingClientRect();
          const st = window.getComputedStyle(el);
          return { selector: sel, found: true, bounds: { x: r.x, y: r.y, width: r.width, height: r.height }, styles: { display: st.display, visibility: st.visibility, opacity: st.opacity, zIndex: st.zIndex, overflow: st.overflow } };
        }), params.selectors || []);
        result = { inspected_count: items.length, items };
        break;
      }
      case 'page_snapshot': {
        const s = sessions.get(params.session_id);
        if (!s) throw new Error('Session not found: ' + params.session_id);
        const max = params.max_nodes || 100;
        const snap = await s.page.evaluate((limit) => {
          return Array.from(document.querySelectorAll('*')).slice(0, limit).map(n => ({
            tag: n.tagName.toLowerCase(), id: n.id,
            classes: Array.from(n.classList),
            text_preview: (n.textContent || '').slice(0, 30).trim()
          }));
        }, max);
        result = { node_count: snap.length, summary: `Page snapshot with ${snap.length} nodes (capped at ${max})`, excerpt: snap };
        break;
      }
      case 'close_session': {
        const s = sessions.get(params.session_id);
        if (s) { await s.ctx.close(); sessions.delete(params.session_id); result = { session_id: params.session_id, closed: true }; }
        else { result = { session_id: params.session_id, closed: false }; }
        break;
      }
      default: throw new Error('Unknown action: ' + action);
    }
    process.stdout.write(JSON.stringify({ id, ok: true, data: result }) + '\n');
  } catch (e) {
    process.stdout.write(JSON.stringify({ id, ok: false, error: e.message }) + '\n');
  }
}

const rl = readline.createInterface({ input: process.stdin, terminal: false });
rl.on('line', line => {
  const t = line.trim();
  if (!t) return;
  try { handle(JSON.parse(t)); }
  catch (e) { process.stdout.write(JSON.stringify({ id: null, ok: false, error: 'Invalid JSON: ' + e.message }) + '\n'); }
});

process.on('SIGTERM', async () => {
  for (const [, s] of sessions) { try { await s.ctx.close(); } catch {} }
  if (browser) { try { await browser.close(); } catch {} }
  process.exit(0);
});
