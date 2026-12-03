# Next 90 days — client acquisition and product improvement

**Starting point (2026-12-03, Day 30):** the AI Support SaaS
MVP is built, tested (291 tests, 1,848 assertions), documented,
and on GitHub
(https://github.com/muhammadasim09666-lgtm/ai-support-saas).
No live deployment, no real-provider call, no clients, no
income. Full honest state: [docs/REVIEW.md](REVIEW.md).

**Constraints carried over from the 30-day plan:** 1 hour a
day, $0 budget. Nothing in this plan spends money without
Jackson approving it first — the only place money could enter
is the optional OpenAI smoke test in Weeks 5–8, which is
gated on his approval and defaults to **not done**.

**Specialization (the thing being sold):** AI SaaS
Full-Stack Developer — Laravel + React + LLM Integration.
This is a different track from the Laravel dashboard
specialization Jackson already has profile packs for (those
live in `~/workspace/your_files/` — upwork-profile-day23,
fiverr-gig-day24, rozee-linkedin-day25,
proposal-templates-day26, upwork-jobs-day27, rozee-jobs-day28,
pitch-day29, month-review-day30). Nothing below copies those
packs; the positioning, packages, and drafts here are written
fresh for the AI SaaS specialization.

**How to use this plan:** one week = ~7 hours. Each week has
a product job and an income job, so neither track stalls.
Tick a week only when its exit check passes.

---

## Phase 1 — Weeks 1–4: Ship it

Goal: the product becomes something a stranger can click,
and the profiles go live.

### Week 1 — Demo assets live + first deploy attempt

- **Product:** host the 9 demo files (8 screenshots +
  `demo.mp4`, 1.1 MB, currently local-only in `docs/demo/`)
  somewhere stable, and update the README / case study /
  `docs/DEMO.md` links to point at them. Options, cheapest
  first: (a) a public folder in a free static host the project
  already uses; (b) the same remote-storage links the
  dashboard README uses (they expire — note the expiry date
  in the README if this is chosen, it is a stopgap, not a
  fix); (c) keep them out of the repo and link a hosted
  folder. Do not re-push binaries to GitHub — the push tool
  rejects them.
- **Product:** start the deploy. Create the Render service
  from `render.yaml` (steps in `docs/DEPLOYMENT.md`), choosing
  storage option A (accept demo-only data loss, $0) for now.
  The blocker is Jackson's call: Render requires a card even
  for Free ($1 temporary authorization) — he declined this
  for the dashboard project. If he declines again, the deploy
  waits and the week pivots to the Ollama verification below
  plus profiles; say so in the log, don't pretend otherwise.
- **Income:** Upwork profile goes live for this
  specialization (positioning below). No applications yet —
  profile first, proofread, portfolio link attached.
- **Exit check:** demo links work from the GitHub README;
  deploy is either live or explicitly deferred by Jackson's
  card decision, written down.

### Week 2 — Real provider, $0: Ollama

- **Product:** install Ollama locally (or on a machine
  Jackson controls) and run the first **real** provider
  calls against this app: `AI_PROVIDER=ollama`, one real
  document embed + one real ask + one real streamed ask.
  Record what actually happens — latency, token counts
  reported vs estimated, whether the don't-know path still
  triggers, whether citations still map. Update
  `docs/AI-PROVIDERS.md` with a "verified live" note and the
  date. If Ollama can't be installed on the dev server, do it
  on Jackson's own machine and record the results there.
- **Income:** LinkedIn project post goes live (draft below).
  Fiverr gig drafted (idea below) — publish it or hold it
  until the deploy is live; either way, write the decision
  down.
- **Exit check:** a real Ollama call is recorded in the docs
  with numbers, or the install blocker is written down.

### Week 3 — First proposals

- **Product:** fix the two small things the demo showed:
  re-check the "Untitled conversation" observation from Day
  29 (threads showed that title even after messages were
  sent — verify whether auto-title applies on reload; fix or
  document it), and re-run the demo script against the
  current code so the screenshots still match.
- **Income:** send the first 5 Upwork proposals using the
  service packages below (search terms in the outreach list).
  Each proposal links the GitHub repo and the demo. Track
  sent / viewed / replied in one line each — no spreadsheet
  theatre, just the counts.
- **Exit check:** 5 proposals sent; the "Untitled
  conversation" question answered (fixed or documented).

### Week 4 — Review and adjust

- **Product:** if the deploy is live, run the Day 27
  pre-launch checklist against it (`/up` 200, register,
  upload a `.txt`, ask a question, check `/usage`, confirm
  `queue:work` is running). If it is not live, write down
  exactly what is blocking it and what would unblock it.
- **Income:** review the first 5 proposals (any replies?
  any profile views?). Adjust the packages or the overview
  once, based on what actually happened — not on a guess.
  Rozee.pk: one search for Laravel/AI roles (search terms
  below) and note whether anything fits; the dashboard track
  already found the best Rozee fit was a junior PHP/Laravel
  role at PKR 50k–80k, so expect the AI SaaS track to be
  Upwork-first.
- **Exit check:** a one-paragraph Week 1–4 review appended
  to this file: deploy status, proposals sent, replies,
  what changed.

---

## Phase 2 — Weeks 5–8: Prove it

Goal: the real-provider story becomes true, and the stack
catches up to the plan's targets.

### Week 5 — OpenAI smoke test (gated, optional)

- **Product:** ONLY if Jackson approves any spend: create an
  OpenAI key, set `AI_PROVIDER=openai` in a scratch copy,
  run one real embed + one real ask + one real streamed ask,
  and record the real token counts and cost (a few cents at
  most at gpt-4o-mini prices — state the actual spend).
  Then **delete the key from the scratch copy** and keep
  `AI_PROVIDER=mock` as the default. If Jackson does not
  approve spend, skip this week entirely — Ollama is the
  real-provider proof, and the docs already say OpenAI is
  faked-HTTP only. Never present the OpenAI path as verified
  unless this test actually ran.
- **Income:** publish the Fiverr gig if it was held in
  Week 2 (packages below).
- **Exit check:** OpenAI smoke test recorded with real
  numbers and real spend, or explicitly skipped by Jackson.

### Week 6 — Prompt-injection re-test against a real provider

- **Product:** re-run the Day 24 injection test against
  Ollama (and OpenAI if Week 5 ran): put an instruction
  inside a document chunk and ask a question that retrieves
  it. Record whether the provider follows it, quotes it, or
  ignores it. Update `docs/SECURITY.md` residual risks with
  the result and the date. This is the test the Day 24 audit
  explicitly deferred — it is not optional before real users.
- **Income:** send 5 more Upwork proposals (10 total).
- **Exit check:** injection result written in
  `docs/SECURITY.md`, dated.

### Week 7 — Stack upgrade: React 19 / Inertia 3 / Tailwind 4

- **Product:** upgrade the frontend stack to the plan's
  targets (React 19, Inertia 3, Tailwind 4) in a branch,
  run the full suite + build + the demo script, and merge
  only if everything passes. If the upgrade fights back,
  timebox it to the week and record what blocked it — do not
  sink the income track into a dependency upgrade.
- **Income:** one outreach post in a community from the list
  below (a build log, not an ad): what was built, the repo
  link, the demo. No cold DMs, no spam.
- **Exit check:** stack upgraded and green, or the blocker
  written down.

### Week 8 — Coverage numbers + shadcn/ui decision

- **Product:** add a coverage driver (Xdebug or PCOV —
  whichever installs cleanly) and record the first real
  coverage number; `phpunit.xml` already has the `<source>`
  include for `app`. Decide shadcn/ui on evidence: install
  it for one component (e.g. the upload form) and judge
  whether it earns its place — keep it or remove it, and
  write the reason. This closes the last two Definition of
  Done gaps (React 19 was Week 7; shadcn/ui is this week).
- **Income:** review all 10 proposals; if zero replies,
  rewrite the overview once using the proposal-templates
  pattern from the dashboard track (short, specific, one
  portfolio link, one question to the client).
- **Exit check:** a coverage number exists; shadcn/ui is in
  or out with a reason written down.

---

## Phase 3 — Weeks 9–13: Scale and sell

Goal: the foundation stops being a demo stack, and the
income track gets a steady cadence.

### Weeks 9–10 — Storage migration plan

- **Product:** design (do not yet execute) the Postgres +
  object-storage migration — option C in
  `docs/DEPLOYMENT.md`: `DB_CONNECTION=pgsql`, an
  S3-compatible bucket for documents, the `filesystems.php`
  disk change, and the pgvector path for retrieval at scale.
  Write it as a plan with steps and a cost estimate (free
  tiers first). Execute only the $0 parts (e.g. the code
  changes behind a config flag, tested against local
  Postgres if it can be installed free). Paid storage waits
  for the first paying client.
- **Income:** 5 more proposals (15 total). First Rozee
  application for this specialization only if a genuinely
  matching role appears — do not mass-apply.

### Weeks 11–12 — Frontend tests + demo refresh

- **Product:** add Vitest and write the first frontend
  tests for the pages that carry the most logic (chat
  thread send/fallback behavior, usage dashboard period
  filter, documents upload form). Re-record the demo
  screenshots + video against the current code and the live
  deploy (if it exists), and re-host them — the Day 29 demo
  goes stale the moment the UI changes.
- **Income:** 5 more proposals (20 total). Ask one past
  contact or community member for a profile review (no
  invented testimonials — a review of the profile, not a
  fake endorsement).

### Week 13 — 90-day review

- **Product + income:** write the 90-day review in the same
  honest format as [docs/REVIEW.md](REVIEW.md): what
  shipped, what the real provider tests showed, proposals
  sent / replies / interviews / clients, income to date
  (including $0, if that is the number), and the next 90
  days. If the deploy is still not live, the review says so
  and names the blocker.
- **Exit check:** the review exists and the next 90 days are
  written.

---

## Income prep

### Upwork profile positioning (AI SaaS specialization)

**Title:** AI SaaS Full-Stack Developer — Laravel + React +
LLM Integration

**Overview (short — paste as the profile overview):**

> I build AI-powered web apps with Laravel and React: a
> business uploads its documents, and customers get answers
> grounded in those documents — with citations, not
> hallucinations.
>
> What I have built and can show you: a multi-tenant AI
> Support SaaS (Laravel 13, React, Inertia, TypeScript) with
> document upload and processing, RAG question-answering
> with source citations and an honest "I don't know", real
> streaming chat, per-organization AI usage and cost
> tracking, and 291 automated tests. Repository and demo
> video on my profile.
>
> What I do for clients: add an AI feature to an existing
> Laravel app, build an RAG chatbot over your docs, or build
> an AI SaaS MVP from scratch. I work in small, verified
> steps — every feature ships with tests and a demo you can
> click.
>
> Honest note: this is a portfolio MVP, not a production
> system with paying users — yet. The code, the tests, and
> the demo are real, and the limits are written down in the
> repo. My rate reflects that: $18/hr to start.

**Skills (Upwork skills list):** Laravel, React, TypeScript,
Inertia.js, Tailwind CSS, PHP, LLM Integration, RAG
(Retrieval-Augmented Generation), OpenAI API, Ollama, MySQL,
PostgreSQL, SQLite, Docker, Vite, PHPUnit.

**Portfolio entry:** "AI Support SaaS MVP — Laravel + React
+ LLM Integration (RAG)". Description: "Multi-tenant SaaS:
businesses upload documents (txt/md/pdf); customers ask
questions and get grounded answers with citations, or an
honest 'I don't know'. Real SSE streaming, per-org AI usage
and cost tracking, 291 automated tests, Docker + Render
config. Built in 30 days, 1 hour/day, $0 budget." Link: the
GitHub repo. **Do not** list clients, employers, or revenue
— there are none.

**Rate:** $18/hr to start, $25/hr after 2–3 reviews. (This
is the rate the dashboard track set in its plan — the anchor
here is the same, and it is a proposed rate, not an earned
one.)

### Service packages (2–3, with prices)

Prices are anchored to the dashboard track's Fiverr pricing
($80 / $150 / $300) and its $18/hr Upwork rate, and are
proposed prices — not earned rates.

1. **RAG Audit & Fix — $80.** I review your existing RAG
   setup (or chatbot) and fix the grounding: citations that
   actually map to source chunks, a don't-know path that
   fires instead of hallucinating, and a short written
   report of what was wrong and what changed. *Why $80: it
   is a one-day diagnostic with a bounded deliverable — the
   same price as the dashboard track's starter package.*
2. **LLM Feature Sprint — $150.** I add one AI feature to
   your existing Laravel app — a chat over your docs, a
   summarizer, or structured extraction — wired through a
   provider abstraction (Ollama or OpenAI), with tests and a
   demo you can click. *Why $150: a one-feature build, the
   same price as the dashboard track's mid-tier package.*
3. **AI Support Chatbot MVP — $300.** I build the working
   core of this repo against your documents: multi-tenant
   orgs, document upload + processing, grounded Q&A with
   citations, streaming chat, and usage/cost tracking,
   deployed to a host you own. *Why $300: it is the full
   MVP, the same price as the dashboard track's premium
   package — and the repo proves it can be built.*

Hourly alternative for all three: $18/hr, same anchor as
above.

### GitHub portfolio

**Current status (2026-12-03):** the repo is live and
public — https://github.com/muhammadasim09666-lgtm/ai-support-saas
— 261 files pushed (local HEAD `04977ae` includes the
`/usage` sidebar fix; the Day 30 commit still needs a
follow-up push). It contains the full app, 291 tests, the
portfolio README, the case study, the feature list, the
architecture diagram (Mermaid + SVG), and the deployment
config. **Missing:** the 9 demo files (screenshots + video)
— excluded from the push because the push tool rejects
binaries, so the README's demo links 404 on GitHub; and a
live deploy link (no deployment yet).

**Next additions, in order:**

1. Demo assets hosted + README links fixed (Week 1).
2. The Day 30 commit pushed (follow-up push — parent's job).
3. A "verified live" note in `docs/AI-PROVIDERS.md` once
   Ollama runs for real (Week 2).
4. A live deploy URL in the README once the deploy exists
   (Week 1–4, if the card decision allows it).
5. The stack-upgrade commit (React 19 / Inertia 3 /
   Tailwind 4) once it is green (Week 7).
6. A coverage badge — only a real number, never a fake
   one — once a driver is installed (Week 8).

### LinkedIn project post (full draft — post as-is or edit first)

> 30 days. 1 hour a day. $0 spent. One working AI SaaS MVP.
>
> I just finished a 30-day build: an AI customer-support
> SaaS in Laravel + React. A business uploads its own
> documents — refund policies, manuals, FAQs — and customers
> ask questions in plain language. The app answers from
> those documents only, shows the exact source chunk, and
> says "I don't know" instead of guessing.
>
> What is inside:
> - Multi-tenant organizations with roles, and tenant
>   isolation enforced server-side (cross-org access = 403,
>   tested on every route)
> - A document pipeline: content-validated upload, private
>   storage, background processing (extract → chunk →
>   embed → ready)
> - Grounded RAG chat with citations and real streaming
> - AI usage and cost tracking per organization, with
>   reported-vs-estimated tokens
> - 291 automated tests, 15 migrations, Docker + Render
>   config
>
> What it is not (yet): there is no live deployment, no
> production users, and the default AI provider is a
> word-overlap mock — the real Ollama/OpenAI calls are
> implemented but tested with faked responses only. The
> limits are written down in the repo, not hidden.
>
> Next: a real Ollama call, a live deploy, and the first
> client. Repo and demo video in the comments.
>
> #Laravel #React #AI #RAG #BuildInPublic

### Fiverr service idea

**Gig title:** "I will build an AI chatbot that answers from
your own documents (Laravel + RAG)"

**Packages sketch (one line each):** Basic $80 — RAG audit
and grounding fixes with a written report; Standard $150 —
one AI feature added to your Laravel app, tested, with a
demo; Premium $300 — the full AI support chatbot MVP
against your documents, deployed to your host. Same
packages as the Upwork list above, same prices, same
anchors. Publish only when the gig description links the
GitHub repo and the demo — a gig with no proof is just a
claim.

### Outreach list

Concrete places and search terms — no invented contacts, no
named people, no fake leads.

**Upwork search terms (saved searches, check 2–3 times a
week):** "Laravel AI", "RAG chatbot", "OpenAI integration",
"Laravel React", "AI SaaS", "chatbot Laravel",
"document Q&A", "LLM integration". Filters: fixed-price or
hourly under $500 for the first jobs (small, winnable
scope); client with payment verified; job posted in the
last 7 days.

**Where AI-SaaS help is bought (communities and channels —
post build logs, not ads):** the Laravel Discord and
r/laravel (show the repo, ask a real technical question,
mention the build in context); Indie Hackers (a build log
post: 30 days, $0, what the demo caught); X / Twitter
#buildinpublic (the demo video + one honest lesson per
post); the Laravel.io forum (a write-up of the RAG
grounding approach with the repo linked).

**Rozee.pk (Pakistan — secondary, not the main track):**
search "Laravel" + "AI" / "PHP Laravel Developer" once in
Week 4 and note whether anything genuinely matches. The
dashboard track already found the best Rozee fit was a
junior PHP/Laravel role at PKR 50k–80k — expect Upwork to
be the main channel for this specialization, and do not
mass-apply on Rozee.

**Rules for all outreach:** every proposal links the repo
and the demo; every proposal names one specific thing about
the client's job (no template blast); no production
experience is ever claimed; track sent / viewed / replied
as plain counts.

---

## Product improvement track (priority order)

1. **Live deploy** — unblocks everything a stranger needs:
   a URL to click, a demo that runs anywhere, and the first
   real smoke test of the Dockerfile. Blocked only on the
   card decision.
2. **Demo asset hosting** — the README's demo links 404 on
   GitHub until the 9 files live somewhere stable. Cheap,
   fast, and it fixes the portfolio's first impression.
3. **Real Ollama verification** — turns "LLM integration"
   from code-only into a proven live call, for $0. Do it
   before claiming it anywhere.
4. **OpenAI smoke test (gated)** — only with Jackson's
   approval, a few cents at most, key deleted afterwards.
   Proves the OpenAI path and gives real token/cost numbers.
5. **Prompt-injection re-test** — against the real
   provider(s), before any real user. The Day 24 audit
   explicitly deferred this; it is a safety item, not
   polish.
6. **React 19 / Inertia 3 / Tailwind 4 upgrade** — closes
   the plan's stack deltas and the last Definition of Done
   gaps (with shadcn/ui, below).
7. **shadcn/ui** — decide on evidence (one component, keep
   or remove with a reason), not on fashion.
8. **Coverage numbers** — a real coverage figure once a
   driver is installed; then raise it where it matters
   (providers, retrieval, policies) instead of chasing a
   percentage.
9. **Frontend tests (Vitest)** — the React layer currently
   has no test runner; the chat thread and the usage
   dashboard are the first targets.
10. **Postgres + object-storage migration (option C)** —
    the real fix for ephemeral storage on Render Free. A
    plan first, $0 parts second, paid parts only after the
    first paying client.

---

## What good looks like at Day 90

Measurable targets — not claims. Check them on the Week 13
review:

- **Deploy:** live URL exists (or the card decision is
  recorded as the blocker, with the reason, not left vague).
- **Demo:** screenshots + video hosted, README links work
  from GitHub, demo re-recorded against current code.
- **Real provider:** at least one real Ollama call recorded
  with numbers; OpenAI smoke test done or explicitly
  skipped by Jackson; injection re-tested against a real
  provider.
- **Stack:** React 19 / Inertia 3 / Tailwind 4 upgraded and
  green (or the blocker written down); shadcn/ui decided;
  a coverage number exists; Vitest running with the first
  frontend tests.
- **Profiles:** Upwork profile live for this specialization;
  LinkedIn post published; Fiverr gig published or held
  with a written reason.
- **Outreach:** 20 proposals sent; replies and interviews
  counted. (No target number of replies is promised — the
  target is the sending, which is in Jackson's control.)
- **Income:** first client conversation held, or $0 with
  the reason recorded (e.g. no replies yet, deploy blocked).
  Either outcome is written down honestly.

If most of that is true at Day 90, the foundation has become
a product with proof. If it is not, the Week 13 review says
which part failed and why — and the next 90 days start from
that, not from a fresh claim.
