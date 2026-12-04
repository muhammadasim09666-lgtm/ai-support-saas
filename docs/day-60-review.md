# Day 60 — Sprint review and Days 61–90 plan (2026-12-04)

**Sprint:** Days 31–60 of the AI Support SaaS plan (second 30-day
sprint: "Production, Portfolio & First Clients"). Project:
`~/workspace/ai-support-saas`, branch `main`, local HEAD `efcb390`
(Day 59). This review was written after re-running the suite and
re-checking the portfolio docs, the job links, and the GitHub
snapshot state — not from memory.

## Verdict

**The product is done enough. The proof is not public yet, and no
client has been approached.**

Thirty days ago the audit (Day 31) named three blockers: no real AI
provider ever verified, demo proof invisible on GitHub with no demo
seeder, and no first-run onboarding. Two of the three are closed:
onboarding exists and works, the demo seeder exists and the demo
video is recorded. The third — a real provider call — is still
open, exactly as it was on Day 31, and it is still the single most
important gap: everything the portfolio shows is retrieval +
quoting, not language-model reasoning.

The sprint did what the plan asked everywhere else. The suite grew
from 291 to **418 tests (2,770 assertions)** with zero regressions
at the Day 51 gate and again today. Two security reviews found one
medium and one low issue; both are fixed. The positioning is
narrow and honest, the packages are priced, the Upwork/Fiverr/
LinkedIn drafts are written, ten prospects are researched, and two
outreach drafts are ready. **Nothing has been sent, applied to,
published, or contacted.** There are no accounts (no Upwork, no
Fiverr), no replies, no clients, no revenue. That is the correct
state for drafts — and it is also why the next 30 days must be
about going live, not about more product work.

**Days 61–90 focus (chosen): win the first paid integration
project.** The product is a green release candidate; the binding
constraints are now (1) no real provider proof, (2) proof that is
invisible on GitHub, and (3) no live presence anywhere a client
could find it. So Week 1 proves the provider and publishes the
proof, Week 2 puts the profiles live and applies, Weeks 3–4 remove
the blockers a first client would actually hit and run the
pipeline with discipline. The alternative focuses were rejected on
evidence: "finish product reliability" would polish a product
nobody has tried to buy; "pilot with one business" cannot start
before the provider is proven and the outreach is sent; "refine
positioning from feedback" has no feedback yet because nothing
has been sent. The plan is in §11.

## 1. What Days 31–60 delivered

31 commits on top of the Day 30 state (`3794428`): 29 day commits
(Days 31–59) plus two documentation fixes (`ef78f21` migration
count 17→16 and README test count 330→418; `fb837a7` PHP wipe
count corrected to 10). Every commit was verified in its own day
before the next started.

| Day | Delivered | Tests after |
|---|---|---|
| 31 | Repository audit — `docs/day-31-audit.md` (407 lines), three top blockers named | 291 (1,848) |
| 32 | MVP journey — `docs/mvp-user-journey.md`; removed dead Breeze components `NavLink.tsx`, `ResponsiveNavLink.tsx` | 291 |
| 33 | Tenant isolation — `CrossTenantAccessTest` (5 tests); no hole found | 296 (1,918) |
| 34 | Document lifecycle — SHA-256 duplicate detection + failed-document retry | 308 (1,981) |
| 35 | RAG source references — PDF page numbers + Markdown section headings in citations | 316 (2,047) |
| 36 | RAG evaluation set — 14 synthetic cases, `docs/rag-evaluation.md`; 4 marked mock limits | 330 (2,116) |
| 37 | Week 1 quality gate — ESLint `--fix` cleared 151 prettier errors; `REVIEW.md` stale deploy claims fixed | 330 |
| 38 | First-run onboarding — server-computed stage + `GettingStarted` checklist | 336 (2,242) |
| 39 | UI states — safe chat retry (never duplicates the question); document Retry/Delete actions | 343 (2,274) |
| 40 | Conversation history — "Untitled conversation" bug fixed; local-time timestamps; latest-100 cap | 349 (2,341) |
| 41 | Knowledge-base management — `/knowledge-base` 301-redirects to `/documents`; orphan-safe delete | 355 (2,387) |
| 42 | Usage and quota view — estimated requests, approximate cost (`~$`, 2 sig figs), period-aware empty state | 362 (2,452) |
| 43 | Organization settings — rename + member role changes; invitations NOT built (mailer is log-only) | 377 (2,514) |
| 44 | First-time-user test — real headless-Chrome walkthrough; fixed blank dashboard (wrong Ziggy route name), live-refresh documents list, local-time upload dates | 378 (2,516) |
| 45 | Security review — `docs/security-review.md`; no high-risk issue; M-1 (medium) + L-1 (low) found | 379 (2,528) |
| 46 | Rate limiting — **M-1 fixed**: login throttle key is the email alone; new register + password-reset limiters | 385 (2,573) |
| 47 | AI failure handling — provider HTTP 429 gets its own exception + user message; 17 new tests | 402 (2,626) |
| 48 | Performance review — batched embeddings (23 calls → 1), one write per chunk (930 → 465), lean retrieval scan (1.41 s → 0.92 s at 2,500 chunks) | 410 (2,654) |
| 49 | Accessibility + responsive review — skip link, focus rings, drawer focus, Escape closes menu, contrast fix (5.10:1), 0 page errors at 390 px | 410 |
| 50 | Synthetic demo data — `DemoSeeder` (Northwind Outfitters, 3 docs, 3 conversations, 9 usage rows), demo banner, `demo:reset` | 418 (2,770) |
| 51 | Release-candidate quality gate — **GREEN**: suite, tsc, eslint, build, clean-DB migrations, full browser journey | 418 |
| 52 | Positioning — target customer: small private training institutes and coaching academies | 418 |
| 53 | Landing page draft — institute-owner headline, 3 benefits, genuine screenshots, demo CTA, honest limits; **L-1 fixed** (version disclosure removed) | 418 |
| 54 | Product demo — video `docs/demo/product-walkthrough.mp4`, 2:00, 1280×720, silent with captions (**DRAFT**, unapproved) + recording script | 418 |
| 55 | Technical case study — `docs/case-study.md`, portfolio-ready, 10 honest limitations up front | 418 |
| 56 | Service packages — `$80 / $150 / $300` test starting prices, scope/deliverables/exclusions/timeline/revisions | 418 |
| 57 | Upwork profile + proposals — profile draft, 5 jobs found live, 2 tailored proposal drafts (**drafts only**) | 418 |
| 58 | Fiverr gig + LinkedIn post — $150 LLM Feature Sprint gig draft, build-story post draft (**drafts only**) | 418 |
| 59 | Prospect research — 10 qualified institutes (8 Lahore, 2 Karachi) + 2 outreach drafts (**drafts only**) | 418 |
| 60 | This review + Days 61–90 plan | 418 (re-run today) |

Net: **+127 tests, +922 assertions** over the sprint. Stack
unchanged and deliberately so: Laravel 13.45.0, PHP 8.3.6, React
18.3.1 (not 19), Inertia 2 (not 3), Tailwind 3.4.19 (not 4), no
shadcn/ui, SQLite + database queue. Routes grew 38 → 42 (the four
new resource routes: document retry, chat retry, org rename,
member role change). Migrations 15 → 16.

## 2. Definition of Done — scored against the plan

Every item from the plan's Day 60 checklist, verified today:

| Item | Status | Evidence |
|---|---|---|
| Actual Day 1–30 progress audited | ✅ Done | `docs/day-31-audit.md` |
| One coherent end-to-end product journey | ✅ Done | `docs/mvp-user-journey.md`; walked in a real browser Days 44 and 51 |
| Tenant-isolation tests | ✅ Done | Day 33 + Day 45 every-route extension; 403 on every resource route |
| Secure document processing with visible status | ✅ Done | MIME validation, private storage, queue, retry, duplicate hash |
| RAG answers with genuine source references | ✅ Done | Citations with document/chunk/score + PDF page / Markdown section |
| Clear no-answer behavior | ✅ Done | Exact don't-know text, zero sources, tested (EVAL-04, EVAL-10) |
| Conversation history | ✅ Done | Titles, local time, latest-100 cap, org ownership re-verified |
| Honest AI usage display | ✅ Done | Reported vs estimated distinguished; costs approximate, never exact |
| Useful loading, empty and error states | ✅ Done | Days 38–40; safe retry; period-aware empty states |
| Basic rate limits and security review | ✅ Done | Days 45–47; M-1 and L-1 fixed (see §3) |
| Synthetic demo data | ✅ Done | `DemoSeeder`, Day 50; banner; refuses unless `AI_PROVIDER=mock` |
| Relevant automated checks passing | ✅ Done | **418 passed (2,770 assertions)** — re-run 2026-12-04, 17.3 s |
| Updated README/setup instructions | ✅ Done, with one known break | README is current (418 tests, live URL); its `docs/demo/` links 404 on GitHub (see §5) |
| Landing page draft | ✅ Done | `Welcome.tsx` — headline, problem, 3 benefits, screenshots, demo CTA, limits, contact placeholder |
| Demo video or script | ✅ Done (draft) | `docs/demo/product-walkthrough.mp4` (2:00) + `docs/demo-script.md`; silent, unapproved |
| Technical case study | ✅ Done | `docs/case-study.md`; two factual errors found by this review and fixed (see §6) |
| Three scoped service packages | ✅ Done | `docs/service-packages.md` — $80 / $150 / $300 |
| Upwork profile/proposal drafts | ✅ Done (drafts only) | `docs/upwork-day57.md`; 1 false claim found by this review and fixed (see §6) |
| Fiverr gig draft | ✅ Done (draft only) | `docs/fiverr-linkedin-day58.md`; 1 false claim found by this review and fixed (see §6) |
| LinkedIn post draft | ✅ Done (draft only) | Same doc; post text verified claim-by-claim in §6 |
| Ten qualified prospects | ✅ Done (drafts only) | `docs/prospects-day59.md` — 10 institutes + 4 alternates |
| Day-60 review and Days 61–90 plan | ✅ Done | This document |

**The sprint's Definition of Done is met in full.** The gaps that
remain are not in this checklist — they are in what the checklist
never required: a real provider call, a public repo, and a first
client. Those are the Days 61–90 job.

## 3. Security state

Audited twice (Day 24, `docs/SECURITY.md`; Day 45,
`docs/security-review.md`), with the Day 24 fixes re-verified
still holding on Day 45. **No high-risk issue was found in either
review.**

- **M-1 (medium, found Day 45, fixed Day 46):** login throttle
  key was `email|ip()` and `trustProxies('*')` let a spoofed
  `X-Forwarded-For` header change `request()->ip()` — proven
  empirically with a throwaway test (spoofed `203.0.113.99`
  returned as the client IP). Fixed by keying the login throttle
  on the email alone; regression test
  `test_login_throttle_survives_rotating_x_forwarded_for` was
  verified to fail on the old key and pass on the new. Accepted
  trade-off, documented in the code: a known email's 5/min
  budget can be burned by an attacker (a 1-minute login denial).
  Register + password-reset limiters added the same day (5/min
  per email + 10/min per IP).
- **L-1 (low, found Day 45, fixed Day 53):** the public landing
  footer disclosed "Built with Laravel v13.45.0 (PHP v8.3.37)".
  Verified fixed today: no `laravelVersion` / `phpVersion`
  reference remains in `Welcome.tsx` or `WelcomeController.php`.
- **Still holding (re-checked Day 45):** local disk
  `serve: false`, no route serves a stored file, no
  `public/storage` symlink; `SYSTEM_PROMPT` data-not-instructions
  rule; zero `dangerouslySetInnerHTML` / `innerHTML` in
  `resources/js/`; no client-supplied `organization_id` read
  anywhere; hostile-field probes on upload, conversation, ask,
  profile, org create and org rename; secrets only from env, never
  in Inertia props or logs; generic 500s even with `APP_DEBUG` on.
- **Carried residuals (unchanged, honest):** the mock quotes the
  top chunk verbatim, so injected words can appear inside a cited
  quote — the system-prompt rule binds a real provider, and
  injection must be re-tested against that provider (Day 47
  asserts the prompt rule on actual outbound requests; EVAL-07 /
  EVAL-08 pin the mock's behavior). Upstream error bodies are
  logged truncated to 300 chars. No queue supervisor — a dead
  worker stalls processing. Any authenticated user can create
  organizations (by design). No org-deletion UI. Invitations not
  built (mailer is log-only).

## 4. Demo quality

The demo works and is honest about what it is — and it has one
real mismatch, decided deliberately and stated on the page.

- **Seeder (Day 50):** `DemoSeeder` creates fictional org
  **Northwind Outfitters (Demo)** with 3 documents run through
  the real pipeline, 3 conversations (6 questions) answered by
  the real `RagService` with genuine sources, and 9 usage rows,
  timestamps staggered over 7 days. It asserts the top source is
  the intended document for every question and aborts loudly if a
  document never reaches `ready`. An amber "Demo data" banner
  shows on every authenticated page. It refuses to run unless
  `AI_PROVIDER=mock`, so it can never trigger a real (possibly
  paid) provider call. Demo account: `demo@example.com` /
  `demo-password`, owns fictional data only.
- **Video (Day 54):** `docs/demo/product-walkthrough.mp4`, 2:00,
  1280×720, 1.9 MB, silent with burned-in captions — a real
  walkthrough in headless Chrome against a scratch copy (landing
  → sign in → upload "Warranty & Repairs Policy" → Ready → streamed
  answer with a `[1]` citation → history → usage). **Draft:**
  no voiceover, one caption briefly overlaps the chat composer
  (1:03–1:20), Jackson has not approved it for public use. Do not
  attach it to a profile until he does.
- **Landing page (Day 53):** headline "Stop retyping the same
  answers. Ask your institute's documents instead.", problem in
  the institute owner's words, three benefits tied to built
  features, three genuine screenshots, demo CTA to the live VPS
  with the demo credentials printed, honest limitations on the
  page (no widget, no WhatsApp auto-reply, demo runs on a
  word-matching demonstration, not a live provider), and an
  explicit "Contact method to be set by the owner" placeholder —
  no contact method invented. Verified today: the headline, demo
  CTA, limitations, and placeholder are all present in
  `Welcome.tsx`.
- **The mismatch:** the product is positioned for training
  institutes, but the demo is an outdoor-gear shop. Decided Day
  53 and stated on the landing page: the demo is presented
  explicitly as a generic proof, not as an institute's data.
  Re-skinning the seeder to an institute while the live VPS demo
  is still Northwind would show a different demo from the one a
  viewer can actually open. The fix is a real job for Days 61–90
  (Day 75): re-skin the seeder **and** re-seed the live VPS demo
  together, then update the landing screenshots and captions at
  the same time.
- **Live deployment:** https://ai-support.srv2057507.hstgr.cloud
  has been live since 2026-12-03 ~21:52 PKT in its own Docker
  container on Jackson's Hostinger VPS (127.0.0.1:8081:80, named
  volumes, Traefik + Let's Encrypt, `.env` mounted read-only).
  **Not re-verified during Days 31–60.** Last verified live
  2026-12-03 22:03 PKT (homepage renders, `/login` 200, valid
  TLS) after a transient network-path timeout that evening was
  proven not to be a server problem. The Day 67 / Day 89 gates
  in the next sprint must smoke-check it again — the demo is the
  thing every proposal and post links to, and nobody has checked
  it in a day.

## 5. Demo hosting — the proof is still invisible on GitHub

This was Day 31 blocker #2. It is **still open**, and this review
found it is worse than the Day 31 wording suggested.

- `docs/demo/` holds **10 files** locally (8 PNGs + `demo.mp4` +
  `product-walkthrough.mp4`), all tracked in local git — but
  **none of them are on GitHub**. The GitHub snapshot
  (`cc3b0639d434fd01141042e17e88f5dbb7b8b9d7`, 263 files) contains
  zero `docs/demo/` files, so the README links
  (`docs/demo/demo.mp4`, `docs/demo/`) **404 on GitHub today**.
- The same applies to the three landing-page screenshots
  (`public/images/landing/conversation.png`, `documents.png`,
  `usage.png`): they were committed locally on Day 53
  (`481fa8f`) and are **not on GitHub either**. The snapshot
  contains no `public/images/landing/` files at all. Any doc or
  link that treats them as public is wrong until the push
  happens (see §6 — two such claims were found and fixed today).
- Consequence: a hiring manager or client who clicks through
  from the public repo today sees the case study and the
  architecture diagram, but no screenshot and no video of the
  running product. The README's demo section is a dead link.
- The fix is Days 64–65 of the next sprint: push first (the
  landing images are ordinary PNGs and go with the push), then
  decide the video's home — the 1.9 MB walkthrough is the only
  file that needs a hosting decision, because the screenshots
  can simply be uploaded directly to Upwork/Fiverr/LinkedIn
  where they are used.

## 6. Portfolio accuracy — what was checked, and two errors found

Every number and claim in the portfolio docs was checked against
the repo today. The test count is right everywhere it appears:
**418 tests (2,770 assertions)**, re-run 2026-12-04, and the
README, case study, Upwork profile, Fiverr gig, and LinkedIn post
all quote it correctly. The stack versions are right (Laravel
13.45.0, PHP 8.3.6, React 18.3.1, Inertia 2, Tailwind 3.4.19).
The prices agree across all three docs ($80 / $150 / $300; $18/hr
→ $25 after 2–3 reviews). No customer, revenue, testimonial, or
metric is claimed anywhere — correctly, because there are none.
The limits (mock provider, no widget, no WhatsApp, no live-data
lookup, English only, no accuracy promise) are stated in the
profile, the gig, the post, and both outreach drafts.

**Two factual errors were found by this review, in docs written
Days 57–58, and fixed today** (see "Files changed" — the fixes
are doc-only, one line each, and are flagged here so the change
is visible):

1. `docs/upwork-day57.md` said the landing screenshots in
   `public/images/landing/` were "(already public on GitHub)".
   **False.** They are in local commit `481fa8f`, unpushed; the
   GitHub snapshot has no such files. Fixed to say they are
   local-only until the push, and to upload the files directly.
2. `docs/fiverr-linkedin-day58.md` said the same three screenshots
   are "already public on GitHub" at a `tree/main/public/images/
   landing` URL. **False, same reason** — that URL 404s today.
   Fixed the same way. The gig-image and LinkedIn advice to
   upload the files directly was already correct and is unchanged.

One count staleness, also fixed today: `docs/case-study.md` said
"The 9 files in `docs/demo/`" — there are **10** (the Day 54
walkthrough video is the tenth). The case study's GitHub tree link
for `public/images/landing/` was qualified the same way.

Two more stalenesses worth knowing, not fixed today because they
are the next sprint's job, not errors of fact in a doc Jackson
would send: the case study says "Built: 54 one-hour days" — at
Day 60 it is 60 days; and it says "Days 31–54 commits are not yet
pushed" — now it is Days 31–60. Both are corrected by the push
itself (Day 64) and a one-line case-study update in the same
commit.

The LinkedIn post draft was re-read claim by claim: "60 days, one
hour a day" is now true (it was written on Day 58, two days
early — it becomes exactly true today); every other claim matches
the repo. The Upwork proposal drafts were re-read too: draft A
still needs the Loom link added before sending (flagged in the
doc), and draft B must only be sent if Job 2 is still accepting
proposals when logged in (see §7).

## 7. Job opportunities — Day 57 jobs, re-checked 2026-12-04

Five jobs were found and read live on Day 57 (~15:21 PKT). Today
the two best-fit pages were re-opened. Both still load with full
job details and **no "no longer available" notice**, with the same
activity numbers as Day 57 — but the fetch returned the same
cached crawl (10:21 UTC), so this is not an independent fresh
check, and a logged-out view cannot confirm a job is still
accepting proposals. **Re-check every link while logged in on the
day of applying** — that rule from Day 57 still stands, and the
closed React+Node job from Day 57 proves listings disappear in
days. Jobs 3–5 were not re-opened today.

| Job | Status today | Standing |
|---|---|---|
| **1 — AI Full-Stack Developer, RAG SaaS** ($15–$35/hr, 30+ hrs/wk, USA) | Page loads, full details, 50+ proposals, client last viewed 3 days ago, interviewing 0 | **Best fit.** Proposal draft A ready (must start "AGENT", needs Loom link). Warnings stand: 30+ hrs/wk vs Jackson's ~7 hrs/wk (state part-time up front); Node stack vs Laravel (say so plainly); only 1 RAG project, not 3–4; 50+ proposals = long shot. |
| **2 — Shopify RAG chatbot** ($500 fixed, Germany) | Page loads, full details, 50+ proposals, **Hires: 1**, interviewing 1, client last viewed 2 weeks ago | Likely filled. Proposal draft B exists but must only be sent if the job is still accepting proposals when logged in. Expect no reply. |
| **3 — French agency white-label partner** ($20–$32/hr, <30 hrs/wk, Expert) | Not re-checked today | Appears open. No proposal drafted — needs the three sample quotes first (Day 73). French is a "big plus" and Jackson does not speak French; white-label + NDA = no portfolio credit. |
| **4 — AI Chatbot Website** ($50 fixed, India, brand-new client) | Not re-checked today | Appears open, 15–20 proposals. $50 is far below the $300 Package 3 price; only as a first-review option, with written scope agreed first. |
| **5 — Website Chatbot MVP, Python/FastAPI** ($1,200 fixed, USA) | Not re-checked today | Appears open but stale — client last viewed 3 weeks ago; may be abandoned. Verify while logged in before spending a proposal. |
| Found but closed (Day 57) | Confirmed closed Day 57 | React + Node RAG assistant with Stripe — the closest single match — closed before anyone applied. Lesson recorded: verify open the same day a proposal is drafted. |

**No account exists on Upwork.** No profile, no application, no
proposal, no Connects spent. The Day 57 doc is drafts only, and
that is still the true state.

## 8. Prospects — Day 59 list, unchanged

Ten qualified prospects, all small private training institutes
(8 Lahore, 2 Karachi), researched from public websites and
listings on 2026-12-04, plus 4 alternates in reserve. KIPS was
checked and excluded (200+ campuses, too large). Two outreach
drafts exist: **Draft A** — email to House of Learning
(`ask@houseoflearning.pk`, IELTS academy, Sir Hamza Bin Shahid);
**Draft B** — short WhatsApp message to SkillMentor.pk
(0328 4252254, 11 courses, next batch Monday 14 December 2026,
PKR 30,000 on-campus / PKR 15,000 online). Both drafts cite only
verified public facts, state the staff-facing limits, name the
$300 starting price, and carry a `[contact — to be set by owner]`
placeholder — **the contact method is still unset**, and nothing
can go out until Jackson chooses it.

**Facts in that list expire.** Fees, batch dates (SkillMentor's
14 December batch is 10 days away), and WhatsApp numbers must be
re-checked on the day of sending; the Day 59 doc says so, and the
next sprint's Day 72 repeats the check. E&D Inn (Karachi) already
advertises an "E&D AI Tutor" — the honest pitch there is Package 1
(RAG Audit & Fix, $80), not the $300 MVP as if they had nothing.

**No prospect has been contacted. No message has been sent.**

## 9. Real replies

**None — because nothing was sent anywhere.** No Upwork
application, no Fiverr gig, no LinkedIn post, no outreach email,
no WhatsApp message, no account created on any platform. There
are no replies to evaluate, no feedback to fold into the
positioning, and no client conversation to learn from. That is
the single biggest fact of this review: the sprint built the
entire pipeline up to the point of contact and then stopped
exactly where the plan told it to stop. Days 61–90 exist to cross
that line — once, carefully, with one message at a time and a log
of what comes back.

## 10. What is still open (the honest list)

- **No real AI provider has ever been verified.** Every
  live-provider test is `Http::fake`. The 4 mock-limit evaluation
  cases (EVAL-03 multi-fact synthesis, EVAL-05 lexical
  over-answering, EVAL-06 silent conflict resolution, EVAL-14
  synonym gap — the paraphrase "return an item for my money back"
  scores exactly 0.0 against a refund policy) are the concrete
  shape of the gap. Until a real provider is proven, nothing may
  be sold on LLM answer quality — only on retrieval, grounding,
  citations, and the don't-know path.
- **Days 31–60 commits are not on GitHub.** Local HEAD `efcb390`
  vs GitHub snapshot `cc3b0639d434fd01141042e17e88f5dbb7b8b9d7`
  (263 files, Day 30 + deploy fixes). The public repo shows the
  Day 30 state: 291 tests, no demo seeder, no onboarding, no
  landing page, and the README's demo links 404. A client who
  clicks the repo link in the Upwork profile today sees fewer
  tests than the profile claims (418).
- **Day 32 deletions cannot go through snapshot-push.** The two
  deleted Breeze components (`NavLink.tsx`,
  `ResponsiveNavLink.tsx`) will remain on GitHub after the push
  unless removed another way (GitHub web UI delete, or a direct
  git push — the snapshot-push doc forbids neither explicitly,
  but the deletions need a separate step and Jackson's call).
  Harmless but misleading: dead components in the public copy
  only.
- **Demo hosting undecided.** Screenshots ride with the push;
  the 1.9 MB video needs a home (see Day 65 options).
- **No accounts, no contact method, no Loom video, no approved
  demo video.** All four are Jackson's decisions/actions, not
  agent work.
- **Live demo not re-verified since 2026-12-03 22:03 PKT.**
- **Invitations not built** (mailer is log-only); needs a mail
  provider decision + credentials, or a written decision to drop
  the feature.
- **No queue supervisor; no org-deletion UI; no quota system; no
  public API, widget, or WhatsApp integration** — all documented
  exclusions, not surprises.
- **Retrieval scaling limit:** brute-force PHP cosine scan,
  ~4–5 s per ask at ~12,500 chunks (a 10 MB PDF). Fine for a
  first small client; pgvector is the documented path, not a
  rebuild.
- **Pricing snapshot dated 2026-12-03** in `config/ai.php`
  (gpt-4o-mini $0.15/$0.60 per 1M, text-embedding-3-small $0.02).
  One day old today; it will go stale and must be re-checked
  (a test fails loudly if config and docs drift).
- **Three minor nits from Days 44/51, still open:** dashboard
  greets a brand-new user with "Welcome back"; the upload form
  requires a typed title before choosing a file; the usage
  by-day chart lists 30 rows, mostly zeros. Small, real, and
  cheap to fix (Day 76).
- **Income math (read this before the next sprint):** at ~1 hr/day
  (~7 hrs/week), $18/hr caps at roughly $126/week *if fully
  booked every hour* — about $500/month, before Upwork fees and
  gaps between jobs. The 12-month goal of $2,000–$3,000/month
  cannot be reached at 1 hr/day and $18/hr; it needs more hours,
  higher rates after reviews, package-led income, or a
  combination. One $300 MVP takes ~4 weeks at this pace, so
  package income is realistically ~$300/month per concurrent
  client stream at the start. This is a decision for Jackson,
  not a promise in a plan.

## 11. Days 61–90 plan — win the first paid integration project

**Same constraints:** 1 hour/day, $0 budget, no paid services, no
deploy/publish/send without Jackson's approval where the plan
says so. **Focus:** win the first paid integration project.
**Exit check for the sprint:** a real provider verified live, the
repo public and current, profiles live, at least 3 Upwork
proposals sent, at least 1 outreach message sent, every reply
logged — and the income math faced honestly. If the sprint ends
with $0 earned, the review says $0 earned and why; it does not
relabel activity as income.

### Week 1 — Prove it and publish the proof (Days 61–67)

- **Day 61 — Ollama, first real call.** Install Ollama without a
  pipe-to-shell installer (official binary tarball + checksum;
  no `curl | sh`). If it cannot run on the dev server, run it on
  Jackson's own machine and record the results there — that
  fallback is already written in `docs/NEXT-90-DAYS.md` Week 2.
  Then, with `AI_PROVIDER=ollama`: one real document embed, one
  real ask, one real streamed ask. Record latency, reported vs
  estimated tokens, whether the don't-know path still triggers,
  whether citations still map. Exit check: numbers in
  `docs/AI-PROVIDERS.md` with a "verified live" note and date —
  or the install blocker written down in the same place. No
  OpenAI key is created this day; if Ollama is impossible, the
  free-tier OpenAI key becomes Jackson's decision (Day 63).
- **Day 62 — Re-run the evaluation set against Ollama.** The
  14 cases from `docs/rag-evaluation.md`, against the real
  provider. Record which of the 4 mock limits lift (multi-fact
  synthesis, over-answering, conflict detection, synonym gap)
  and which survive — the survivors are the real product gaps,
  and the doc must say so with the measured results.
- **Day 63 — Update every claim the verification changes.**
  `docs/AI-PROVIDERS.md`, `docs/rag-evaluation.md`,
  `docs/positioning.md` (lift the "no reasoning yet" exclusion
  only if the Day 62 results earn it), the landing page copy, the
  case study, and the Upwork/Fiverr/LinkedIn drafts — every place
  that says "not yet verified live". If Ollama failed on Day 61,
  this day writes the blocker down, picks the fallback (Jackson's
  machine or a free-tier key), and says so in the same docs.
- **Day 64 — GitHub push day (Jackson approves first).**
  Snapshot-push Days 31–60 per
  `/opt/hatch/connectors/github/references/snapshot-push.md`
  (read it before pushing; binaries now push fine per the
  2026-12-04 check). Then handle the Day 32 deletions:
  `NavLink.tsx` + `ResponsiveNavLink.tsx` still on GitHub —
  delete via the GitHub web UI (Jackson's browser session, or
  his approval for the agent to do it) and record the method.
  Verify after the push: README demo links resolve, the
  `public/images/landing/` tree loads, the case study links
  work, the repo shows 418 tests. Update the case study's
  "Days 31–60 not yet pushed" line and "54 one-hour days" → 60
  in the same commit.
- **Day 65 — Demo hosting, decided and done.** Screenshots ride
  with the Day 64 push (no hosting needed) and are uploaded
  directly to Upwork/Fiverr/LinkedIn wherever they are used.
  For the 1.9 MB walkthrough video, pick one: (a) unlisted
  YouTube upload from Jackson's account (free, shareable link,
  no server change); or (b) serve it from the VPS behind a
  public route (no new container, no Traefik change — a static
  file the app already serves). Record the chosen URL in the
  README and case study and confirm every demo link resolves.
  If neither is approved, write that down and replace the README
  demo links with a note that the video is available on request —
  do not leave 404s in the README.
- **Day 66 — Loom walkthrough + demo video decision.** Record
  the 2–3 minute Loom walkthrough Job 1 explicitly asks for
  (live demo, voiceover, the shot list is `docs/demo-script.md`).
  Decide the Day 54 video: add a voiceover, or keep it silent
  and approve it for public use — Jackson's call, recorded in
  `docs/demo-script.md`. Attach the Loom link to proposal draft A.
- **Day 67 — Week 1 quality gate.** Full suite, `tsc`, `eslint`,
  `npm run build`, clean-database migrations, headless-Chrome
  end-to-end journey on a scratch copy, **and a live-demo smoke
  check** (demo account signs in, one ask returns a cited
  answer). Fix anything red. Commit the checkpoint.

### Week 2 — Go live on the marketplaces (Days 68–74)

- **Day 68 — Upwork profile live (Jackson creates the account).**
  Headline, overview, $18/hr, availability set honestly at
  ~7 hrs/week, skills ticked per `docs/upwork-day57.md` §3,
  portfolio item #2 (repo + live demo + case study), photo.
  While logged in, re-check all 5 Day 57 jobs and find 3 fresh
  ones; record which are still open and drop the dead ones.
- **Day 69 — Fiverr gig live (Jackson creates the account).**
  The $150 LLM Feature Sprint as Standard, tiers $80/$150/$300,
  delivery 3/14/28 days, FAQ, images uploaded directly. Do not
  publish the $300 Premium tier's deployment promise until
  Jackson has decided he will deploy to a client's host.
- **Day 70 — Apply to Job 1.** Proposal draft A + the Day 66
  Loom link, starting with "AGENT", part-time hours stated up
  front, Node gap stated plainly. Re-check the job is open while
  logged in before sending. Log the application (date, job,
  rate, proposal used) in a new `docs/applications-log.md`.
- **Day 71 — LinkedIn post live (Jackson posts from his account).**
  The Day 58 draft, screenshots uploaded directly, test count
  and demo link re-checked that morning. No tagging of prospects
  without consent.
- **Day 72 — Outreach: send ONE message only.** Draft A (email
  to House of Learning) **or** Draft B (WhatsApp to SkillMentor.pk)
  — Jackson chooses which. Re-check the facts that day (fees,
  batch date, number), replace the `[contact — to be set by
  owner]` placeholder with the contact method Jackson chose
  (Day 68 decision), send, and log it in
  `docs/applications-log.md`. Do not send the second one yet.
- **Day 73 — Job 3 sample quotes.** Cost the three Nebia sample
  projects from the service packages (Project B anchored at the
  $300 Package 3) + a monthly hosting/maintenance price; apply
  to Job 3 if it is still open when logged in. State the
  no-French limit plainly.
- **Day 74 — Reply handling + buffer.** Check Upwork, Fiverr,
  and email for replies; log every reply — including none. If
  Job 2 or Job 5 is still open when logged in, decide on draft B
  or a fresh proposal; do not spend a proposal on a dead job.

### Week 3 — Remove the blockers a first client would hit (Days 75–81)

- **Day 75 — Institute re-skin of the demo (approved step).**
  New fictional institute org in the seeder (fee structure,
  batch timetable, admission policy — institute-shaped docs),
  re-seed the **live VPS demo** with it (separate container
  only, nothing else on the VPS touched), and update the landing
  screenshots and captions to match in the same change.
  Northwind retires; update `docs/demo-data.md`,
  `docs/demo-script.md`, and the landing page together.
- **Day 76 — The three Day 44/51 nits.** Dashboard greets a
  brand-new user with "Welcome back" (fix the greeting for
  users with no documents yet); upload form requires a typed
  title (auto-derive it from the filename, still editable);
  usage by-day chart lists 30 rows, mostly zeros (hide or
  collapse zero rows). Verify each in the browser walkthrough.
- **Day 77 — Queue supervisor.** The Day 31 residual: if the
  worker dies, uploads stall. The container already restarts;
  the gap is the worker process inside it — add a supervisor or
  a health check that restarts `queue:work`, then prove it by
  killing the worker once and watching processing resume. If
  the VPS change needs Jackson's approval, get it first; do not
  touch the other nine containers.
- **Day 78 — Invitations: decide or drop.** Mailer is log-only.
  Either Jackson creates a free-tier mail account (Resend or
  equivalent — his account, his key, his decision) and
  invitations get built and tested end to end, or the feature
  is struck from the roadmap in writing in `docs/FEATURES.md`
  and the Day 43 doc. No fake feature either way.
- **Day 79 — Pricing snapshot refresh.** Re-check OpenAI prices
  (gpt-4o-mini, text-embedding-3-small) against the 2026-12-03
  snapshot in `config/ai.php`; update config and docs together
  (the test fails loudly if they drift). If prices moved, note
  the new date in the usage UI footnote.
- **Day 80 — Fresh job search.** Five new Upwork jobs (same bar
  as Day 57: RAG/chatbot, Laravel or stack-flexible, no senior
  roles), one new tailored proposal draft. If no reply has come
  from Week 2, this is also the day to re-read the profile and
  gig for the weakest line — do not rewrite them on a hunch
  without the Week 2 data.
- **Day 81 — Week 3 checkpoint.** Suite, build, live-demo smoke
  check; update the case study numbers if anything changed;
  commit.

### Week 4 — Pipeline discipline (Days 82–88)

- **Day 82 — Second outreach message.** The other of Draft A/B —
  only after logging what the first one did (reply, silence, or
  bounce). Re-check its facts that day; re-personalize from the
  prospect's public page, do not copy-paste.
- **Day 83 — Proposal #3.** A fresh job from the Day 80 search,
  tailored draft, sent only if the job is verified open while
  logged in. Log it.
- **Day 84 — Prospect batch 2.** Five more institutes from
  public info (same bar as Day 59, Lahore/Karachi small
  institutes), one new outreach draft. KIPS stays excluded.
- **Day 85 — Positioning update from evidence.** Any replies,
  any feedback, any pattern in which jobs get viewed or ignored
  — update `docs/positioning.md` and the landing page if the
  evidence points somewhere new. If there is still no evidence,
  write that down and change nothing.
- **Day 86 — Profile tune from Week 2 data.** Upwork/Fiverr
  views, invites, declines — fix the weakest line in the profile
  or gig with the data in front of you, not on a hunch.
- **Day 87 — Client-handover rehearsal.** Run the Package 3 MVP
  handover against a scratch org end to end: seed institute
  docs, run the 14-case evaluation set against them, write the
  one-page operations note — so the first paid job has a
  practiced delivery, not an improvised one.
- **Day 88 — Buffer.** Clear the oldest open item from §10, or
  send a second application if a reply came in. No new scope.

### Days 89–90 — Close the sprint

- **Day 89 — Release-candidate gate #2.** Full suite, `tsc`,
  `eslint`, `npm run build`, clean-DB migrations, headless-Chrome
  end-to-end journey on a scratch copy, live-demo smoke check.
  Fix blockers only.
- **Day 90 — Review + Days 91–120 plan.** Same format as this
  document: what was sent, what replied, what was earned
  (expect $0 so far — say it), what the provider verification
  proved, and the next focus chosen on that evidence. If the
  first client still has not come, the plan must say what
  changes — more hours, a different channel, or a different
  offer — instead of repeating the same 30 days.

## 12. Decisions only Jackson can make

1. **GitHub push** — approve pushing Days 31–60 (Day 64), and
   how to remove the two Day 32 deleted files from GitHub (web
   UI delete, or leave them with a note).
2. **Demo video hosting** — unlisted YouTube vs VPS-served vs
   direct-upload-only (Day 65); and approve the Day 54 video for
   public use, silent or with voiceover (Day 66).
3. **Real provider** — if Ollama cannot run on the dev server,
   run it on his machine, or create a free-tier OpenAI key
   (his account, his key) — Days 61–63.
4. **Accounts** — he creates the Upwork and Fiverr accounts
   (Days 68–69); the agent cannot create them for him.
5. **Contact method** — the email / Upwork link for the landing
   page placeholder and both outreach drafts (needed before Day
   72).
6. **Loom video** — record it himself or approve the agent's
   recording plan (Day 66); Job 1 asks for it.
7. **Which outreach goes first** — Draft A (House of Learning
   email) or Draft B (SkillMentor.pk WhatsApp), and when (Day 72).
8. **Invitations / mail provider** — free-tier account or drop
   the feature (Day 78).
9. **Institute demo re-skin + live VPS re-seed** (Day 75) —
   approved step, separate container only.
10. **Hours vs income target** — the $2,000–$3,000/month goal
    does not fit 1 hr/day at $18/hr (§10). More hours, higher
    rates after reviews, package-led income, or a revised target
    — his call, and the Days 91–120 plan depends on it.

## 13. Verification (this day)

- `php artisan test` — **418 passed (2,770 assertions)**,
  17.31 s, re-run 2026-12-04 after writing this review.
  No app code changed, so no regression was possible; the run
  confirms the suite is green at the sprint's close.
- `php artisan route:list` — **42 routes** (was 38 at Day 31).
- Git: local HEAD `efcb390` (Day 59); 31 commits since the Day 30
  state (`f64ea5f`..`HEAD` = 30, plus `f64ea5f` itself); clean
  tree before this doc was written.
- GitHub snapshot state read from
  `~/workspace/ai-support-saas.muse-github-snapshot-sync.json`:
  snapshot `cc3b0639d434fd01141042e17e88f5dbb7b8b9d7`,
  263 files, zero `docs/demo/` files, zero
  `public/images/landing/` files — the basis for §5 and §6.
- `docs/demo/` on disk: 10 files (8 PNGs + `demo.mp4` +
  `product-walkthrough.mp4`), all tracked in local git.
- `Welcome.tsx` / `WelcomeController.php`: no
  `laravelVersion` / `phpVersion` — L-1 fix confirmed holding.
- Upwork Job 1 and Job 2 pages re-opened 2026-12-04: both load
  with full details and no closed notice; the fetch returned the
  same cached crawl as Day 57 (10:21 UTC), so this is recorded
  as a re-open, not an independent fresh check. Jobs 3–5 not
  re-opened today.
- `docs/rag-evaluation.md`: 14 cases confirmed (EVAL-01..EVAL-14);
  4 marked mock limits (EVAL-03, EVAL-05, EVAL-06, EVAL-14).
- Not verified today: the live VPS site (last verified
  2026-12-03 22:03 PKT); the demo account sign-in; any Upwork
  logged-in state. All three are named as Days 67/68 checks.

---

*Written 2026-12-04 as the Day 60 deliverable. The Days 61–90
plan is in §11 of this same document (no companion doc). Every
number in this review was taken from the repository, the suite
run, or the sources named in §13 on this date. Nothing in it was
sent, applied to, published, or contacted — there are no replies
because there is nothing to reply to yet.*
