# BBB load test (free, on GitHub Actions)

Puts 30-40 headless Chromium bots (fake camera and microphone) into one BigBlueButton meeting and measures
whether the server copes. It runs on free GitHub runners, one shard of bots per runner, ramping up step by step.

It creates its **own meeting** (`hikmah-loadtest-<run id>`): no recording, no callbacks, no portal links, so
the attendance system never sees it. It still uses one meeting slot on the BiggerBlueButton plan, so run it
**only when no real class is on**.

## One-time setup

Repo Settings > Secrets and variables > Actions > New repository secret:

- `BBB_URL`: the BBB server URL from the live site's BigBlueButton settings.
- `BBB_SECRET`: the BBB shared secret from the same place (SHA256 must be the server's checksum algorithm).

## Run it

The workflow appears in the Actions tab only once this file is on `main`. Start with a smoke run
(runners 1, bots 3, step 2) and check the screenshot and monitor counts before the full 40.

Actions > "BBB load test" > Run workflow. Defaults: 4 runners x 10 bots, 5-minute steps.

Ramp (times from the start): 2 min warm-up, then 1 shard joins (10 bots), +1 shard every step, then one
final step of holding everything. With the defaults: 10, 20, 30, 40 bots, about 27 minutes in total.
Bot roles: one moderator teacher (mic + webcam), four viewers with mic, everyone else listen-only.
The meeting is ended automatically at the end (teardown job), even if bots fail.

## Watching it live

A human can join as an observer. Ask Claude: it builds a join link on the server from `.env.prod`.
The link is never printed in logs (the repo and its Actions logs are public).

## Reading the result

Open the finished run > the job summary (Markdown). Sections:

- **Ramp steps**: for each expected bot count, the highest participants / voice / listen-only / video the BBB
  server reported. If "Max participants" is below the expected count, bots were refused or dropped.
- **Bots**: how many joined, join time p50/p95/max, audio connected, packet loss, RTT, jitter, console errors,
  and peak load on the bot runners. If runner load is above about 4 (4 vCPUs), the bots, not BBB, are the limit.

Artifacts: `shard-<n>` (JSON + one screenshot of what the client showed), `monitor`, `loadtest-report`.
Sanity-check by also joining by hand and judging whether audio and video feel fine.
