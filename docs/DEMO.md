# Demo — AI Support SaaS MVP

**Status: DONE — screenshots and video captured 2026-12-03 (Day 29).**
This file is the demo script: the shot list, the exact narration,
and the seeding steps to reproduce it. The screenshots in
[docs/demo/](demo/) are real screenshots of the running app — no
mockups, no AI-generated images. The video (`demo.mp4`, same
folder) is a silent slide-style cut of those screenshots, assembled
with ffmpeg: 32 seconds, 1280×800, 8 shots × 4 seconds, with a
caption burned into each shot. There is no voiceover track. Read
the narration below while watching it.

## The demo in 30 seconds

A business uploads its own documents — a refund policy, a shipping
FAQ, a warranty guide — and asks questions in plain language. The
app answers from those documents only, shows the exact source chunk
each answer came from, and says "I don't know" when the documents
don't contain the answer. Every request is tracked on a usage
dashboard with tokens and cost.

## Shot list

| # | Shot | File | What it shows |
|---|---|---|---|
| 1 | Landing page (logged out) | `01-landing.png` | Branded landing: "Answers from your own documents.", Upload / Ask / Track cards |
| 2 | Login page | `02-login.png` | Breeze login form |
| 3 | Dashboard | `03-dashboard.png` | Real seeded stats for the Acme Support org: 3 ready documents, usage totals |
| 4 | Documents list | `04-documents.png` | The three seeded documents, all `ready`, with uploader and date |
| 5 | Conversations list | `05-conversations.png` | Empty state before the first conversation |
| 6 | Ask — refund policy | `06-conversation-refund.png` | "What is your refund policy?" answered with a quoted chunk and a `Refund policy` source |
| 7 | Ask — shipping | `07-conversation-shipping.png` | "How long does standard delivery take?" answered from the Shipping FAQ — a different source in the same thread |
| 8 | Usage dashboard | `08-usage.png` | Real rows: 2 chat asks + 3 embedding rows, tokens and estimated cost, estimated rows badged. **Note the sidebar in this shot:** the organization name is missing under "ORGANIZATION" (only "· Switch" shows) — a real UI bug found by these screenshots, not a capture error. `UsageController` passed `organization` as a plain name string, which overrode the shared organization object prop the sidebar reads. Fixed after Day 29: the page prop is now `organization_name`, with a regression test asserting the shared object survives on `/usage`. |

## Narration script (2 minutes)

Read at a calm pace (~140 words/minute). Timestamps assume the
silent video cut in `demo.mp4`.

**[0:00 – 0:15, shot 1 — landing page]**

> This is AI Support SaaS: a support chatbot that answers from your
> own documents, not from its training data. A business uploads its
> policies, manuals, and FAQs — and customers or staff ask questions
> in plain language.

**[0:15 – 0:30, shots 2–3 — login, dashboard]**

> Sign in, and you land on the dashboard for your organization.
> Everything here is scoped to one business: its documents, its
> conversations, its usage. Another organization can never see any
> of it.

**[0:30 – 0:50, shot 4 — documents]**

> The knowledge base is just the documents you upload. These three
> — a refund policy, a shipping FAQ, and a warranty guide — were
> uploaded as text, Markdown, and PDF. Each one is validated,
> stored privately, and processed in the background: text extracted,
> split into chunks, embedded. When a document is ready, it can
> ground answers.

**[0:50 – 1:20, shot 6 — refund question]**

> Ask a question, and the answer streams back — grounded in the
> documents, with the source underneath. "What is your refund
> policy?" The answer quotes the refund policy chunk verbatim and
> cites it: Refund policy, chunk zero. Nothing here is invented.

**[1:20 – 1:40, shot 7 — shipping question]**

> Ask something else, and retrieval picks a different document.
> "How long does standard delivery take?" — this time the source is
> the Shipping FAQ. And if the documents don't contain the answer,
> the app says "I don't know based on the available documents"
> instead of guessing.

**[1:40 – 2:00, shot 8 — usage]**

> Every request is tracked: tokens, cost, and whether the count was
> reported by the provider or estimated. Estimated rows are badged,
> never presented as exact. That is the whole product: upload, ask,
> track — with the sources always visible.

## How this was made

- **App:** a scratch copy of the project (so the real dev database
  was never touched), seeded with a demo account
  (`demo@example.com`), one organization (Acme Support), and three
  real documents (refund policy `.txt`, shipping FAQ `.md`,
  warranty guide `.pdf` — the PDF was hand-written and verified
  with `pdftotext` before seeding).
- **Processing:** the documents were processed by the real
  `ProcessDocument` queue job — extract, chunk, embed — and reached
  `ready` before any question was asked.
- **Questions:** asked through the real chat UI in a headless
  Chrome session (Playwright + Chrome for Testing 159, downloaded
  directly with curl after Playwright's own installer failed twice
  on this server), through the real streaming endpoint, with the
  default `mock` provider. The answers are the app's real answers,
  not staged text.
- **Screenshots:** `screenshots.js` (kept outside the repo) drove
  the browser and captured each shot at 1280×800. Every image in
  `docs/demo/` was checked visually before being kept.
- **Video:** `demo.mp4` is a silent slideshow of the screenshots
  (4 seconds per shot, with the shot captions burned in), assembled
  with ffmpeg. No voiceover was recorded; read the narration above
  while watching.

## What the demo does NOT show

- **A real AI provider.** The answers come from the `mock`
  provider, which quotes the top retrieved chunk verbatim. It
  demonstrates retrieval, grounding, citations, and streaming —
  not language-model reasoning. Ollama/OpenAI are implemented but
  were not called live (no Ollama server, no OpenAI key on the dev
  server).
- **A live deployment.** The app runs on a local dev server in
  these shots. There is no public URL yet.
- **Uploading a file in the UI.** The documents were seeded
  through the backend and processed by the real job; the upload
  form itself is visible on the Documents page but the demo does
  not show a file being picked. The upload path is covered by
  tests, including content-spoofing and hostile-filename cases.

## Reproduce it

From the project root (a scratch copy is safest — the demo data
below is only for showing the product):

```bash
# 1. Scratch copy + fresh database
rsync -a --exclude .git --exclude node_modules \
  --exclude database/database.sqlite \
  --exclude storage/app/private/documents/ \
  ai-support-saas/ ai-support-saas-demo/
cd ai-support-saas-demo
cp .env.example .env && php artisan key:generate
touch database/database.sqlite && php artisan migrate --force

# 2. Seed the demo user, org, and documents (seed-demo.php lives
#    in the scratch copy; it dispatches the real processing jobs)
php seed-demo.php
php artisan queue:work --stop-when-empty

# 3. Serve + screenshot (headless Chrome via Playwright;
#    screenshots.js lives outside the repo)
php artisan serve --host=127.0.0.1 --port=8000
node screenshots.js
```

Demo login: `demo@example.com` / `demo-password-123`.
