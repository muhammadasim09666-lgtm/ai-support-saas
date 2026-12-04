# Fiverr gig + LinkedIn project post — AI Support SaaS (Day 58)

**Date:** 2026-12-04
**Status:** DRAFTS ONLY. Nothing here has been published, posted,
or used to create any account. No client, review, earning, or
engagement is claimed anywhere below — there is none yet.
**Before anything is published, Jackson must:** create the Fiverr
account (none exists yet) and the LinkedIn post is his to post
from his own account; re-check the live demo link and the test
count on the day of publishing (both can change); decide the
contact method (none is stated anywhere in this repo — see
[docs/service-packages.md](service-packages.md) § Contact).

**Gig choice — the $150 LLM Feature Sprint.** The $300 AI Support
Chatbot MVP was not chosen for Fiverr: it is a 3–4 week
consultative build with deployment to a host the client owns and
a live-provider verification step that has to be negotiated
separately — a poor fit for a marketplace where buyers expect a
bounded, quick-turnaround gig and where long delivery times and
cancellations hurt the account. The $150 sprint is one feature,
1–2 weeks, a clear deliverable, and it matches what Fiverr buyers
actually search for ("add AI to my Laravel app"). The $300 MVP
stays on Upwork, where it already anchors proposal draft B in
[docs/upwork-day57.md](upwork-day57.md). The three tiers below
are the three service packages in
[docs/service-packages.md](service-packages.md), so the Fiverr
listing and the package doc never disagree on price or scope.

**LinkedIn angle — the build story, not a sales pitch.** "I built
this in 60 one-hour days on a $0 budget" is the honest hook: a
working product, a live demo, a public repo, and a test suite —
with the limits stated in the post itself. The audience is other
developers and the institute owners from
[docs/positioning.md](positioning.md); the post speaks to both
without inventing a customer.

---

## 1. Fiverr gig — LLM Feature Sprint

### Title (paste exactly — 59 characters, under Fiverr's 80-character limit)

```text
I will add an AI chatbot or RAG feature to your Laravel app
```

### Category and tags

- **Category:** Programming & Tech → AI Development → AI Chatbot
  (if Fiverr's exact category names differ at setup time, pick the
  closest AI-chatbot / Laravel category — do not force a category
  the gig does not fit)
- **Search tags (5):** `laravel ai`, `rag chatbot`, `ai chatbot`,
  `openai integration`, `document qa`
- **Do NOT add tags for:** WhatsApp, Python, LangChain, Pinecone,
  vector database, fine-tuning — none of those are demonstrated
  in this repo.

### Gig description (paste-ready)

```text
I add one AI feature to your existing Laravel app — a chat over your documents, a summarizer, or structured extraction — wired through a provider abstraction, with tests and a demo you can click.

What you get is the same work I already built and can show you running:

Live demo: https://ai-support.srv2057507.hstgr.cloud (sign in with demo@example.com / demo-password). Upload a PDF, watch it process, ask a question, and you get a streamed answer with [n] citations naming the document, chunk and score — or an honest "I don't know" when the documents don't contain the answer. A support bot that invents a fee or a policy is worse than no bot, so the don't-know path is a feature, not a failure.

What is actually in the build (public repo: https://github.com/muhammadasim09666-lgtm/ai-support-saas):
- Document pipeline: .txt / .md / .pdf upload with content-based validation, private per-organization storage, background processing with visible status, duplicate detection by content hash
- Grounded Q&A: chunking (1,000 chars / 200 overlap), embeddings, org-scoped retrieval (top-k 5), [n] citations with PDF page / Markdown section where available, exact don't-know text with zero sources
- Streaming chat (SSE) with a non-streaming fallback, conversation history, usage/cost dashboard
- Multi-tenant organizations with server-side isolation — cross-organization access returns 403, tested on every resource route
- 418 automated tests (2,770 assertions), including a 14-case RAG evaluation set
- Rate limits on login / ask / upload, provider failures mapped to plain user messages

I work in Laravel 13 + React / TypeScript / Inertia, and I match what your app already uses instead of forcing a rewrite.

Honest limits — read before you order:
- This is a self-initiated portfolio project, not client work. I have no reviews yet, which is why the price is a starting price.
- The demo runs on a deterministic mock provider (word-overlap retrieval, not semantic search). The Ollama/OpenAI wiring is built behind one provider interface and tested with HTTP mocks, but no live provider call has been verified against the app yet. The feature is demonstrated on the mock; live-provider quality is verified with you only after you enable your own provider.
- No website chat widget, no WhatsApp or email auto-reply, no live-data lookup (orders, bookings, accounts). The app answers from uploaded documents only, for your staff, inside the app.
- English documents only. No promise of perfect AI accuracy.
- You pay your own hosting and AI-provider usage (your OpenAI key or your Ollama host) — never included in the gig price.

What I need from you to start: access to the repository, the documents the feature works on (.txt / .md / .pdf, in English), and 5–10 real questions your users ask — those become the evaluation cases I run before handover.

I work part-time, about an hour a day, so delivery is measured in calendar days (see the packages). If you need a full-time developer this week, I am not the right seller — if you want one feature built carefully, with tests and a demo you can check at every step, order the Standard package.
```

### Packages (three tiers — the three service packages)

| | Basic — $80 | Standard — $150 | Premium — $300 |
|---|---|---|---|
| **Name on Fiverr** | RAG Audit & Fix | LLM Feature Sprint | AI Support Chatbot MVP |
| **What it is** | I review your existing RAG setup or chatbot and fix the grounding: citations that map to real chunks, a don't-know path that fires instead of hallucinating, plus a written report | I add **one** AI feature to your Laravel app — chat over your documents, a summarizer, or structured extraction — with tests and a clickable demo | I build the full working core of my repo against your documents: organizations + roles, document upload/processing, grounded Q&A with citations, streaming chat, usage/cost tracking, deployed to a host you own |
| **Deliverables** | Written audit report (issues, severity, what changed); grounding-path code fixes; before/after note per fix with the test that proves it; 30-minute walkthrough (live or recorded) | The feature in your app; provider wiring (mock for development, Ollama/OpenAI ready for your key/host); tests for happy path, don't-know path, and authorization; short README section; recorded or live demo against your documents | Running deployment on your host with your documents at `ready`; the repository with the full test suite passing; admin + staff accounts; 30-minute handover walkthrough; one-page operations note; the 14-case evaluation re-run against your documents, results written down |
| **Delivery time** | 3 days | 14 days | 28 days |
| **Revisions** | 1 revision round on the written report | 2 revision rounds within scope | 2 revision rounds within scope |
| **Client provides** | Repo read access; the documents the system answers from; 5–10 real questions it gets wrong today | Repo access + working local/staging setup; documents (.txt/.md/.pdf, English); your own OpenAI key or Ollama host if you want the live provider enabled | A host you own (VPS with Docker); 3–5 real documents up front; your own OpenAI key or Ollama host if you want live answers; one named decision-maker |
| **Not included** | Rebuild of retrieval/embedding layer, new provider integration, UI work, deployment, ongoing support | A second feature; widget, WhatsApp/email integration, live-database lookups, invitations, quota/billing, SSO; fine-tuning; production deployment (quoted separately) | Live-provider quality promise (verified as a separate step after the MVP runs); widget, WhatsApp/email auto-reply, ticketing, SLA, SSO, audit log; live-data integrations; invitations; ongoing hosting/maintenance |

**Why these delivery times:** Jackson works ~1 hr/day. The
service-packages doc gives 2–3 working days / 1–2 weeks / 3–4
weeks; Fiverr counts calendar days, so the gig states 3 / 14 /
28 days. Do not shorten them to look faster — a missed Fiverr
deadline costs more than a slow-looking one.

**Revisions note for all tiers:** scope changes (a second
feature, a new integration, a different provider, live-provider
verification) are quoted separately at $18/hr — say so in the
order message, not after the work starts.

### FAQ (add to the gig — 4 questions, all answered from the repo)

**Q: Can the chatbot answer questions about live data, like order
status or bookings?**
A: No. It answers only from documents you upload (.txt / .md /
.pdf). Anything needing a live database lookup — orders,
bookings, accounts — is out of scope, and I will tell you that
before you order rather than after.

**Q: Will it work on my website or WhatsApp?**
A: Not as built. There is no public chat widget and no WhatsApp
or email integration. Your staff use the app and copy answers
into the channel they already use. If you need a widget, that is
a separate quote, not part of these packages.

**Q: Is the AI accurate?**
A: It quotes the retrieved document chunk and cites it, or it
says "I don't know based on the available documents." when the
documents don't contain the answer. I run a written evaluation
set of your real questions before handover and show you the
results, including the ones it gets wrong. I do not promise
perfect accuracy, and the demo runs on a mock provider — live
Ollama/OpenAI quality is verified with you only after you enable
your own provider.

**Q: What do you need from me to start?**
A: Repository access, your documents in .txt / .md / .pdf
(English), and 5–10 real questions your users ask. For Premium,
a host you own (VPS with Docker) as well. You keep your own API
keys — I never ask for your production credentials.

### Gig image

Use the three landing-page screenshots in
`public/images/landing/` — `conversation.png` (chat with
citations), `documents.png` (document list with status), and
`usage.png` (usage/cost dashboard). They are in the local repo
only (commit `481fa8f`) — NOT on GitHub yet, because the Days
31–60 push has not happened; the GitHub tree link below 404s
until that push lands, so do not link it — upload the image files
directly to Fiverr instead:
https://github.com/muhammadasim09666-lgtm/ai-support-saas/tree/main/public/images/landing.
Do NOT use the `docs/demo/` screens for the gig image: they are
local-only and 404 on GitHub, and the Day 54 video is still a
draft — upload the image files directly to Fiverr instead.
**Caption the images honestly:** the demo data is a fictional
outdoor-gear shop (Northwind Outfitters), shown as a generic
proof — it is not a training institute's data.

### Requirements to set on the gig (Fiverr "buyer requirements")

1. Repository access (read access is enough to start) and a
   working local/staging setup — or a clear statement that there
   is none.
2. The documents the feature works on, in .txt / .md / .pdf, in
   English.
3. 5–10 real questions your users ask, with what the correct
   answer should be.
4. (Standard/Premium only) Your own OpenAI API key or Ollama
   host if you want the live provider enabled — otherwise the
   mock provider is used for development and the demo.
5. (Premium only) A host you own (VPS with Docker).

### What is still missing before this gig can go live

- [ ] **Fiverr account does not exist yet** — Jackson creates
  it; nothing in this doc creates or publishes anything.
- [ ] **Contact/availability:** set weekly availability honestly
  (~7 hrs/week) on the account; do not promise full-time.
- [ ] **Re-check the demo link and the test count** on the day of
  publishing — the gig description quotes 418 tests and the live
  demo URL; both must still be true then.
- [ ] **Do not publish the $300 Premium tier's deployment
  promise** until Jackson has decided he will deploy to a
  client's host — the deployment pattern is proven on his own
  VPS, but it is a commitment to a stranger's server.

---

## 2. LinkedIn project post draft

**Post from:** Jackson's own LinkedIn account (none of this is
posted by anyone else, and nothing is scheduled here).
**Attach:** the three landing-page screenshots in
`public/images/landing/` — `conversation.png`,
`documents.png`, `usage.png` — in that order. Upload the files
directly; do not link the `docs/demo/` folder (local-only, 404s).
**Links in the post:** live demo + public repo (both verified
below). **Do not attach** the Day 54 demo video — it is still a
draft, not approved for public use.

### Post text (paste-ready)

```text
I spent 60 days, one hour a day, building an AI support SaaS — and the most important feature in it is the one that says "I don't know."

The app: a business uploads its own documents (.txt / .md / .pdf) and staff ask questions in a chat thread. Every answer is grounded in those documents, with [n] citations naming the document, chunk and score — PDF page and Markdown section where available — or the app says "I don't know based on the available documents." with zero sources when the documents don't contain the answer.

Why that matters: a support bot that invents a fee, a start date or a refund rule is worse than a slow human reply. The don't-know path is the product.

What I built, in Laravel 13 + React 18 / TypeScript / Inertia 2:
• Multi-tenant organizations (owner / admin / member), server-side tenant isolation — cross-org access returns 403, probed by tests on every resource route
• Document pipeline: content-validated upload, private per-org storage, background processing with visible status, duplicate detection by content hash, failed-document retry
• RAG: chunking, embeddings, org-scoped top-k retrieval, SSE streaming chat with a non-streaming fallback, safe retry of a failed ask
• Usage dashboard: requests, tokens and estimated cost by day / model / provider — estimates always badged as estimates
• 418 automated tests (2,770 assertions), including a 14-case RAG evaluation set that records exactly where the mock provider falls short, instead of hiding it

Live demo (try it — demo@example.com / demo-password): https://ai-support.srv2057507.hstgr.cloud
Repo (public, case study in docs/case-study.md): https://github.com/muhammadasim09666-lgtm/ai-support-saas

Built for small training institutes and coaching academies, where staff retype the same admission, fee and schedule answers all day — the demo data is a fictional outdoor-gear shop, shown as a generic proof while the institute version is the target.

Honest about the limits, because a technical reader will find them anyway: this is a self-initiated portfolio project, no clients yet. The default provider is a deterministic mock (word-overlap retrieval, not semantic search); the Ollama/OpenAI wiring is built behind one interface and tested with HTTP mocks, but no live provider call has been verified against the app yet. No website widget, no WhatsApp integration, no live-data lookup — staff use the app and copy answers into the channel they already use.

Next: verifying a real provider live, then the first paid integration. If you run a training institute and your team retypes the same answers every admission cycle, I'd like to hear what your 10 most-asked questions are.

#Laravel #React #RAG #AI #OpenSource #PortfolioProject #PHP #TypeScript
```

### Why this angle and these claims

- **The hook is the don't-know path.** Every AI chatbot post
  claims accuracy; this one claims the opposite — that it
  refuses to guess — and that is the one claim nobody else is
  making, and the one the repo actually proves (14-case
  evaluation set, exact don't-know text, zero sources).
- **"60 days, one hour a day, $0 budget"** is the true build
  story (Days 1–30 + Days 31–60, both one-hour days, no paid
  services) and it is more credible than a "shipped in a
  weekend" story.
- **Every number is verifiable:** 418 tests / 2,770 assertions
  (suite re-run today — see Verification), live demo URL, public
  repo, case study in the repo. No metric is invented: no
  users, no revenue, no "X% faster", no testimonials.
- **The limits are in the post, not hidden.** A hiring manager
  or institute owner who clicks the repo will find the mock
  provider in the first minute — saying it first is the trust
  move, and it matches the Upwork profile overview in
  [docs/upwork-day57.md](upwork-day57.md).
- **The call to action asks for questions, not money.** "What
  are your 10 most-asked questions?" is the same ask as the
  service packages' evaluation step — it starts a real
  conversation and it is the input the next engagement needs.
- **Hashtags:** 8, all on-topic, no stuffing. No tag for
  WhatsApp, Python, LangChain, or vector databases — none are
  demonstrated.

### Post checklist (before Jackson posts)

- [ ] Re-check the demo link opens and the demo account signs
  in (the credentials are public in the post — the account owns
  fictional demo data only, which is the point, but confirm it
  still works that day).
- [ ] Re-check the test count in the post against the suite
  (418 at the time of writing).
- [ ] Upload the three screenshots from
  `public/images/landing/` directly to LinkedIn; check they
  render legibly at post size (they are 112 KB / 91 KB / 88 KB
  PNGs — if LinkedIn compresses them badly, re-export at
  higher resolution from the running app instead of
  screenshotting the screenshots).
- [ ] Decide whether to tag anyone — default is no one. Do not
  tag institute owners or prospects from the Day 59 list
  without their consent.

---

## Sources

- Target customer and exclusions:
  [docs/positioning.md](positioning.md)
- Packages, prices, timelines, revision policy:
  [docs/service-packages.md](service-packages.md)
- What was built, with evidence:
  [docs/case-study.md](case-study.md)
- Upwork profile + proposals (same rate, same limits):
  [docs/upwork-day57.md](upwork-day57.md)
- Demo data and recording script:
  [docs/demo-data.md](demo-data.md),
  [docs/demo-script.md](demo-script.md)
- Landing screenshots used here:
  `public/images/landing/conversation.png`,
  `public/images/landing/documents.png`,
  `public/images/landing/usage.png`
- Live demo: https://ai-support.srv2057507.hstgr.cloud
- Repo: https://github.com/muhammadasim09666-lgtm/ai-support-saas
- Plan: Days 31–60, Day 58 — one focused Fiverr gig and one
  LinkedIn project post, genuine screenshots, clear business
  outcomes, no keyword stuffing, no exaggerated claims, do not
  publish without approval.

---

*Written 2026-12-04 as the Day 58 deliverable. Drafts only —
nothing published, posted, or used to create any account. Prices
are test starting prices. Every capability claimed is
demonstrated in the repository on this date; if a capability
changes, this document must change with it.*
