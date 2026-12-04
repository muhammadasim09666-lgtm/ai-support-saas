# Service packages — AI Support SaaS (Day 56)

**Date:** 2026-12-04
**Status:** Drafts only. Nothing here has been sent, published, or
offered to any client. Prices are **test starting prices** for a
first paid engagement — proposed, not earned rates.
**Audience:** small private training institutes and coaching
academies (see [docs/positioning.md](positioning.md)) and, for
Package 2, any small business with an existing Laravel app.

## What these packages are — and are not

Each package sells work that is already demonstrated in this
repository — [docs/case-study.md](case-study.md) is the evidence —
not a promise about work that has never been done. The product
behind them is a multi-tenant Laravel + React app where staff
upload their own documents (`.txt` / `.md` up to 2 MB, `.pdf` up
to 10 MB) and ask questions grounded in those documents, with
`[n]` citations naming the document, chunk, and (where available)
PDF page or Markdown section, streaming chat, and a usage/cost
dashboard. Answers come only from the uploaded documents; when
the documents do not contain the answer, the app says
"I don't know based on the available documents." instead of
guessing.

**Read the honest limits before quoting any price** (full list in
[Honest limits that apply to every package](#honest-limits-that-apply-to-every-package)
below):

- The default AI provider in this repo is a deterministic
  **word-overlap mock, not semantic search and not reasoning**.
  It quotes the top retrieved chunk verbatim. **No real
  Ollama/OpenAI call has ever run against this app.** Nothing
  sold here may promise LLM answer quality until a real provider
  is verified live (the Week 2 job in
  [docs/NEXT-90-DAYS.md](NEXT-90-DAYS.md)). What is sold is
  retrieval plumbing, grounding, citations, and the don't-know
  path — all proven by the 14-case evaluation set in
  [docs/rag-evaluation.md](rag-evaluation.md) — plus the build
  work itself.
- **No customers, no revenue, no testimonials, no metrics.**
  These are first-client prices, set low on purpose to earn the
  first reviews.
- There is **no public website chatbot widget, no WhatsApp /
  email auto-reply, no live-data lookup, no invitations, and no
  quota system**. Customers never touch the app; staff do, and
  staff copy answers into the channel they already use.

## Price anchors

Prices are anchored to the dashboard track's Fiverr pricing
($80 / $150 / $300) and its $18/hr Upwork rate, as drafted in
[docs/NEXT-90-DAYS.md](NEXT-90-DAYS.md) § "Service packages".
**Hourly alternative for all three: $18/hr**, rising to $25/hr
after 2–3 completed reviews. Prices are in USD, fixed for the
stated scope; work outside the scope is quoted separately at
$18/hr. The client pays their own hosting and AI-provider usage
(their OpenAI account or their Ollama host) — those costs are
never included in the package price, and the usage dashboard in
the app exists precisely so the client can see them.

## How the three packages map to the Day 56 plan

The plan asked for three offers: (1) AI feature integration into
an existing Laravel app, (2) a Document Q&A / RAG MVP, and
(3) a small AI SaaS dashboard MVP. Offers 2 and 3 are one
package here, because the product that was built is both at
once: a document Q&A MVP **with** the SaaS dashboard (multi-tenant
organizations, roles, usage and cost tracking, onboarding) already
in it — selling them as two separate builds would invent a
distinction the repo does not have. The $80 entry offer is the
diagnostic version of the same work: an audit of an existing RAG
setup, with bounded fixes.

---

## Package 1 — RAG Audit & Fix — $80 (test starting price)

**One-line pitch:** I review your existing RAG setup (or
chatbot) and fix the grounding — citations that actually map to
source chunks, a don't-know path that fires instead of
hallucinating — and give you a short written report of what was
wrong and what changed.

### Scope

- Review of one existing retrieval-augmented setup: how
  documents are chunked and embedded, how retrieval is scored
  and ranked, how the prompt grounds the answer, and what
  happens when the documents do not contain the answer.
- A written findings report: each issue, its severity, and
  whether it was fixed in this engagement or is out of scope.
- Bounded fixes to the grounding layer only (see Deliverables):
  citation mapping, don't-know behavior, context construction.
- A repeat of the repo's 14-case evaluation approach against
  the client's own documents where they can be provided, so
  the before/after is checkable, not asserted.

### Deliverables

1. Written audit report (issues found, severity, what changed,
   what was deliberately left alone and why).
2. Code changes to the grounding path only — citations that map
   to real chunks, a don't-know path that fires with zero
   sources when nothing relevant is retrieved, retrieved text
   treated as data and never as instructions.
3. A short before/after note for each fixed issue, with the
   evaluation case or test that proves it.
4. A 30-minute walkthrough call (or recorded video if the
   client prefers) explaining the findings.

### Client responsibilities

- Read access to the repository (or the relevant part of it)
  and to the documents the system answers from.
- One named contact who can answer questions about how the
  system is supposed to behave.
- A list of 5–10 real questions the system gets wrong today,
  with what the correct answer should be — these become the
  evaluation cases.
- Timely feedback on the draft report (within 3 working days).

### Exclusions

- No rebuild of the retrieval or embedding layer, no new
  provider integration, no UI work, no deployment work.
- No fix for problems that turn out to be model quality rather
  than grounding (for example, a model that paraphrases badly
  or a retriever that cannot bridge a synonym gap — the
  report names these, it does not promise to cure them).
- No ongoing monitoring, no SLA, no support after handover
  except the one revision round below.
- No access to, or handling of, the client's production
  credentials — the client runs any command that needs a key.
- No guarantee of perfect accuracy: the report states the
  measured don't-know and citation behavior; it does not claim
  the system will never answer wrong.

### Estimated timeline

**2–3 working days** from access granted (review day 1, fixes
day 2, report + walkthrough day 3). Slips only if access or the
client's question list arrives late.

### Revision policy

One revision round on the written report (corrections,
clarifications, one re-run of the evaluation cases after the
client supplies better questions). Further work is a new
engagement at $18/hr.

### Test starting price

**$80 fixed.** Why $80: it is a one-day diagnostic with a
bounded deliverable — the same price as the dashboard track's
starter package.

---

## Package 2 — LLM Feature Sprint — $150 (test starting price)

**One-line pitch:** I add one AI feature to your existing
Laravel app — a chat over your documents, a summarizer, or
structured extraction — wired through a provider abstraction
(Ollama or OpenAI), with tests and a demo you can click.

### Scope

- **One** AI feature, chosen from the three the repo
  demonstrates:
  - **Chat over your documents** — upload, processing with
    visible status, grounded Q&A with `[n]` citations and a
    don't-know path (the core of this repo).
  - **Summarizer** — a document in, a structured summary out,
    with the source chunks named.
  - **Structured extraction** — defined fields pulled from
    documents into a table the client can review.
- Wired through a provider abstraction like the repo's
  `AiProvider` interface (mock / Ollama / OpenAI behind one
  interface, selected by configuration), so the feature is not
  welded to one vendor.
- Tests for the new feature (the repo's convention is
  PHPUnit, class-based, with a regression test for every
  fixed bug), and a demo the client can click through.

### Deliverables

1. The feature, implemented in the client's Laravel app
   (Laravel 12/13; React/Inertia frontend if the app already
   uses it, Blade otherwise — matching what is already there,
   not forcing a rewrite).
2. Provider wiring: mock provider for development with no key
   and no paid calls, plus Ollama or OpenAI configuration
   ready for the client to enable with their own key/host.
3. Tests covering the feature's happy path, the don't-know /
   empty-result path, and authorization (tenant scoping where
   the app is multi-tenant).
4. A short README section: how to run it, how to switch
   providers, what the limits are.
5. A recorded or live demo walkthrough of the feature against
   the client's own documents.

### Client responsibilities

- Access to the repository and a working local/staging setup
  (or a clear statement that there is none — in which case
  setup time is quoted separately).
- The documents the feature works on, in `.txt` / `.md` /
  `.pdf`, in English.
- Their own OpenAI API key or Ollama host if they want the
  live provider enabled; the mock provider is used for
  development and the demo unless they provide one.
- One named decision-maker and feedback within 3 working days
  of each demo.

### Exclusions

- Only one feature — a second feature is a second sprint.
- No public chatbot widget, no WhatsApp/email integration, no
  live-database lookups (orders, bookings, accounts), no
  invitations, no quota/billing system, no SSO.
- No fine-tuning, no training, no custom model work.
- No production deployment unless the client already has a
  host and a deploy path — deployment to a host the client
  owns is quoted separately (the repo's own deploy is a
  Docker container behind Traefik; see
  [docs/DEPLOYMENT.md](DEPLOYMENT.md) for what that involves).
- No non-English documents — behavior in other languages is
  unverified.
- No promise of perfect AI accuracy or of any particular
  answer quality from a live provider: the feature is
  demonstrated with the mock provider, and live-provider
  quality is verified with the client only after they enable
  their own provider.

### Estimated timeline

**1–2 weeks** from repository access (sprint days are the
1-hour/day pace of this portfolio build, so calendar time is
the honest unit). A chat-over-documents feature is the longer
end; a summarizer or extraction feature is the shorter end.

### Revision policy

Two revision rounds on the feature within the agreed scope
(behavior changes, wording, one re-run of the demo against
new documents). Scope changes — a second feature, a new
integration, a different provider — are quoted separately at
$18/hr.

### Test starting price

**$150 fixed.** Why $150: a one-feature build, the same price
as the dashboard track's mid-tier package.

---

## Package 3 — AI Support Chatbot MVP — $300 (test starting price)

**One-line pitch:** I build the working core of this repo
against your documents: multi-tenant organizations, document
upload and processing, grounded Q&A with citations, streaming
chat, and usage/cost tracking, deployed to a host you own.

This is the plan's offers 2 and 3 in one package — a Document
Q&A / RAG MVP **and** the small AI SaaS dashboard MVP — because
the repo delivers both together: the Q&A is the product, and
the dashboard (organizations, roles, onboarding, usage) is how
a small team runs it.

### Scope

- The full working core of this repository, adapted to the
  client's documents and branding:
  - **Organizations and roles** — owner / admin / member,
    session-based current organization, server-side tenant
    isolation (cross-organization access returns 403, proven
    by tests on every resource route).
  - **Documents** — upload (`.txt` / `.md` 2 MB, `.pdf`
    10 MB), content-validated, stored privately per
    organization, background processing with visible status
    (`pending → processing → ready / failed`), duplicate
    detection by content hash, failed-document retry.
  - **Chat** — conversation threads, grounded answers with
    `[n]` citations (document, chunk, score, PDF page /
    Markdown section where available), exact don't-know text
    with zero sources when nothing relevant exists, real SSE
    streaming with a non-streaming fallback, safe retry of a
    failed ask.
  - **History and usage** — conversation history with
    local-time timestamps, usage dashboard (requests, tokens,
    estimated cost by day / model / provider, estimates badged
    as estimates, never presented as exact), first-run
    onboarding checklist.
  - **Safety** — rate limits on login, registration, ask, and
    upload; provider failures mapped to plain user messages
    (including a distinct message for a busy provider);
    retrieved text treated as data, never instructions.
- Deployment to a host the client owns (a Docker container on
  their VPS, following the repo's own deploy pattern), with
  the deploy documented so the client can rebuild it.
- A demo the client can click, seeded with their own
  documents (not fictional demo data).

### Deliverables

1. A running deployment of the MVP on the client's host,
   with their documents uploaded and processing to `ready`.
2. The repository (a fork/adaptation of this repo, with the
   client's branding and documents), including the full test
   suite passing (418 tests at the time of writing — the
   suite is the acceptance check).
3. Admin and staff accounts set up; a 30-minute handover
   walkthrough (live or recorded) showing upload → ask →
   sources → usage.
4. A one-page operations note: how to add documents, how to
   add a staff member, how to read the usage page, what to do
   when a document fails, and what the provider costs are.
5. The evaluation set re-run against the client's documents
   (the 14-case approach from
   [docs/rag-evaluation.md](rag-evaluation.md)), with the
   results written down — including the cases where the mock
   provider falls short, so the client sees the gap before
   paying for a live provider.

### Client responsibilities

- A host they own (VPS or equivalent) with Docker, or a
  decision to use the host the repo already deploys to — the
  host and its cost are theirs, not included in the price.
- Their documents (`.txt` / `.md` / `.pdf`, English),
  provided up front; at least 3–5 real documents so the
  evaluation is meaningful.
- Their own OpenAI API key or Ollama host if they want live
  answers; the MVP ships with the mock provider and is
  demonstrated on it, and the live-provider verification is a
  separate, explicitly agreed step (see exclusions).
- One named owner/decision-maker, staff accounts named, and
  feedback within 3 working days of the demo.
- A named person who will own the app after handover (even if
  that person is the owner themselves).

### Exclusions

- **No live-provider quality promise.** The MVP is built and
  demonstrated with the mock provider. Verifying Ollama or
  OpenAI live against the client's documents — and re-running
  the evaluation set against it — is a separate step, quoted
  after the MVP is running, because no real provider call has
  ever been verified against this app.
- No public website chatbot widget, no WhatsApp/email
  auto-reply, no ticketing, no SLA, no SSO, no audit log.
- No live-data integrations (orders, bookings, accounts, CRM)
  — the app answers from uploaded documents only.
- No invitations (the mailer is log-only; there is no real
  mailbox), no quota/billing system, no public API.
- No non-English documents, no scanned-image PDFs (text
  extraction needs real text, not images of text).
- No ongoing hosting, maintenance, or support after handover
  — a separate monthly arrangement, quoted after the MVP is
  live and only if the client asks for it.
- No guarantee of perfect accuracy, and no claim about
  answer quality beyond what the evaluation run shows.
- Scaling: retrieval is a brute-force scan (measured ~0.92 s
  per ask at 2,500 chunks, ~4–5 s at ~12,500 chunks) and the
  deployment is a single container with SQLite. It is sized
  for a first small client — a handful of staff, tens to
  low-thousands of chunks — not for enterprise volume. The
  documented scaling path is Postgres + pgvector, which is
  future work, not part of this price.

### Estimated timeline

**3–4 weeks** from documents and host access (the repo itself
took 30 one-hour days to build the core and a second 30 days
to make it reliable and demonstrable; the MVP price buys the
adaptation and deployment of that proven core, not a rebuild
from zero). The schedule slips only if documents, host access,
or feedback arrive late.

### Revision policy

Two revision rounds within the agreed scope (branding, wording,
which documents are seeded, dashboard labels, one re-run of
the evaluation set against replacement documents). Anything
outside the scope — a new integration, a widget, a second
organization's data, live-provider verification — is quoted
separately at $18/hr.

### Test starting price

**$300 fixed.** Why $300: it is the full MVP, the same price
as the dashboard track's premium package — and the repo proves
it can be built.

---

## Honest limits that apply to every package

1. **Mock provider.** The default provider is a word-overlap
   mock, not semantic search and not reasoning. Four evaluation
   cases pin its concrete failures: no multi-fact synthesis,
   over-answering on similar wording, silent conflict
   resolution between contradictory documents, and a synonym
   gap (a paraphrased question can score 0.0). No package
   promises these away; Package 3's evaluation re-run exists
   to show the client exactly where they stand.
2. **No real provider verified.** Every live-provider test in
   the repo is `Http::fake`. Until Ollama or OpenAI is proven
   live, no package may be sold on LLM answer quality.
3. **Answers only from uploaded documents.** No live data, no
   web search, no training-data answers. Out-of-scope questions
   get the don't-know text.
4. **Staff-facing only.** No widget, no WhatsApp, no public
   API. The client copies answers into their own channel.
5. **English only.** Nothing is tested in any other language.
6. **No invented proof.** No customers, no revenue, no
   testimonials, no metrics, no logos. The proof offered is
   the public repository, the live demo, and the demo video —
   all of which state their own limits.
7. **Costs are estimates.** Provider costs shown in the app
   come from a pricing snapshot dated 2026-12-03; estimated
   rows are badged as estimates. The client pays their own
   provider and hosting bills.
8. **Prices are starting prices.** They are set low to earn
   the first 2–3 reviews, after which the hourly rate rises
   from $18 to $25 and package prices are re-set from what was
   actually earned.

## What happens after a package is bought

1. The client confirms the package and the scope in writing
   (the sections above are the scope — nothing is added by
   conversation afterwards without a new quote).
2. Access and documents arrive (repository, host, documents,
   one decision-maker).
3. Work proceeds in the open: the client can see the
   repository, the test suite, and the demo at every step.
4. Handover is the deliverables above plus the walkthrough;
   the client owns the code and the deployment.

## Contact

No contact method is stated in this repository yet — the
landing page carries the same placeholder ("contact method to
be set by the owner"). Jackson chooses it (email / Upwork
profile link); nothing is invented here. Do not use these
packages in any listing, proposal, or message until the
contact method is set and Jackson has approved the package
being offered.

## Sources

- Positioning and target customer:
  [docs/positioning.md](positioning.md)
- What the product does, with evidence:
  [docs/case-study.md](case-study.md)
- Evaluation set and mock limits:
  [docs/rag-evaluation.md](rag-evaluation.md)
- Performance measurements:
  [docs/performance.md](performance.md)
- Security posture: [docs/security-review.md](security-review.md)
- Deployment pattern: [docs/DEPLOYMENT.md](DEPLOYMENT.md)
- Original price drafts:
  [docs/NEXT-90-DAYS.md](NEXT-90-DAYS.md) § "Service packages"
- Plan: Days 31–60, Day 56 — three scoped offers, no promise
  of perfect AI accuracy or unlimited work.

---

*Written 2026-12-04 as the Day 56 deliverable. Prices are test
starting prices, not earned rates. Every capability claimed here
is demonstrated in the repository on this date; if a capability
changes, this document must change with it.*
