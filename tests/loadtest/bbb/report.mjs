// Reads results/**/shard-*.json and monitor.jsonl, prints a Markdown summary.
// Usage: node report.mjs [resultsDir]
import fs from 'node:fs';
import path from 'node:path';

const dir = process.argv[2] || 'results';
const walk = (d) => (fs.existsSync(d) ? fs.readdirSync(d, { withFileTypes: true }).flatMap((e) =>
  e.isDirectory() ? walk(path.join(d, e.name)) : [path.join(d, e.name)]) : []);
const files = walk(dir);
const shards = files.filter((f) => /shard-\d+\.json$/.test(f)).map((f) => JSON.parse(fs.readFileSync(f, 'utf8')));
const mon = files.filter((f) => f.endsWith('monitor.jsonl')).flatMap((f) =>
  fs.readFileSync(f, 'utf8').split('\n').filter(Boolean).map((l) => { try { return JSON.parse(l); } catch { return null; } }))
  .filter(Boolean);
const bots = shards.flatMap((s) => s.bots);
const sys = shards.flatMap((s) => s.system);

const pct = (a, p) => { const s = [...a].sort((x, y) => x - y); return s.length ? s[Math.min(s.length - 1, Math.floor(p * s.length))] : null; };
const avg = (a) => (a.length ? a.reduce((x, y) => x + y, 0) / a.length : null);
const f = (v, d = 1) => (v === null || v === undefined ? '-' : Number(v).toFixed(d));
const max = (a) => (a.length ? Math.max(...a) : 0);

console.log('# BBB load test\n');
console.log('## Ramp steps (BBB server view, sampled every 20 s)\n');
console.log('| Expected bots | Samples | Max participants | Max voice | Max listen-only | Max video |');
console.log('|---|---|---|---|---|---|');
const steps = new Map();
for (const m of mon) { const k = m.expected ?? 0; if (!steps.has(k)) steps.set(k, []); steps.get(k).push(m); }
for (const [k, rows] of [...steps].sort((a, b) => a[0] - b[0])) {
  const g = (key) => max(rows.map((r) => r[key] || 0));
  console.log(`| ${k} | ${rows.length} | ${g('participantCount')} | ${g('voiceParticipantCount')} | ${g('listenerCount')} | ${g('videoCount')} |`);
}

const joined = bots.filter((b) => b.joined);
const joinT = joined.map((b) => b.joinS);
console.log('\n## Bots\n');
console.log('| Metric | Value |\n|---|---|');
const rows = [
  ['Bots started', bots.length],
  ['Joined the meeting', `${joined.length} (${f(bots.length ? (100 * joined.length) / bots.length : 0, 0)}%)`],
  ['Join time p50 / p95 / max (s)', `${f(pct(joinT, 0.5))} / ${f(pct(joinT, 0.95))} / ${f(max(joinT))}`],
  ['Audio connected', bots.filter((b) => b.audio).length],
  ['Page crashes', bots.filter((b) => b.crashed).length],
  ['Avg packet loss (%)', f(avg(bots.map((b) => b.lossPct).filter((v) => v != null)), 2)],
  ['Avg RTT (ms)', f(avg(bots.map((b) => b.avgRttMs).filter((v) => v != null)), 0)],
  ['Avg jitter (ms)', f(avg(bots.flatMap((b) => b.stats.map((s) => s.jitterMs)).filter((v) => v != null)), 1)],
  ['Console errors (total)', bots.reduce((a, b) => a + b.consoleErrors, 0)],
  ['Disconnect-like console errors', bots.reduce((a, b) => a + b.disconnects, 0)],
  ['Peak runner load (1-min avg)', f(max(sys.map((s) => s.load1)), 2)],
  ['Lowest runner free memory (MB)', sys.length ? Math.min(...sys.map((s) => s.freeMemMB)) : '-'],
];
for (const [k, v] of rows) console.log(`| ${k} | ${v} |`);

const failed = bots.filter((b) => !b.joined);
if (failed.length) {
  console.log('\n## Bots that did not join\n');
  for (const b of failed.slice(0, 15)) console.log(`- ${b.name}: ${b.error || 'unknown'}`);
}
