# Deployment — production readiness (Day 27)

> **Status: preparation only.** Nothing here deploys itself. There is
> no live deploy, no hosting account, no repo, no card on file.
> Jackson decides whether/when to deploy and owns the hosting
> account. This document is the checklist + the files a deploy
> needs. The target host is **Render** (Docker web service, free
> tier) because the sibling project already uses it — but the
> decisions below are written so they transfer to any Docker host.

## The checklist

| # | Item | Status | What Jackson must do |
|---|------|--------|----------------------|
| 1 | Environment variables | Done — table below + commented production block in `.env.example` | Set secrets in the Render dashboard (never in the repo) |
| 2 | Production config | Done — `config:cache` / `route:cache` / `view:cache` all succeed and the app serves with them on | Nothing (entrypoint runs them on every deploy) |
| 3 | Trusted proxies / HTTPS | Done — `trustProxies(at: '*')` in `bootstrap/app.php` | Nothing; proxy behavior itself is unverified (no proxy here) |
| 4 | Migrations | Done — 15 migrations, all later columns nullable, `migrate --force` in the entrypoint | Nothing |
| 5 | Queues | Done — entrypoint starts `queue:work` in the container | Watch `queue:failed` after deploy; no supervisor on free tier |
| 6 | Scheduler | Done — no scheduled jobs exist; nothing to run | Nothing until a job is added |
| 7 | Storage / database | **Honest problem — see below** | Choose one of the three options before trusting the deploy with real data |
| 8 | Logging | Done — `LOG_CHANNEL=stderr`, `LOG_LEVEL=warning` in production; no secrets logged (re-grepped Day 27) | Nothing |
| 9 | Cache | Done — config/route/view caching verified; `CACHE_STORE=database` | Nothing |
| 10 | Asset build | Done — Dockerfile builds assets (`npm ci` + `npm run build`); `public/build` is git-ignored | Nothing |
| 11 | Backups | Documented below | Copy the SQLite file + `storage/app/private` on a schedule (manual on free tier) |
| 12 | Health checks | Done — `GET /up` returns 200, no debug info; `HealthCheckTest` covers it; `healthCheckPath: /up` in `render.yaml` | Nothing |
| 13 | Deploy files | Done — `Dockerfile`, `docker-entrypoint.sh`, `render.yaml`, `.dockerignore`, `docker/php.ini` | Create the GitHub repo + Render service (steps below) |

## Environment variables

Required in production (the app fails to boot or misbehaves
without them):

| Variable | Production value | If missing |
|---|---|---|
| `APP_ENV` | `production` | Dev behavior (verbose errors, dev defaults) |
| `APP_DEBUG` | `false` | Stack traces can render to users |
| `APP_KEY` | Generate: `php artisan key:generate --show` | Sessions/encryption fail; app throws on boot |
| `APP_URL` | `https://<service>.onrender.com` | Wrong URLs in emails/redirects; leave unset and the entrypoint uses `RENDER_EXTERNAL_URL` |
| `LOG_CHANNEL` | `stderr` | Logs go to a file nobody reads on the host |
| `LOG_LEVEL` | `warning` | `debug` floods the host log with per-request noise |
| `SESSION_SECURE_COOKIE` | `true` | Session cookie sent over plain HTTP |
| `SESSION_ENCRYPT` | `true` | Session contents readable at rest |
| `DB_CONNECTION` | `sqlite` | Defaults to sqlite anyway; set explicitly so it is visible |
| `QUEUE_CONNECTION` | `database` | Defaults to database anyway; set explicitly |
| `CACHE_STORE` | `database` | Defaults to database anyway; set explicitly |

Optional / conditional:

| Variable | Notes |
|---|---|
| `AI_PROVIDER` | `mock` (default). Keep it until a real provider is deliberately configured. |
| `OPENAI_API_KEY` | Only if `AI_PROVIDER=openai`. Dashboard secret, never in the repo. |
| `OLLAMA_HOST` etc. | Only if `AI_PROVIDER=ollama`. Ollama cannot run on Render Free — ignore unless self-hosting. |
| `MAIL_MAILER` + `MAIL_HOST/PORT/USERNAME/PASSWORD` | `log` discards mail. Without a real mailer, password-reset and verification emails never arrive. |
| `RATE_LIMIT_*_PER_MINUTE` | Defaults 30 ask / 10 upload / 10 conversations (Day 23). Override only to tune. |
| `DOCUMENT_CHUNK_SIZE` / `DOCUMENT_CHUNK_OVERLAP` | Defaults 1000 / 200 (Day 13). |
| `RETRIEVAL_TOP_K` / `RETRIEVAL_MIN_SCORE` / `RAG_MAX_CONTEXT_CHARS` | Defaults 5 / null / 8000 (Days 15–16). |
| `AI_PRICE_*` | Pricing snapshot 2026-12-03 (Day 21). Update when a provider changes prices. |

## Storage / database — read this before trusting the deploy

The $0 setup is **SQLite + local-disk uploads**. On Render Free
the filesystem is **ephemeral**: the SQLite file and every
uploaded document are **lost on redeploy, restart, or spin-down**.
That is fine for a demo. It is not production data storage, and
this document does not pretend otherwise.

Three options:

| Option | Cost | What survives | What it needs |
|---|---|---|---|
| **A. Accept demo-only data loss** (default in `render.yaml`) | $0 | Nothing across restarts | Nothing. Re-upload after each deploy. |
| **B. Paid persistent disk** | Paid instance type | The SQLite file **and** uploads — but only if BOTH `database/` and `storage/app/private/` are on disk (the commented block in `render.yaml` only shows the database side; a disk on `database/` alone does NOT save uploads) | Uncomment + complete the disk block; paid plan |
| **C. Postgres + object storage** | Paid (or free-tier Postgres elsewhere) | Everything, properly | `DB_CONNECTION=pgsql` + env vars, an S3-compatible bucket for documents, and a `filesystems.php` disk change — a real migration task, not a config flip |

Also on the free tier: the service **spins down after inactivity**
and the in-container `queue:work` stops with it, so document
processing only happens while the service is awake. An upload made
while the service is asleep sits at `pending` until the next
request wakes it. That is a free-tier limit, not a bug.

Day 24's file-serving decision stands in production: the local
disk has `serve: false`, no route serves a stored file, and the
entrypoint does **not** run `storage:link`.

## Queues

`php artisan queue:work --sleep=3 --tries=3 --timeout=120` runs
in the background of the same container (entrypoint). That is the
cheapest option and the one shipped. The alternative is a second
Render service (a Background Worker running only `queue:work`) —
cleaner (a dead worker is visible, the web process never shares
CPU with jobs) but a second service, and the free tier only
allows one of each type per account in practice. See failures
with `php artisan queue:failed`, retry with `php artisan
queue:retry <id>` (run via Render's shell).

## Scheduler

There are no scheduled jobs (`routes/console.php` has only the
stock `inspire` command). Nothing to run. When the first scheduled
job is added, run `schedule:work` (or a cron hitting
`php artisan schedule:run` every minute) — do not invent a job
for this document.

## Logging

Production logs go to **stderr** (`LOG_CHANNEL=stderr`), which is
what Render captures and shows. `LOG_LEVEL=warning` keeps the
noise down. Re-grepped Day 27: every `Log::` call passes ids,
counts, and flags only — no prompts, file contents, keys, or
tokens (Day 24 audit still holds; provider error messages carry
at most a 300-char truncated upstream body).

## Caches

Verified Day 27 (then cleared — the dev project is left clean):

- `php artisan config:cache` ✅ — no `env()` calls outside
  config files, so caching is safe.
- `php artisan route:cache` ✅ — **after** converting the three
  route closures to cacheable routes: `/` is now
  `WelcomeController` (invokable, same props) and
  `/knowledge-base` + `/settings` use `Route::inertia()`.
  Closures cannot be serialized, so route caching was impossible
  before this change.
- `php artisan view:cache` ✅.
- With all three caches in place the app served `/` 200,
  `/login` 200, `/up` 200, `/usage` 302 (guest) — then all caches
  were cleared and `git status` shows no leftover files.

The entrypoint runs all three on every deploy.

## Asset build

`public/build` is git-ignored, so the deploy **must** build it.
The Dockerfile's Node stage runs `npm ci` + `npm run build`
(`tsc` runs first — type errors fail the build). The entrypoint
never builds assets.

## Backups (free tier — manual)

What to copy: `database/database.sqlite` + `storage/app/private/`
(the uploaded documents). How: Render's shell, or `scp` from a
running container — there is no automated backup on the free
tier. How often: before every redeploy, and weekly while the
service holds real data. Where: anywhere off the host (local
machine, Drive). Limits: a backup only helps if it is taken
*before* the data is lost — on an ephemeral host, a missed
backup is gone data. Option B or C above is the real fix.

## Health checks

`GET /up` → 200, Laravel's default "Application up" page (HTML,
no JSON, no internals — just a green dot and the render time).
Render's `healthCheckPath: /up` uses it. Covered by
`tests/Feature/HealthCheckTest.php` (200, contains "Application
up", contains no "Exception" / "Stack trace" / "APP_KEY").

## Deploy files

| File | What it does |
|---|---|
| `Dockerfile` | Multi-stage: Node 22 builds assets; PHP 8.3 + Apache serves. Installs `poppler-utils` (`pdftotext` — PDF extraction fails without it), the PHP extensions (pdo_sqlite, mbstring, xml, zip, bcmath, intl, opcache), Composer 2. Sets `upload_max_filesize=10M` / `post_max_size=12M` via `docker/php.ini` (the app allows 10 MB PDFs; the dev server's 2M/8M would reject them). Enables `mod_rewrite`, allows `.htaccess` in `/var/www/` only. |
| `docker/php.ini` | Production PHP settings (uploads, memory, OPcache with `validate_timestamps=0` — code only changes on redeploy). |
| `docker-entrypoint.sh` | Binds Apache to `$PORT`; resolves `APP_URL` from `RENDER_EXTERNAL_URL` if unset; touches the SQLite file if missing; runs `migrate --force`; caches config/routes/views; starts `queue:work` in the background; serves Apache in foreground. |
| `render.yaml` | Docker web service, free tier, health check `/up`, env vars (secrets `sync: false`). Persistent disk block commented out — see item 7. |
| `.dockerignore` | Keeps vendor, node_modules, `.env`, the SQLite file, logs, and tests out of the build context. |

## Render steps (Jackson's part)

1. Create the GitHub repo for `ai-support-saas` (empty repo, as
   with business-dashboard — the Muse GitHub app could not
   create repos, returning 403) and push `main` to it.
2. In Render: New → Web Service → connect the repo → Render
   detects `render.yaml` (or pick Docker manually).
3. **Card:** Render requires a card even for the Free tier ($1
   temporary authorization). Jackson previously declined to add
   one for the business-dashboard deploy. A live deploy here
   waits on the same decision — this document does not ask for
   the card, it records that the deploy is blocked on it.
4. Set the secrets in the dashboard: `APP_KEY` (generate with
   `php artisan key:generate --show`), `APP_URL` (the service's
   `.onrender.com` URL, or leave unset — the entrypoint uses
   `RENDER_EXTERNAL_URL`), `OPENAI_API_KEY` only if using OpenAI.
5. Deploy, then check: `/up` → 200, `/login` → 200, register a
   user, upload a small `.txt`, ask a question, check `/usage`.
6. Confirm `queue:work` is running (Render logs show the worker
   starting; an upload should move pending → ready).

## What is NOT verified

- **The Dockerfile has been built** — on the VPS deploy
  2026-12-03 (Hostinger, Docker + Traefik). The first build
  found two defects, both fixed in the repo: missing
  `libxml2-dev`, and the entrypoint never applying
  `APACHE_DOCUMENT_ROOT`. The image builds clean now.
- **Trusted-proxy behavior is exercised in production** behind
  Traefik (HTTPS works, secure session cookies are set), but it
  was never tested against a proxy on the dev server. If the
  deployed app generates `http://` URLs or the login throttle
  behaves oddly, this is the first place to look.
- **Live deploy: done on a VPS, not on Render.** The app is
  live at https://ai-support.srv2057507.hstgr.cloud (own Docker
  container, Traefik route, Let's Encrypt). No Render service
  exists — Render still needs a card even for Free.
- **No real provider in production.** `AI_PROVIDER=mock` stays
  the default. Before pointing real users at a real provider,
  re-test prompt injection against that provider (Day 24) and
  confirm the pricing snapshot (Day 21) is current.

## Pre-launch checklist (run through before real users)

- [ ] `APP_KEY` set in the dashboard (not the dev key)
- [ ] `APP_DEBUG=false`, `APP_ENV=production`
- [ ] Storage/database option chosen (A, B, or C above)
- [ ] Mail provider configured (or accept that reset/verify emails never arrive)
- [ ] `AI_PROVIDER` deliberately chosen (mock is not semantic search)
- [ ] Prompt-injection re-tested against the real provider (Day 24)
- [ ] Backup routine in place (item 11)
- [ ] First-deploy smoke test done (step 5 above)
