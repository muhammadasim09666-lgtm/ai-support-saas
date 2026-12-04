# Demo data (Day 50)

A repeatable demo environment: one fictional organization with
documents, conversations, and usage, seeded in one command.

## Seed it

```bash
php artisan db:seed --class=DemoSeeder
```

Then sign in as:

- **Email:** `demo@example.com`
- **Password:** `demo-password`

This is a demo-only credential, public by design — the account
owns nothing but the synthetic demo organization. Change the
password (or delete the account) before showing the app to
anyone outside a demo, and never reuse it for a real account.

## What gets created

| Item | Detail |
|---|---|
| User | Demo User, `demo@example.com`, owner of the demo org only |
| Organization | **Northwind Outfitters (Demo)** — a fictional outdoor-gear shop. The company, its policies, and the questions are invented; nothing is real customer data |
| Documents (3) | Returns & Refunds Policy, Shipping Guide, Trailhead Backpack — Getting Started Guide (Markdown) |
| Conversations (3) | Returns & refunds, Shipping, Trailhead Backpack — 2 questions each, 6 answers total |
| Usage rows (9) | 3 `embedding` (one per processed document) + 6 `chat` (one per answer) |

The documents run through the **real** processing pipeline
(`ProcessDocument` job: extract → chunk → embed → `ready`), and
the conversations are answered by the **real** `RagService`, so
assistant messages carry genuine sources and each ask has its
matching usage row. Seeding fails loudly instead of producing a
broken demo: a document that does not reach `ready`, or a
question the RAG cannot ground, throws and the seed aborts.

**Question wording matters.** The mock retriever is word-overlap
with no stemming, so a question can ground on the wrong document
even when it reads fine to a human — the first draft asked "What
is the returns window for unused items?" and the top source came
back as the Trailhead Backpack guide (score 0.317 vs 0.251 for the
returns policy). Each seeded question was therefore picked by
measuring `RetrievalService` scores and keeping only wordings
with a clear margin (the returns question became "How many days
do I have to return an unused item?", 0.399 vs 0.119), and the
seeder asserts the top source is the intended document for every
question. If you change a demo question or document, re-measure
before trusting the demo — and remember this is a mock limit, not
evidence about a real provider.

## Labelling

Demo data is labelled in the UI wherever it appears:

- The organization is named **Northwind Outfitters (Demo)**.
- An amber **"Demo data"** banner shows on every authenticated
  page while the demo organization is current
  (`organization.is_demo` in the shared Inertia props, keyed on
  the demo slug — a real organization can never be flagged).

## Timestamps

Demo activity is staggered over the past 7 days — one document
+ conversation per day (6, 3, and 1 day ago, at 10:00/10:30) —
so the usage dashboard shows a realistic week instead of one
spike. The asks genuinely ran during seeding; only the
timestamps are placed on those days.

## Re-run / wipe

Re-running the seeder is safe: it wipes the previous demo data
first, so nothing is ever duplicated.

```bash
php artisan db:seed --class=DemoSeeder   # re-seed (wipes, then seeds)
php artisan demo:reset                   # wipe only (asks first)
php artisan demo:reset --force           # wipe only, no prompt
```

`demo:reset` deletes the demo organization (documents, chunks,
conversations, messages, usage rows, and memberships cascade
with it), the stored demo files, and the demo user — but only
when the demo user has no other organizations left. It keys
only on the demo org slug and demo email, so real data is never
touched.

## Rules

- **Opt-in only.** `DatabaseSeeder` never calls `DemoSeeder`,
  and no migration runs it. Fresh installs and tests are
  unaffected.
- **Mock provider only.** Seeding refuses to run unless
  `AI_PROVIDER=mock`. Demo data must be reproducible offline
  and must never trigger a real (possibly paid) provider call.
  The seeded answers are therefore mock answers — word-overlap
  quotes, not LLM reasoning (see `docs/day-31-audit.md`
  blocker 1). Do not present them as proof of model quality.
- **Never real data.** Only the fictional Northwind Outfitters
  content in `DemoSeeder` belongs here. Never seed customer
  documents, real names, or real emails.

## Still open

- The 9 `docs/demo/` screenshots/video are still local-only and
  the README links to them still 404 on GitHub — demo **hosting**
  is a separate, pending decision (Day 31 blocker 2, first Week 1
  job in `docs/NEXT-90-DAYS.md`). This seeder does not fix that;
  it only makes the running app demonstrable.
