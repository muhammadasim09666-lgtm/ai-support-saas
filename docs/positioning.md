# Positioning — AI Support SaaS (Day 52)

**Decision date:** 2026-12-04
**Status:** Positioning decision for the portfolio, landing page
(Day 53), demo (Day 54), and outreach drafts (Days 57–59).
Nothing in this document is a claim about real customers,
revenue, or market size — there are none yet.

## The decision

**Target customer: small private training institutes and coaching
academies** — independent providers of short courses (IT skills,
language, test preparation, vocational skills) whose staff answer
the same admission, fee, schedule, and policy questions from
prospective students, mostly over WhatsApp and email.

The person we speak to is the **institute owner or admissions
lead** — usually the person who currently answers those questions
themselves, or who supervises the one or two staff who do.

### The profile, precisely

- **Size:** a handful of staff; often a single person handles
  enquiries alongside teaching or admin work. They cannot afford
  a dedicated support hire, let alone a support team.
- **Documents already exist:** a prospectus or course catalogue,
  a fee structure, batch timetables, admission requirements, an
  exam or refund policy — almost always as PDFs or Word files
  the institute already hands to students.
- **Questions repeat:** every admission cycle the same questions
  arrive — "What are the fees?", "When does the next batch
  start?", "What documents do I need for admission?", "Is there
  a discount?", "What is the refund policy?". The answers are
  factual lookups from the institute's own documents, not
  judgement calls and not live data.
- **Channel is already WhatsApp/email:** enquiries arrive on the
  owner's phone. There is no helpdesk, no ticketing system, and
  no website chat to integrate with — and none is needed for
  this product to help, because the staff member reads the
  answer in the app and replies in the channel they already use.
- **No technical staff:** the buyer cannot build this
  themselves and will not self-host a RAG pipeline. They need
  something they can log into, upload documents to, and ask
  questions of.

## Their problem

The owner (or one admissions person) retypes the same answers
all day, every admission cycle. While they are answering
WhatsApp, nobody is teaching, enrolling, or running the
institute. When they are busy, replies are slow and prospective
students go elsewhere. When a second staff member helps, answers
drift — different fee figures, an outdated batch date, a refund
rule quoted from memory instead of the policy. The knowledge
lives in the owner's head and in scattered PDFs, not in one
place the whole team can ask.

## Current workaround

- Retyping the same answers in WhatsApp, or forwarding old
  messages and hoping the details are still current.
- A pinned message, a saved reply, or a printed fee sheet that
  goes stale the moment a batch date or fee changes.
- The owner as the bottleneck: every uncertain question waits
  for them.
- A generic chatbot is not the alternative — the institute has
  tried or considered none, because a bot that invents a fee or
  a start date is worse than a slow human reply.

## Product outcome

One place the institute's documents live, that any staff member
can ask — and get an answer quoted from the document, with the
source named, or an honest "I don't know" when the documents do
not contain it.

- A new enquiry is answered in under a minute: staff ask the
  app, copy the cited answer into WhatsApp.
- Answers stop drifting: everyone quotes the same uploaded
  policy, not memory.
- The owner stops being the bottleneck for factual questions;
  only judgement questions reach them.
- A new staff member is useful on day one: they ask the app
  instead of shadowing the owner for a week.
- The owner can see what is being asked and what it costs on
  the usage page — which questions repeat, and how much AI use
  the institute is running.

## Included features (as built — nothing promised beyond this)

| Need | Feature in the app | Evidence |
|---|---|---|
| Upload the institute's own documents | `.txt` / `.md` / `.pdf` upload, content-validated, stored privately per organization, background processing with visible status (`pending → processing → ready / failed`) | `docs/FEATURES.md` §2, `docs/mvp-user-journey.md` |
| Ask and get a grounded answer | Chat thread, retrieval over the org's ready documents only, `[n]` citations naming document, chunk and score; exact don't-know text with zero sources when nothing relevant exists | `docs/FEATURES.md` §3, `docs/RAG.md`, `docs/rag-evaluation.md` |
| See the source, not just the answer | Sources persist with each assistant message and render in the chat UI, including PDF page and Markdown section where available | Day 35, `docs/rag-evaluation.md` |
| Keep each institute's data separate | Multi-tenant organizations, owner/admin/member roles, org-scoped queries and policies; cross-org access returns 403, probed by tests on every resource route | `docs/FEATURES.md` §1, Day 33 |
| Know what it costs | Usage dashboard: requests, tokens, estimated cost, by day/model/provider, with estimated rows badged as estimates, never presented as exact | `docs/USAGE.md`, Day 42 |
| Recover from a bad upload | Duplicate detection by content hash; failed documents show a human-readable reason and can be retried | Day 34 |
| Answers that stream | Real SSE streaming chat, with a one-time fallback to the non-streaming endpoint if the stream fails before any delta | `docs/FEATURES.md` §3 |

## Deliberate exclusions — and why

| Excluded | Why |
|---|---|
| **Small e-commerce support teams** | Their most common question — "where is my order?" — needs live order data. This app answers from static documents only; it has no order lookup, no Shopify integration, no API. Policy questions are only part of an e-commerce team's load. (The Day 50 demo org is a fictional outdoor-gear shop, but the demo proves policy Q&A, not order tracking — see Open follow-ups.) |
| **Small software agencies** | Their support questions are usually debugging and technical judgement, not document lookups, and the repeated factual volume is lower. They also tend to have technical staff who could build this themselves. |
| **Professional service firms (accounting, legal, consulting)** | Answers there carry professional liability and often need judgement, not lookup; a wrong cited answer is high-stakes. Confidentiality expectations are also higher than this MVP's SQLite + single-server deployment warrants. |
| **Larger support teams / enterprises** | They need ticketing, SLAs, SSO, audit logs, analytics, and integrations this app does not have — and retrieval is a brute-force PHP scan, fine to low-thousands of chunks, not enterprise scale. |
| **Businesses whose answers live in live systems** (clinics with bookings, restaurants, logistics, any "check my account" flow) | The product answers from uploaded documents only. Anything needing a live database lookup is out of scope for this MVP. |
| **A public customer-facing website chatbot** | No chat widget, embed code, or public API exists. Customers never touch this app; staff do. Any positioning that promises "a chatbot on your website" would be false. |
| **WhatsApp / email auto-reply** | No WhatsApp, email, or ticketing integration exists. Staff copy answers into the channel themselves. Automation of the reply step is future work, not a current feature. |
| **Non-English documents** | Nothing in the app is tested in any language other than English. The mock retriever is word-overlap; behaviour in other languages is unverified and must not be claimed. |
| **"AI that reasons / understands your business"** | The default provider is a deterministic word-overlap mock, not semantic search and not reasoning. No real provider call (Ollama or OpenAI) has ever run against this app. Until the Week 2 Ollama verification happens, every demo shows retrieval + quoting, not language-model reasoning — and nothing may be sold on the strength of the mock. |

## Why this segment wins over the alternatives

Training institutes are the only candidate where **almost every
repeated question is a factual lookup from a static document the
institute already has**, where **no integration is needed to
deliver value** (copy-paste into WhatsApp is already the
workflow), and where **the buyer is small enough to have no
alternative** (no support hire, no helpdesk, no technical staff)
but reachable enough to talk to (one owner makes the decision).
E-commerce fails on live-data questions; agencies fail on
question volume and type; professional firms fail on liability;
enterprises fail on missing features. The institute's problem is
exactly the shape of what is built.

## Honest status — read before using this positioning anywhere

- **No customers, no revenue, no testimonials, no metrics.**
  This is a portfolio positioning decision, not a market claim.
- **The product is an MVP, not a production service.** The
  default AI provider is a mock; a real provider has never been
  verified live (Day 31 audit, blocker 1). The landing page and
  outreach must present the *demonstrated* product and the
  *service* (building this for a client), and must not promise
  production LLM quality until a real provider is proven.
- **Pricing snapshot dated 2026-12-03** in `config/ai.php`;
  costs shown in the app are estimates from that snapshot.
- **Deployment is a single VPS container with SQLite** — fine
  for a demo and for a first small client, not an enterprise
  claim.

## How the Day 53 landing page will use this

- **Headline** speaks to the institute owner, not to
  "businesses": the institute's answers, from its own
  documents — e.g. "Stop retyping the same answers. Ask your
  institute's documents instead." (Final wording is Day 53's
  job; the promise must stay inside what the app does.)
- **Problem** in their words: same questions every admission
  cycle, owner as bottleneck, answers drifting between staff.
- **Three benefits**, each tied to a built feature: (1) answers
  quoted from your own documents, with sources; (2) an honest
  "I don't know" instead of an invented fee or date;
  (3) usage and cost visible per organization.
- **Demo CTA** points at the live VPS deploy and the demo
  account — with the demo's limits stated, not hidden.
- **Contact method:** decided Day 53 — no contact method is
  stated anywhere in the repo, so the page carries an explicit
  "contact method to be set by the owner" placeholder. Jackson
  chooses it (email / Upwork profile link); nothing invented.
- **Honest limitations stated on the page:** no website widget,
  no WhatsApp auto-reply, answers only from uploaded
  documents, AI provider not yet live-verified. No invented
  testimonials, logos, metrics, or integrations.

## Open follow-ups

- **Demo/org mismatch — DECIDED Day 53:** the demo seeder stays
  Northwind Outfitters (a fictional outdoor-gear shop). The
  landing page presents it explicitly as a generic proof — the
  screenshots section and demo CTA both say the demo is a shop,
  not an institute — rather than quietly showing a shop demo to
  an institute as if it were their use case. Re-skinning the
  seeder would have been dishonest in the other direction while
  the live demo the CTA points to is still Northwind: it would
  need a re-seed of the live VPS demo, which is a separate,
  approved step. If that re-skin happens (Day 54 prep), update
  the landing screenshots and captions at the same time.
- **Contact method — DECIDED Day 53:** none is stated anywhere
  in the repo (no email, no live Upwork profile yet), so the
  landing page carries an explicit placeholder — "Contact method
  to be set by the owner" — instead of an invented address or
  link. Jackson chooses it; the placeholder is replaced then,
  not before.
- **Day 57–59 outreach** should target institute owners /
  admissions leads specifically, and the two proposal drafts
  should be written for a training institute's documents, not
  a generic "small business".
- **Revisit after the real-provider verification** (Week 2 of
  `docs/NEXT-90-DAYS.md`): once Ollama or OpenAI is proven
  live, the "no reasoning yet" exclusion lifts and the
  positioning can promise grounded LLM answers — update this
  document and the landing page at that point, with the date
  and the measured results.
