# Upwork profile and proposals — AI Support SaaS (Day 57)

**Date:** 2026-12-04
**Status:** DRAFTS ONLY. Nothing here has been sent, applied to,
published, or used to create any account. No client, review,
earning, or job history is claimed anywhere below — there is none
yet. Every fact about the project is taken from
[docs/case-study.md](case-study.md) and the README on this date.
**Before anything is sent, Jackson must:** create the Upwork
account (none exists yet), set the rate, add a photo, and re-check
each job link — Upwork listings close fast (one of the five found
today was already closed).

**Rate (consistent with the Day 23 dashboard-track profile pack
`~/workspace/your_files/upwork-profile-day23.md`): $18/hr to start,
$25/hr after 2–3 completed reviews.** Package prices match
[docs/service-packages.md](service-packages.md): $80 / $150 / $300.
**Availability to confirm:** Jackson's real constraint is ~1 hr/day
(~7 hrs/week). Upwork asks for weekly availability when the profile
is created — set it honestly there; do not promise 30 hrs/week to
a client whose job asks for it (Jobs 1 and 4 below ask for more
than 30 hrs/week — see the fit notes).

---

## 1. Upwork profile — headline

**Primary (paste exactly):**

```text
AI SaaS Full-Stack Developer | Laravel + React + LLM Integration (RAG)
```

**Alternative, if the primary is too long for the title field:**

```text
Laravel + React Developer | AI Chatbots & RAG over Your Documents
```

## 2. Upwork profile — overview

Paste-ready. ~1,900 characters. Every claim is verifiable in the
public repository or the live demo; the limits are stated in the
profile itself, because a technical client will find them anyway.

```text
I build Laravel + React apps where the AI answers from your documents — not from its training data, and never by guessing.

My latest project, built from scratch: an AI Support SaaS in Laravel 13 (PHP 8.3, React 18 + TypeScript + Inertia 2, Tailwind, SQLite). A business uploads its own documents and staff ask questions in a chat thread. Every answer is grounded in the uploaded documents, carries [n] citations naming the document, chunk and score (PDF page / Markdown section where available), or the app says "I don't know based on the available documents." — with zero sources — when the documents don't contain the answer.

What is actually in the build, with proof in the repo:
- Multi-tenant organizations (owner / admin / member), server-side tenant isolation — cross-organization access returns 403, probed by tests on every resource route
- Document pipeline: .txt / .md / .pdf upload with content-based MIME validation, private per-organization storage, background processing with visible status, duplicate detection by content hash, failed-document retry
- RAG: chunking (1,000 chars / 200 overlap), embeddings, org-scoped retrieval (top-k 5), streaming SSE chat with a non-streaming fallback, safe retry of a failed ask
- Usage dashboard: requests, tokens and estimated cost by day / model / provider, estimates always badged as estimates
- 418 automated tests (2,770 assertions), rate limits on login / ask / upload, security reviewed twice
- Live demo: https://ai-support.srv2057507.hstgr.cloud (demo@example.com / demo-password) — deployed in its own Docker container on a VPS
- Repo: https://github.com/muhammadasim09666-lgtm/ai-support-saas — case study in docs/case-study.md

Honest about the limits: this is a self-initiated portfolio project, not client work. The default AI provider is a deterministic mock (word-overlap retrieval, not semantic search); the Ollama/OpenAI wiring is built behind one provider interface and tested with HTTP mocks, but no live provider call has been verified against the app yet. There is no website chat widget, no WhatsApp integration, and no live-data lookup (orders, bookings) — the app answers from uploaded documents only, for staff, inside the app. I say this up front because the clients I want are the ones who value a developer who tells them where the edge is before they pay.

I also build Laravel admin dashboards (a second portfolio project: users CRUD, roles, CSV import, real Excel export — github.com/muhammadasim09666-lgtm/business-dashboard).

I am in Pakistan (Asia/Karachi), I work in small verified steps, and I show the working result before I call it done. Starting at $18/hr while I earn my first Upwork reviews.
```

## 3. Profile fields to set when creating the account

- **Hourly rate:** $18.00/hr
- **Title:** the primary headline above
- **English:** list honestly (conversational written English; do not
  claim "fluent" unless Jackson is comfortable defending it on a
  client call)
- **Availability:** set to the real ~1 hr/day (~7 hrs/week) —
  do not select "more than 30 hrs/week"
- **Location / timezone:** Pakistan, Asia/Karachi
- **Skills to add (tick only these — all demonstrated in the repo):**
  Laravel, PHP, React, TypeScript, JavaScript, Inertia.js, Tailwind
  CSS, SQLite, MySQL, REST API, AI Integration, RAG, OpenAI API,
  Chatbot Development, Docker, PHPUnit, Git, HTML5, CSS3
- **Do NOT tick:** Python, LangChain, Pinecone, Qdrant, FastAPI,
  Flutter, Vue.js (for this profile — Vue belongs on the dashboard
  profile), WhatsApp API, or any skill not demonstrated. Several
  jobs below ask for Python/LangChain; the honest answer is to bid
  on the work, not to claim the stack.
- **Employment history:** leave blank or add "Self-initiated
  portfolio projects, 2026" — do not invent an employer.
- **Hourly rate note:** $25/hr after 2–3 completed reviews (say so
  in the overview, as above — it is already there).

## 4. Portfolio — add the AI Support SaaS as portfolio item #2

Portfolio item #1 stays the Business Dashboard from the Day 23
pack. Add this as item #2 (and, if Upwork allows only one
"featured" project, feature this one — it is the specialization).

- **Title:** AI Support SaaS — Grounded Document Q&A with Citations (Laravel + React + RAG)
- **Description (paste):**

  > Self-initiated portfolio project: a multi-tenant SaaS where a
  > business uploads its own documents (.txt / .md / .pdf) and staff
  > ask questions in a chat thread. Answers are grounded in the
  > uploaded documents with [n] citations (document, chunk, score,
  > PDF page / Markdown section) or an honest "I don't know" with
  > zero sources. Laravel 13 + React 18 / TypeScript / Inertia 2,
  > background document processing with visible status, duplicate
  > detection by content hash, server-side tenant isolation (403 on
  > every cross-org route, tested), SSE streaming chat, usage/cost
  > dashboard with estimates badged as estimates, 418 tests
  > (2,770 assertions). Live demo on a VPS in its own Docker
  > container. Honest limit: the default provider is a word-overlap
  > mock, not semantic search; Ollama/OpenAI wiring is built behind
  > one interface and tested with HTTP mocks, not yet verified live.
- **Links:** repo https://github.com/muhammadasim09666-lgtm/ai-support-saas
  · live demo https://ai-support.srv2057507.hstgr.cloud
  · case study in the repo: docs/case-study.md
- **Skills for this item:** Laravel, PHP, React, TypeScript,
  Inertia.js, Tailwind CSS, RAG, OpenAI API, Chatbot Development,
  Docker, PHPUnit
- **Screenshots:** use the three landing-page screenshots in
  `public/images/landing/` (local repo only, commit `481fa8f` —
  NOT on GitHub yet; the Days 31–60 push has not happened, so do
  not link them — upload the image files directly to Upwork
  instead) or the
  `docs/demo/` screens (local-only — do not link them, they 404 on
  GitHub; upload the image files directly to Upwork instead).
  The demo video `docs/demo/product-walkthrough.mp4` is a DRAFT —
  do not attach it to the profile until Jackson approves it.

---

## 5. Five suitable Upwork jobs — found and checked live

Checked 2026-12-04 ~15:21–15:22 PKT by opening each job page.
"Verified open" means the page loaded with full job details and no
"no longer available" notice at that time. **Upwork does not show
open/closed status to logged-out visitors beyond that, so re-check
each link while logged in before applying — a job can close at any
hour.** One of the six jobs found today was already closed (see
"Found but closed" below); that is the normal hit rate here.

### Job 1 — BEST FIT — verified open

- **Title:** AI Full-Stack Developer – AI Agents, RAG Chatbot &
  LLM Integration for SaaS Platform
- **Link:** https://www.upwork.com/freelance-jobs/apply/Full-Stack-Developer-Agents-RAG-Chatbot-LLM-Integration-for-SaaS-Platform_~022124814557581074887/
- **Published:** 2026-11-23 · **Level:** Intermediate · **Type:**
  Hourly, more than 30 hrs/week, 6+ months · **Budget:**
  $15.00–$35.00/hr · **Client:** USA, member since Nov 2025,
  $150 spent, 4 hires · **Activity at check:** 50+ proposals,
  client last viewed 3 days ago, interviewing 0
- **What they want:** RAG document assistant over help docs, SOPs,
  PDFs and customer data (ingestion, chunking, embeddings, vector
  search, source citations, safe fallback); React/Next.js dashboards
  for usage/logs/review queues; REST APIs; auth, RBAC and
  multi-tenant data separation; AI ticket triage; LLM integration;
  tests against real workflows incl. hallucination checks, cost
  control, rate limits; docs and handoff. Also agents/LangChain,
  voice AI, MCP (nice-to-have / stretch).
- **Why it fits:** the RAG + citations + fallback + dashboards +
  multi-tenancy + rate limits + evaluation part is almost exactly
  what Jackson built (see the case study). Stack gap: they want
  Node.js/Express; Jackson's is Laravel/PHP — same architecture,
  different backend language, say so plainly.
- **Fit warnings (do not hide these):** (a) they ask for more than
  30 hrs/week; Jackson has ~7 hrs/week — the proposal must state
  part-time availability up front; (b) they ask for a Loom video
  and 3–4 AI projects — Jackson has ONE RAG project in depth, not
  3–4, and no Loom video yet (recording one is a to-do before
  applying); (c) 50+ proposals already — this is a long shot, apply
  because the fit is real, not because it is likely.
- **Proposal:** draft A below. Must start with the word "AGENT".

### Job 2 — verified open, but likely filled — check before applying

- **Title:** AI Developer Needed to Build Customer Support Chatbot
  with RAG
- **Link:** https://www.upwork.com/freelance-jobs/apply/Developer-Needed-Build-Customer-Support-Chatbot-with-RAG_~022121202212461787113/
- **Posted:** 2026-11-13 · **Level:** Intermediate · **Type:**
  $500 fixed-price · **Client:** Germany, mid-sized company
  (10–99 people), member since May 2026, $221 spent, 2 hires ·
  **Activity at check:** 50+ proposals, **Hires: 1**,
  interviewing 1, client last viewed 2 weeks ago
- **What they want:** customer-support chatbot for a Shopify store
  (OpenAI API + RAG over FAQs, product info, support docs; Shopify
  connection for product/order info; fallback when it cannot answer
  confidently; simple knowledge-base updates; testing, deployment,
  docs). Preferred stack Python / LangChain / Qdrant or Pinecone /
  FastAPI / Shopify API — "open to recommendations".
- **Why it fits (partially):** the RAG-over-documents + fallback +
  knowledge-base-update part is Jackson's Package 3 almost verbatim
  ($300 MVP in [docs/service-packages.md](service-packages.md)).
  The gaps are real and must be stated: Python, not Laravel;
  Shopify order lookup (live data) is something Jackson has never
  built — the positioning doc explicitly excludes e-commerce
  live-order questions for this reason.
- **Fit warnings:** a hire has already been made (Hires: 1) and the
  client has not viewed the job in 2 weeks — most likely filled.
  Apply only if the page still shows it accepting proposals when
  logged in, and expect no reply.
- **Proposal:** draft B below (written to be sent only if the job
  is still genuinely open).

### Job 3 — appears open (not verified from inside Upwork)

- **Title:** AI chatbot & assistant developer – long-term
  white-label partner for a French AI agency (Nebia)
- **Link:** http://upwork.com/freelance-jobs/apply/chatbot-assistant-developer-long-term-white-label-partner-for-French-agency_~022124530703797285871/
- **Published:** 2026-11-22 · **Level:** Expert · **Type:**
  Hourly, less than 30 hrs/week, 6+ months · **Budget:**
  $20.00–$32.00/hr · **Client:** France, member since Jun 2024,
  $3.7K spent, 17 hires, 6 active · **Activity at check:** 50+
  proposals, interviewing 3, client last viewed last week, no
  hires shown on this job
- **What they want:** 1–2 developers to build and maintain AI
  assistants white-label: website FAQ chatbots (WordPress/Shopify,
  handoff to email), internal RAG assistants over Google Drive /
  PDFs, booking/lead-qualification agents (Google Calendar/CRM).
  Application must include: hourly rate; fixed-price quote +
  delivery time for 3 sample projects (A: FAQ chatbot, ~30 pages +
  5 PDFs, WordPress, French only; B: internal assistant over ~200
  Google Drive docs, team of 10; C: appointment-booking agent,
  Google Calendar + email); monthly hosting/maintenance price;
  1–2 links to similar work. Small paid test project first, then
  regular work (several projects/month). NDA required.
- **Why it fits:** the RAG-over-documents work is Package 3; the
  agency model (small test project, then repeat work) is the best
  route to a first review. Sample project B is the closest to what
  Jackson built.
- **Fit warnings:** Expert level; French is "a big plus" and the
  assistants "must answer in natural French" — Jackson does not
  speak French, so he can only offer English-language assistants
  unless the agency supplies French content (state this plainly);
  white-label + NDA means no portfolio credit from this work.
  No proposal drafted for this job today — it needs the three
  sample quotes first, which is a separate half-hour of costing
  (use Package 3's $300 as the anchor for project B, not a guess).
- **Action if pursued:** draft the three sample quotes + monthly
  maintenance price from the service packages before applying.

### Job 4 — appears open, very small budget — first-review option only

- **Title:** AI Chatbot Website Development
- **Link:** https://research.upwork.com/freelance-jobs/apply/Chatbot-Website-Development_~022121983446538158333/
- **Posted:** 2026-11-15 · **Level:** Intermediate · **Type:**
  $50 fixed-price · **Client:** India, member since Nov 15, 2026
  (brand-new account, no spend shown) · **Activity at check:**
  15–20 proposals, interviewing 0, 1 invite sent
- **What they want:** a modern AI chatbot website — clean design,
  AI chat, fast responses, mobile-friendly, frontend + backend.
  Vague scope, no documents, no stack named.
- **Why it is listed:** low competition (15–20 proposals vs 50+),
  genuinely open-looking, and a $50 job is a plausible first
  review. **Why it is last:** $50 for a full chatbot website is
  far below the $300 Package 3 price; a brand-new client with no
  history is a payment/communication risk; the vague scope invites
  scope creep. Only apply if the goal is strictly "first review at
  any price", and then only with a written scope (one chatbot over
  client-supplied FAQs, no live data, no widget) agreed before
  starting.

### Job 5 — appears open, but stale — check before applying

- **Title:** AI Developer for Website Chatbot MVP | Python,
  FastAPI, OpenAI & Supabase
- **Link:** https://www.upwork.com/freelance-jobs/apply/Developer-for-Website-Chatbot-MVP-Python-FastAPI-OpenAI-Supabase_~022118231036528396792/
- **Posted:** 2026-11-05 · **Level:** Intermediate · **Type:**
  $1,200 fixed-price, 2–3 weeks · **Client:** USA, member since
  2015, $39K spent, 16 hires · **Activity at check:** 50+
  proposals, interviewing 0, no hires, **client last viewed 3
  weeks ago**
- **What they want:** chatbot MVP on an existing website (OpenAI
  or Claude, contextual conversations, basic RAG over website
  content/FAQs), Python/FastAPI REST APIs, Supabase for chat
  sessions, website integration, deployment, docs.
- **Why it fits (partially):** the chatbot + basic RAG + deployment
  scope is Package 3 territory and the budget ($1,200) is the
  healthiest of the five. Stack gap: Python/FastAPI/Supabase, not
  Laravel — Jackson would be bidding on the architecture and the
  RAG behavior, not the stack.
- **Fit warnings:** client has not viewed the job in 3 weeks — it
  may be abandoned. Verify it is still accepting proposals while
  logged in before spending a proposal on it.

### Found but closed — do NOT apply

- **Full-Stack Developer (React + Node.js): AI Assistant with RAG
  + Stripe Subscriptions** (Intermediate, $20–$25/hr, $300 fixed
  in the description, published 2026-10-16) —
  https://www.upwork.com/freelance-jobs/apply/Full-Stack-Developer-React-Node-Assistant-with-RAG-Stripe-Subscriptions_~022111102434796331579/
  — page opened 2026-12-04 15:21 PKT says **"This job is no
  longer available."** This was the closest single match found
  (RAG chat with streamed answers + source references, chunking,
  embeddings, edge cases incl. empty results and API errors) and
  it closed before anyone applied. Lesson recorded: verify a job
  is open the same day a proposal is drafted, and apply the same
  week it is posted.
- **Not listed as suitable (found, deliberately excluded):**
  "Senior Laravel / PHP / AI Full-Stack Developer" (requires 5+
  years verifiable professional Laravel experience — Jackson
  cannot claim that); "Senior Laravel Architect / Technical
  Advisor" (senior architect role, last crawled 72 days ago);
  "Senior Software Engineer, Applied AI" (6+ years required,
  $20–$38/hr). All three are real jobs; none is a fit for a
  first Upwork profile. Do not apply to them.

---

## 6. Proposal draft A — Job 1 (AI Full-Stack Developer, RAG SaaS)

**Send to:** Job 1 link above. **Rate:** $18/hr.
**Must start with the word "AGENT"** (the client screens on it).
**Before sending:** record a short Loom walkthrough of the live
demo (the client explicitly asks for one) and re-check the job is
still open. Paste-ready below; the bracketed note is a reminder,
not part of the proposal.

```text
AGENT — I built the exact RAG core you describe, end to end, and you can click it right now.

Live demo: https://ai-support.srv2057507.hstgr.cloud (sign in with demo@example.com / demo-password). Upload a PDF, watch it process, ask a question, and you get a streamed answer with [n] citations naming the document, chunk and score — or an honest "I don't know" with zero sources when the documents don't contain the answer. That behaviour is the part I care most about: a support bot that invents a fee or a policy is worse than no bot.

What I built (Laravel 13 + React 18 / TypeScript / Inertia 2, public repo: https://github.com/muhammadasim09666-lgtm/ai-support-saas):
- Document ingestion: .txt / .md / .pdf, content-based MIME validation, private per-organization storage, background processing with visible status, duplicate detection by content hash, failed-document retry
- Retrieval: chunking (1,000 chars / 200 overlap), embeddings, org-scoped top-k retrieval, capped cited context, score-0 chunks can never ground an answer
- Chat: SSE streaming with a non-streaming fallback, safe retry, conversation history, sources persisted with every assistant message
- Multi-tenancy: organizations with owner/admin/member roles, server-side isolation — cross-org access returns 403, probed by tests on every resource route
- Usage/cost dashboard: requests, tokens and estimated cost by day/model/provider, estimates always badged as estimates
- 418 automated tests (2,770 assertions), including a 14-case RAG evaluation set that records exactly where the mock provider falls short (multi-fact synthesis, synonym gap, conflicting documents) instead of hiding it
- Rate limits on login/ask/upload, provider failures mapped to plain user messages (including a distinct message for a busy provider), deployed in its own Docker container on a VPS

How I would make sure a RAG chatbot gives accurate, cited answers: retrieve first from the organization's ready documents only; build the context from whole chunks with their source attached; require the model to answer only from that context with [n] citations; return a fixed don't-know with zero sources when nothing relevant is retrieved; and run a written evaluation set of real questions against the client's own documents before handoff, so accuracy is measured, not asserted. That is the process I used on my own build, and the evaluation doc is in the repo (docs/rag-evaluation.md).

Two honest notes. First, your stack is Node.js/React and mine is Laravel/PHP — the architecture (ingestion → chunk → embed → retrieve → ground → stream) is the same, and I am applying on the RAG behaviour and the dashboard work, not claiming Node experience I don't have. Second, I have one RAG system built in full depth, not 3–4 separate AI projects — I would rather show you one system you can test than four thin ones. The Loom walkthrough is here: [ADD LOOM LINK BEFORE SENDING].

On hours: I work part-time, around 7 hours a week (about an hour a day), at $18/hr while I earn my first Upwork reviews. If you need 30+ hours a week from one person, I am not that person — but if the first module can start small (the RAG assistant over your help docs and SOPs, with the evaluation set run against them), I can deliver it in focused milestones. Suggested first milestone: RAG assistant over your docs with citations + don't-know path + usage view, demoed against your own documents.

Happy to start with your hardest 10 questions and show you what the retrieval does with them before we agree on scope.
```

## 7. Proposal draft B — Job 2 (Shopify RAG chatbot, $500 fixed)

**Send to:** Job 2 link above, **only if the job is still accepting
proposals when logged in** (1 hire already made — see the fit
note). **Price:** $500 fixed, matching the posted budget, in two
milestones (see below). Paste-ready below.

```text
Hi — I built a document-grounded support chatbot, and you can test the working version before you decide anything.

Live demo: https://ai-support.srv2057507.hstgr.cloud (demo@example.com / demo-password). Upload your FAQs or a policy PDF, ask a question, and the answer comes back quoted from your document with a [n] citation — or the app says "I don't know based on the available documents." when the answer isn't in there. That fallback is the feature your customers will notice most: it is what stops the bot inventing a returns rule or a shipping date.

How I would approach your store:
1. RAG core first (milestone 1, $300): your FAQs, product information and support docs ingested — chunked, embedded, retrievable — with a chat that answers from them, cites its source on every answer, and falls back honestly when it can't answer. A simple admin view for your team to add, replace or remove documents, and a written evaluation: 10 of your real customer questions run against the bot before handoff, with the results shown, including the ones it gets wrong.
2. Shopify connection second (milestone 2, $200): product and order information through the Shopify API, so "where is my order?" and "is this in stock?" are answered from live data, not from documents.

One thing to be straight about: my build is Laravel + React, and your preferred stack is Python / LangChain / FastAPI. The RAG behaviour — retrieval, grounding, citations, the don't-know path — is the same problem in either stack, and that is what my repo proves (418 tests, public: https://github.com/muhammadasim09666-lgtm/ai-support-saas, case study in docs/case-study.md). If you need the final code in Python specifically, I can build the RAG core as a Python service the same way; if the stack is flexible, I can deliver the working Laravel version faster. I have not integrated the Shopify API before, which is why I put it in its own milestone after the RAG core is proven — you don't pay for the integration until the chatbot itself works on your documents.

Timeline: 2–3 weeks for both milestones at my part-time pace (about an hour a day, focused milestones with a demo at each step). The first thing I would need from you: your FAQs and 2–3 real documents, plus your 10 most-asked customer questions — those become the evaluation set.

I am a new Upwork freelancer (no reviews yet, $18/hr equivalent on hourly work), so I am pricing this at your posted $500 to earn the first review — with the working demo and the public repo doing the talking instead.
```

---

## 8. What is still missing before any of this can be sent

- [ ] **Upwork account does not exist yet** — Jackson creates it;
  nothing in this doc creates or publishes anything.
- [ ] **Loom walkthrough video** — Job 1 explicitly asks for one;
  record a 2–3 minute walkthrough of the live demo (the Day 54
  recording script, docs/demo-script.md, is the shot list). The
  Day 54 video itself is a silent draft and is not approved for
  public use — do not attach it as-is.
- [ ] **Re-check every job link while logged in** the day Jackson
  applies — Job 2 may already be filled, Job 5 may be abandoned,
  and the closed React+Node job proves listings disappear in
  days.
- [ ] **Availability decision** — Jobs 1 (and 4's agency work)
  assume more hours than Jackson's 1 hr/day. Either apply only
  to fixed-price / small-milestone work, or state part-time hours
  up front as both drafts do.
- [ ] **Profile photo + English level + employment history** —
  Jackson's choices, not filled in here.
- [ ] **Job 3's three sample quotes** — not drafted here; cost
  them from the service packages ($300 anchor for project B)
  before applying.
- [ ] **The demo is still Northwind (a shop), not an institute**
  — the proposals link the live demo as-is and the profile says
  what it is; do not describe it as an institute demo.

## Sources

- What was built, with evidence:
  [docs/case-study.md](case-study.md)
- Target customer and exclusions (incl. why e-commerce live-order
  questions are out of scope): [docs/positioning.md](positioning.md)
- Packages and prices: [docs/service-packages.md](service-packages.md)
- Demo and recording script: [docs/demo-script.md](demo-script.md),
  [docs/demo-data.md](demo-data.md)
- Prior Upwork profile pack (dashboard track, same $18/hr rate):
  `~/workspace/your_files/upwork-profile-day23.md`
- Jobs: all five links in §5, opened and read 2026-12-04
  ~15:21–15:22 PKT; statuses are as of that check only.

---

*Written 2026-12-04 as the Day 57 deliverable. Drafts only — nothing
sent, applied to, or published. Prices are test starting prices.
Every capability claimed is demonstrated in the repository on this
date; if a capability changes, this document must change with it.*
