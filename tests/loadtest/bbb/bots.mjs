// Playwright bots: one Chromium, one context per bot, all joining one BBB meeting.
// Never prints join URLs.
import { chromium } from 'playwright';
import os from 'node:os';
import fs from 'node:fs';
import { create, joinUrl } from './bbb-api.mjs';

const env = process.env;
const MEETING_ID = env.MEETING_ID;
const SHARD = Number(env.SHARD || 0);
const BOTS = Number(env.BOTS || 10);
const START_DELAY_S = Number(env.START_DELAY_S || 0);
const END_AT = Number(env.END_AT || Date.now() / 1000 + 300);
const JOIN_GAP_MS = Number(env.JOIN_GAP_MS || 3000);
const TEST_URL = env.BOT_TEST_URL; // test-only: join a local page instead of BBB
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const now = () => Date.now() / 1000;

const IN_MEETING = ['[data-test="leaveAudio"]', '[data-test="muteMicButton"]', '[data-test="unmuteMicButton"]',
  '[data-test="joinAudio"]', '[data-test="userListContent"]', '#layout'];
const AUDIO = ['[data-test="leaveAudio"]', '[data-test="muteMicButton"]', '[data-test="unmuteMicButton"]'];

function plan(n) {
  const base = { 'userdata-bbb_auto_join_audio': 'true', 'userdata-bbb_skip_check_audio': 'true',
    'userdata-bbb_skip_check_audio_on_first_join': 'true' };
  if (SHARD === 0 && n === 0) {
    return { role: 'MODERATOR', kind: 'mod+mic+cam', params: { ...base,
      'userdata-bbb_auto_share_webcam': 'true', 'userdata-bbb_skip_video_preview': 'true' } };
  }
  if ((SHARD === 0 && n <= 2) || (SHARD === 1 && n <= 1)) return { role: 'VIEWER', kind: 'viewer+mic', params: base };
  return { role: 'VIEWER', kind: 'listen-only', params: { ...base,
    'userdata-bbb_listen_only_mode': 'true', 'userdata-bbb_force_listen_only': 'true' } };
}

const INIT = () => {
  window.__pcs = [];
  const Orig = window.RTCPeerConnection;
  if (!Orig) return;
  window.RTCPeerConnection = function (...a) {
    const pc = new Orig(...a);
    window.__pcs.push(pc);
    return pc;
  };
  window.RTCPeerConnection.prototype = Orig.prototype;
};

async function collectStats(page) {
  return page.evaluate(async () => {
    let rx = 0, lost = 0, jit = [], rtt = null;
    for (const pc of window.__pcs || []) {
      try {
        const rep = await pc.getStats();
        rep.forEach((s) => {
          if (s.type === 'inbound-rtp') {
            rx += s.packetsReceived || 0; lost += s.packetsLost || 0;
            if (typeof s.jitter === 'number') jit.push(s.jitter);
          }
          if (s.type === 'candidate-pair' && s.state === 'succeeded' && s.nominated &&
              typeof s.currentRoundTripTime === 'number') rtt = s.currentRoundTripTime;
        });
      } catch {}
    }
    return { pcs: (window.__pcs || []).length, packetsReceived: rx, packetsLost: lost,
      jitterMs: jit.length ? (jit.reduce((a, b) => a + b, 0) / jit.length) * 1000 : null,
      rttMs: rtt === null ? null : rtt * 1000 };
  });
}

async function anyVisible(page, sels) {
  for (const s of sels) if (await page.locator(s).first().isVisible().catch(() => false)) return true;
  return false;
}

async function runBot(browser, n, bots) {
  const p = plan(n);
  const bot = { name: `Bot s${SHARD}-${n}`, role: p.role, kind: p.kind, joined: false, audio: false,
    loadS: null, joinS: null, consoleErrors: 0, disconnects: 0, crashed: false, error: null, stats: [] };
  bots.push(bot);
  try {
    const url = TEST_URL || joinUrl(MEETING_ID, bot.name, p.role, p.params);
    const origin = new URL(url).origin;
    const ctx = await browser.newContext();
    await ctx.grantPermissions(['camera', 'microphone'], { origin });
    await ctx.addInitScript(INIT);
    const page = await ctx.newPage();
    bot.page = page;
    page.on('crash', () => { bot.crashed = true; });
    page.on('console', (m) => {
      if (m.type() !== 'error') return;
      bot.consoleErrors++;
      if (/websocket|disconnect|reconnect/i.test(m.text())) bot.disconnects++;
    });
    const t0 = Date.now();
    await page.goto(url, { waitUntil: 'load', timeout: 90000 });
    bot.loadS = (Date.now() - t0) / 1000;
    await page.waitForSelector(IN_MEETING.join(','), { state: 'visible', timeout: 90000 });
    bot.joinS = (Date.now() - t0) / 1000;
    bot.joined = true;
    await sleep(5000);
    bot.audio = await anyVisible(page, AUDIO);
    // BBB joins muted; unmute the teacher so the fake tone is mixed and sent to everyone, like a real lesson.
    if (p.role === 'MODERATOR') await page.locator('[data-test="unmuteMicButton"]').first().click({ timeout: 10000 }).catch(() => {});
    if (n === 0) {
      await sleep(55000);
      await page.screenshot({ path: `results/shard-${SHARD}-bot0.png` }).catch(() => {});
    }
  } catch (e) {
    // Playwright errors can quote the join URL; strip URLs (public logs).
    bot.error = String(e.message || e).split('\n')[0].replace(/https?:\/\/\S+/g, '<url>').slice(0, 200);
  }
}

fs.mkdirSync('results', { recursive: true });
const sys = [];
const bots = [];
console.log(`shard ${SHARD}: waiting ${START_DELAY_S}s, then ${BOTS} bots`);
await sleep(START_DELAY_S * 1000);
// BBB drops a meeting nobody joined within a few minutes; create is idempotent, so re-create before joining.
if (!TEST_URL) await create(MEETING_ID).catch((e) => console.log(`shard ${SHARD}: re-create failed: ${e.message}`));

const browser = await chromium.launch({ args: ['--use-fake-ui-for-media-stream', '--use-fake-device-for-media-stream',
  '--disable-gpu', '--no-sandbox', '--autoplay-policy=no-user-gesture-required'] });

const sampler = setInterval(async () => {
  const t = Math.round(now());
  const load1 = os.loadavg()[0];
  const freeMemMB = Math.round(os.freemem() / 1048576);
  sys.push({ t, load1, freeMemMB });
  console.log(`shard ${SHARD} load=${load1.toFixed(2)} freeMemMB=${freeMemMB} joined=${bots.filter((b) => b.joined).length}/${BOTS}`);
  await Promise.all(bots.filter((b) => b.joined && b.page && !b.page.isClosed()).map(async (b) => {
    try { b.stats.push({ t, ...(await collectStats(b.page)) }); } catch {}
  }));
}, 30000);

const runs = [];
for (let n = 0; n < BOTS; n++) {
  runs.push(runBot(browser, n, bots));
  await sleep(JOIN_GAP_MS);
}
await Promise.all(runs);
const left = END_AT - now();
if (left > 0) await sleep(left * 1000);

clearInterval(sampler);
const avg = (a) => (a.length ? a.reduce((x, y) => x + y, 0) / a.length : null);
const out = bots.map((b) => {
  const last = b.stats[b.stats.length - 1];
  const lossPct = last && last.packetsReceived + last.packetsLost > 0
    ? (100 * last.packetsLost) / (last.packetsReceived + last.packetsLost) : null;
  const { page, ...rest } = b;
  return { ...rest, lossPct, avgRttMs: avg(b.stats.map((s) => s.rttMs).filter((v) => v !== null)) };
});
fs.writeFileSync(`results/shard-${SHARD}.json`, JSON.stringify({ shard: SHARD, bots: out, system: sys }, null, 1));
for (const b of out) {
  console.log(`${b.name} ${b.role} joined=${b.joined ? 'yes' : 'no'} joinS=${b.joinS?.toFixed(1) ?? '-'} audio=${b.audio ? 'yes' : 'no'} loss=${b.lossPct?.toFixed(2) ?? '-'}% rtt=${b.avgRttMs?.toFixed(0) ?? '-'}ms${b.error ? ' err=' + b.error : ''}`);
}
await browser.close().catch(() => {});
process.exit(0);
