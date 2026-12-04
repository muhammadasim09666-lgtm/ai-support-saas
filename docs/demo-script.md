# Product demo — recording script (Day 54)

**Video:** `docs/demo/product-walkthrough.mp4` — 2:00 (120 s),
1280×720, H.264, silent, section captions burned in.
**Status:** DRAFT — recorded 2026-12-04, not approved for public use.
Jackson approves before it is shown to anyone outside this project.

## What it shows

A real walkthrough of the app — not staged screenshots. Every click
in the video happened in a headless Chrome session against a scratch
copy of the app (fresh database, seeded demo data), through the real
UI, the real upload form, the real queue job, and the real streaming
chat endpoint. Nothing on screen is faked, and nothing is hidden:
the demo-data banner is visible on every authenticated page.

## Demo-organisation decision (the open question from Day 53)

**Kept Northwind Outfitters (Demo)** — the fictional outdoor-gear
shop from the Day 50 seeder — and labelled it a generic proof, exactly
as Day 53 decided for the landing page. Re-skinning the seeder to
institute documents (fee structure, batch timetable, admission
policy) was NOT done, because the live VPS demo the landing page
points to is still Northwind: a re-skinned local video would show a
different demo from the one a viewer can actually open. If the
institute re-skin happens later, it needs a re-seed of the live VPS
demo (a separate, approved step) and this video must be re-recorded
at the same time, with the landing screenshots updated too.

## Honesty notes — read before showing this to anyone

- **The answers are NOT from a language model.** The app runs the
  `mock` provider: deterministic word-overlap retrieval that quotes
  the top retrieved chunk verbatim, with `[n]` citations. The video
  demonstrates retrieval, grounding, citations, and streaming — not
  LLM reasoning. No real Ollama/OpenAI call has ever run against
  this app. The narration says so at 1:53.
- **The company, documents, and questions are fictional.**
  Northwind Outfitters does not exist; the policies were invented
  for the demo. The video never claims a real customer.
- **Usage figures are estimates.** The mock provider reports no
  token counts, so every usage row is badged as estimated and the
  cost is approximate ($0.00 here). The narration says so at 1:34.
- **The demo account is public.** Sign-in is
  `demo@example.com` / `demo-password`, shown on the landing page
  itself. It owns nothing but fictional demo data.
- **Recorded on a local dev server** (127.0.0.1:8001), not on the
  live VPS. The product is the same code; the URL is not.
- The bunny.net font fetch fails in this sandbox (no egress), so the
  video renders with a fallback font — cosmetic only, same as the
  Day 44/51 walkthroughs.

## How it was recorded

- Scratch copy: `rsync` of the repo at commit `481fa8f` (Day 53) to
  `~/.day54-scratch`, fresh SQLite database, `php artisan
  db:seed --class=DemoSeeder`, served on 127.0.0.1:8001 with a
  `queue:work` worker running. The real dev `database.sqlite` was
  never touched.
- Driver: `~/.day29-chrome/day54-record.js` (Playwright +
  Chrome for Testing 159, `recordVideo`, viewport 1280×720).
  It logs every step with a video timestamp to
  `~/.day54-video/step-log.json`.
- The new document uploaded on camera is
  `~/.day54-warranty.md` — "Warranty & Repairs Policy", a synthetic
  Northwind document written so the mock retriever grounds the demo
  question on it (it did: top source chunk #0, score 0.49).
- Captions burned in with ffmpeg `drawtext` (DejaVu Sans); the
  source screencast is `~/.day54-video/page@*.webm`.
- Takes: take 1 (3:38) was discarded — the poll script matched the
  word "pending" in the upload form's hint text, so it waited 90 s
  for a document that was already Ready, and the thread was filmed
  scrolled mid-answer. Take 2 was stopped when the queue worker died
  after the scratch database was replaced under it (a worker holds
  the old SQLite file — restart the worker after any DB reset).
  Take 3 died in a VM reset that wiped PHP (wipe #10; PHP 8.3.6 was
  restored by the system replay, Composer 2.11.3 reinstalled via the
  SHA-384-verified official installer). Take 4 is the kept video.

## Shot list — exact clicks and narration

Times are video timestamps (mm:ss). The video is silent; the
narration below is the read-along script for a voiceover or for
presenting it live. Each block fits its window at a normal speaking
pace.

### 0:00–0:13 — Landing page (logged out)

**On screen:** the Day 53 landing page — headline "Stop retyping
the same answers. Ask your institute's documents instead.",
"Try the live demo" button, demo sign-in printed on the page.

**Narration:** "This is AI Support SaaS — a small app that lets a
business ask questions of its own documents, and get answers quoted
from them, with the source named. It is built for small training
institutes, whose staff retype the same admission, fee, and
timetable answers all day. The demo uses a fictional outdoor shop,
Northwind Outfitters, so nothing real is shown."

### 0:13–0:18 — Sign in

**Clicks:** "Log in" (top right) → type `demo@example.com` →
type `demo-password` → click "Log in".

**Narration:** "We sign in with the public demo account. It owns
nothing but fictional demo data."

### 0:18–0:33 — Dashboard

**On screen:** dashboard for Northwind Outfitters (Demo); amber
"Demo data" banner; document count, recent conversations, usage
summary.

**Narration:** "This is the dashboard for Northwind Outfitters,
the demo organisation. It shows the documents, recent
conversations, and usage at a glance. The amber banner marks
everything here as demo data."

### 0:33–0:43 — Knowledge base

**Clicks:** "Documents" in the left nav.

**On screen:** three seeded documents — Returns & Refunds Policy,
Shipping Guide, Trailhead Backpack guide — all Ready.

**Narration:** "The knowledge base holds three documents — a
returns policy, a shipping guide, and a product guide. Each one
was uploaded and processed by the real pipeline: extract, chunk,
embed."

### 0:43–0:49 — Upload a new document

**Clicks:** type title "Warranty & Repairs Policy" → "Choose File",
pick `Warranty & Repairs Policy` (.md) → click "Upload document".

**Narration:** "Now we add a fourth: a warranty and repairs
policy, uploaded as a Markdown file through the same form a staff
member would use."

### 0:49–0:56 — Processing

**On screen:** the new row appears as Pending, then flips to Ready
(1 chunk) on the next refresh — the queue worker processed it in
under a second.

**Narration:** "It starts as pending, and the background job
processes it until the status flips to Ready, with one chunk
stored."

### 0:56–1:03 — Ask a question

**Clicks:** "Conversations" → "New conversation" → click the
composer → type "How long is the warranty and what does it cover?"
→ press Enter.

**Narration:** "A new conversation, and we ask the question a
customer would actually ask: how long is the warranty, and what
does it cover?"

### 1:03–1:20 — Answer + sources

**On screen:** the answer streams in — "The available documents
say [1]: Warranty & Repairs Policy…" — quoted verbatim from the
uploaded file; the Sources list names the document, chunk #0, and
score, plus the other documents considered. The view is scrolled so
the question and the citation are visible.

**Narration:** "The answer is quoted from the document, not written
from memory: a two-year warranty against manufacturing defects. The
citation names the source — Warranty and Repairs Policy, chunk zero
— and the sources list shows the other documents it considered and
their scores. If nothing relevant existed, it would say so instead
of inventing an answer."

### 1:20–1:34 — Conversation history

**Clicks:** "All conversations" (top right of the thread) — or
"Conversations" in the nav.

**On screen:** the list, newest first — the warranty conversation
on top, then the three seeded threads (Returns & refunds, Shipping,
Trailhead Backpack).

**Narration:** "Every conversation is kept, newest first, so staff
can see what was already asked and answered — and the owner can see
what customers keep asking about."

### 1:34–1:53 — Usage page

**Clicks:** "Usage" in the left nav.

**On screen:** 11 total requests, 7,214 tokens, estimated cost
$0.00; the amber notice "Includes 11 estimated rows — the provider
did not report token counts for them, so tokens were estimated from
character counts and the cost is approximate."

**Narration:** "The usage page shows what the AI use actually cost:
eleven requests, about seven thousand tokens, and an estimated cost
of zero dollars — because the demo provider is a mock that reports
no token counts, so every row is badged as an estimate. The app
never presents an estimate as an exact figure."

### 1:53–2:00 — Close

**Clicks:** "Dashboard" in the left nav.

**Narration:** "That is the whole product: upload, ask, track —
with sources always visible. It is a draft demo of a portfolio
project, not a live service, and the answers here come from
word-overlap retrieval, not a language model."

## Reproduce it (one take, ~5 minutes)

```bash
# 1. Scratch copy + fresh database (never the real dev database)
rsync -a --exclude .git --exclude node_modules \
  --exclude database/database.sqlite \
  --exclude storage/app/private/documents/ \
  ~/workspace/ai-support-saas/ ~/workspace/.day54-scratch/
cd ~/workspace/.day54-scratch
cp .env.example .env && php artisan key:generate
touch database/database.sqlite && php artisan migrate --force
php artisan db:seed --class=DemoSeeder --force

# 2. Serve + queue worker (start the worker AFTER the DB reset —
#    a running worker holds the old SQLite file and will never see
#    new jobs after a reset)
php artisan serve --host=127.0.0.1 --port=8001 &
php artisan queue:work --tries=3 &

# 3. Record (Playwright + Chrome for Testing, in
#    ~/workspace/.day29-chrome/)
node day54-record.js   # writes ~/.day54-video/page@*.webm + step-log.json

# 4. Captions + MP4 (ffmpeg drawtext, DejaVu Sans) — see the
#    command history for the exact filter chain, or re-derive the
#    caption windows from the new step-log.json.
```

## Remaining issues

- **No voiceover.** The video is silent with burned-in captions;
  the narration above is text only. A voiceover (or a live
  presenter reading it) is still to be recorded if Jackson wants
  one.
- **2:00 flat** — one second short of a round "2 minutes" and at
  the short end of the plan's 2–3 minute range. The walkthrough
  covers every required beat; padding it would add dead air.
- **The caption bar overlaps the chat composer** at 1:03–1:20
  (bottom-centre). Readable, but the composer is partly covered
  while the caption is up.
- **Not yet approved for use.** Draft until Jackson says otherwise.
- The live VPS demo is still Northwind (Day 50 seed); this video
  matches it. If the institute re-skin is ever approved, re-record
  this video and re-seed the VPS demo together.
