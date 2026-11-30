// Tiny BigBlueButton API helper for the load test. Node 20+, no dependencies.
// Never prints join URLs, checksums, passwords or the secret (public repo, public logs).
import { createHash } from 'node:crypto';
import { pathToFileURL } from 'node:url';

const sha256 = (s) => createHash('sha256').update(s).digest('hex');

function base() {
  let u = (process.env.BBB_URL || '').trim();
  if (!u) throw new Error('BBB_URL is not set');
  u = u.replace(/\/+$/, '').replace(/\/api$/, '');
  return u + '/api/';
}
const secret = () => {
  if (!process.env.BBB_SECRET) throw new Error('BBB_SECRET is not set');
  return process.env.BBB_SECRET;
};

export function apiUrl(call, params = {}) {
  const qs = Object.entries(params)
    .map(([k, v]) => `${encodeURIComponent(k)}=${encodeURIComponent(v)}`)
    .join('&');
  const checksum = sha256(call + qs + secret());
  return `${base()}${call}?${qs}${qs ? '&' : ''}checksum=${checksum}`;
}

// Passwords are derived from secret + meetingID, so every job can recompute them.
export function passwords(meetingID) {
  const h = sha256(secret() + meetingID);
  return { attendeePW: h.slice(0, 16), moderatorPW: h.slice(16, 32) };
}

const tag = (xml, name) => (xml.match(new RegExp(`<${name}>([^<]*)</${name}>`)) || [])[1];

async function call(name, params, okFailKeys = []) {
  const res = await fetch(apiUrl(name, params));
  const xml = await res.text();
  const returncode = tag(xml, 'returncode');
  const messageKey = tag(xml, 'messageKey');
  if (returncode !== 'SUCCESS' && !okFailKeys.includes(messageKey)) {
    throw new Error(`BBB ${name} failed: HTTP ${res.status} ${returncode} ${messageKey || ''}`);
  }
  const out = { returncode, messageKey };
  for (const k of ['participantCount', 'listenerCount', 'voiceParticipantCount', 'videoCount']) {
    out[k] = Number(tag(xml, k) ?? 0);
  }
  out.running = tag(xml, 'running') === 'true';
  return out;
}

export function create(meetingID) {
  const { attendeePW, moderatorPW } = passwords(meetingID);
  return call('create', {
    name: 'Hikmah load test', meetingID, attendeePW, moderatorPW,
    record: 'false', autoStartRecording: 'false', allowStartStopRecording: 'false',
    duration: '75', maxParticipants: '0',
  });
}

export function joinUrl(meetingID, fullName, role, extraParams = {}) {
  const { attendeePW, moderatorPW } = passwords(meetingID);
  const mod = role === 'MODERATOR';
  return apiUrl('join', {
    meetingID, fullName, password: mod ? moderatorPW : attendeePW,
    role: mod ? 'MODERATOR' : 'VIEWER', redirect: 'true', ...extraParams,
  });
}

export const getMeetingInfo = (meetingID) =>
  call('getMeetingInfo', { meetingID }, ['notFound', 'invalidMeetingIdentifier']);

export const end = (meetingID) =>
  call('end', { meetingID, password: passwords(meetingID).moderatorPW }, ['notFound', 'invalidMeetingIdentifier']);

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
  const [cmd, id] = process.argv.slice(2);
  const fns = { create, info: getMeetingInfo, end };
  if (!fns[cmd] || !id) { console.error('usage: node bbb-api.mjs create|info|end <meetingID>'); process.exit(2); }
  try {
    const r = await fns[cmd](id);
    console.log(JSON.stringify(cmd === 'info' ? r : { returncode: r.returncode, messageKey: r.messageKey }));
  } catch (e) { console.error(e.message); process.exit(1); }
}
