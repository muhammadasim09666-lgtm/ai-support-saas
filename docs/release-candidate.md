# Day 51 — Release-candidate quality gate

Date: 2026-12-04. Baseline: 418 tests (2,770 assertions) at commit `b18c843`
(Day 50). Gate result: **GREEN — release candidate**.

## Gate checklist

| Check | Result |
|---|---|
| Backend tests (`php artisan test`) | 418 passed (2,770 assertions), 51s |
| Frontend type check (`npx tsc --noEmit`) | exit 0 |
| Lint/format (`npx eslint resources/js`) | exit 0 (after one auto-fix, see below) |
| Production build (`npm run build`) | built in 7.92s, no errors |
| Clean-database migrations (fresh SQLite, `migrate` + `migrate:status`) | all 16 migrations ran, batch 1, no errors |
| Manual end-to-end journey (headless Chrome, scratch copy, fresh DB) | register → org → upload → processing → ask → sources → history → usage — all passed |

## Manual journey evidence (2026-12-04, scratch copy, mock AI provider)

- Registered as a brand-new user; auto-created personal organization
  ("Release's Organization"); dashboard GettingStarted checklist shown.
- Uploaded `Refund Policy` (.txt); document reached **ready** with 1 chunk
  via the database queue worker.
- Asked "What is your refund policy?" — answer arrived in ~1.5s, grounded
  in the document with a `[1]` citation and a Sources section
  ("Refund Policy — chunk #0 (0.26)").
- Conversations list shows the thread ("What is your refund policy?",
  2 messages, "Updated Dec 4, 2026, 9:12 AM").
- Usage page records 2 AI requests; dashboard stat cards read
  Documents 1, Conversations 1, AI requests 2, Estimated cost $0.00.
- Zero page errors. The only failed requests were the Bunny Fonts CDN
  (`fonts.bunny.net`, `ERR_TUNNEL_CONNECTION_FAILED`) — the sandbox has
  no external egress; the app falls back to system fonts. Not a product
  defect.
- Screenshots + text dumps: `/tmp/day51-shots/` (ephemeral);
  walkthrough script: `~/workspace/.day29-chrome/day51-walkthrough.js`.

## Fix made during the gate

- **Dashboard "Recent conversations" timestamps (Day 50 nit):** the list
  rendered the raw server timestamp (`2026-12-03 10:30:00`). It now uses
  the shared `formatDateTime` helper like the conversation pages
  ("Dec 4, 2026, 9:12 AM"). Verified live in the walkthrough and in the
  dashboard screenshot. One follow-up: ESLint/prettier wanted the new
  import sorted before the Inertia import; fixed with `eslint --fix`.

## Environment notes

- PHP 8.3.6 / Composer 2.11.3 / Node 24.22.1 were all present — no VM
  wipe during this day.
- `/tmp` (512M tmpfs) was full of stale `doc-test-*` scratch dirs from
  earlier days; cleaned before the walkthrough. Future walkthroughs
  should keep screenshots in `/tmp` small or use the workspace.
- The walkthrough's document-poll loop exits on the first poll because
  its `/ready/i` break test also matches the word "Already" elsewhere on
  the page. Harmless here (the document was ready by ask time and the
  answer proved it), but the harness check should be tightened to the
  status cell before the next full walkthrough.

## Remaining issues (not blockers)

- Dashboard still greets a brand-new user with "Welcome back" (known
  Day 44 minor nit, untouched).
- Upload form still requires a typed title before choosing a file
  (known Day 44 minor nit, untouched).
- Usage by-day chart lists 30 rows, mostly zeros (known Day 44 minor
  nit, untouched).
- No real AI provider has ever been verified — every live-provider test
  is `Http::fake`; mock word-overlap only (standing Day 31 blocker #1).
- Demo assets in `docs/demo/` remain local-only; README links 404 on
  GitHub (standing Day 31 blocker #2, hosting decision pending).
- Days 31–51 commits are still not pushed to GitHub (Jackson's
  "push later" choice).

## Verdict

The app is a green release candidate for the Week 3 scope: all automated
gates pass, migrations apply cleanly from an empty database, and the full
user journey works end to end in a real browser against a fresh database.
