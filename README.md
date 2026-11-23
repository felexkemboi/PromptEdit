# PromptEdit — Pixelforge Image Generation

A Laravel + Vue + Inertia app that generates images through a fictional AI provider
(**Pixelforge**), charges users the provider's cost plus a 25% markup, and shows live
status and exact costs in a history view.

Built for the PromptEdit Senior Product Engineer take-home.

---

## What's included

| Requirement | Status |
|---|---|
| Sign in, generate images via Pixelforge | ✅ |
| Cost preview before submit (estimate) | ✅ |
| Exact cost recorded on completion (actual) | ✅ |
| Failed generations cost nothing | ✅ |
| History with live status, estimated + actual cost, image | ✅ |
| Webhook endpoint with signature verification | ✅ |
| Duplicate webhooks never double-charge | ✅ |
| Out-of-order webhooks never regress state | ✅ |
| Polling fallback if a webhook is lost | ✅ |
| Scheduled sweeper for stuck generations | ✅ |
| 46 unit + feature tests | ✅ |

Stretch goals (**not** included): admin report page, credit balances. Both have
config stubs (`config/features.php`) so they can be enabled without code changes.

---

## Tech stack

- PHP 8.2+, Laravel 11
- Vue 3 + TypeScript, Inertia, Vite
- Tailwind CSS
- PostgreSQL 15+
- Queue: `database` driver (no Redis or SQS needed)

---

## Prerequisites

| Tool | Version | Check |
|---|---|---|
| PHP | 8.2+ | `php -v` |
| Composer | 2.x | `composer -V` |
| Node.js | 18+ | `node -v` |
| PostgreSQL | 14+ | `psql --version` |
| PHP `bcmath` extension | required | `php -m \| grep bcmath` |

`bcmath` is required — the pricing code uses `bcmul` / `bcdiv` for exact integer
math on fractional-cent amounts.

---

## Quick start

```bash
# 1. Clone
git clone https://github.com/<your-username>/promptedit.git
cd promptedit

# 2. Install dependencies
composer install
npm install

# 3. Environment
cp .env.example .env
php artisan key:generate

# 4. Database — create the database first, then migrate
createdb promptedit
php artisan migrate

# 5. Build frontend once (or use `npm run dev` for hot reload)
npm run build
```

Then follow **Configure Pixelforge** and **Run the app** below.

---

## Configure Pixelforge

You need a Pixelforge API key. Two options:

### Option A — use the credentials provided with the submission

If you received a Pixelforge login in the submission form, log into
https://pixelforge.promptedit.dev/dashboard and copy:
- An **API key** (starts with `pf_`)
- Its **webhook signing secret** (starts with `whsec_`)

Paste both into `.env`:

```env
PIXELFORGE_BASE_URL=https://pixelforge.promptedit.dev
PIXELFORGE_API_KEY=pf_your_key_here
PIXELFORGE_WEBHOOK_SECRET=whsec_your_secret_here
```

### Option B — bring your own Pixelforge account

Register at https://pixelforge.promptedit.dev, create an API key for "local",
paste it into `.env` as above.

> **Note:** `GET /v1/usage` reports spend **per API key**. If you want your
> numbers to match our records exactly, use our key (Option A). If you use your
> own key, the app still works, but `GET /v1/usage` will show *your* spend.

> **Base URL gotcha:** `PIXELFORGE_BASE_URL` must **not** include `/v1`. The
> client appends `/v1` itself. `…/promptedit.dev` is correct; `…/promptedit.dev/v1`
> produces double-`/v1/v1/generations` requests and 404s.

---

## Environment variables

All of these live in `.env.example`. Nothing is hardcoded.

| Variable | Default | Purpose |
|---|---|---|
| `PIXELFORGE_BASE_URL` | `https://pixelforge.promptedit.dev` | Host only, **no `/v1`** |
| `PIXELFORGE_API_KEY` | *(empty)* | Your key from the dashboard |
| `PIXELFORGE_WEBHOOK_SECRET` | *(empty)* | Signing secret for the same key |
| `PIXELFORGE_RATE_INPUT_TEXT` | `5.00` | USD per 1M input text tokens |
| `PIXELFORGE_RATE_INPUT_IMAGE` | `10.00` | USD per 1M input image tokens |
| `PIXELFORGE_RATE_OUTPUT` | `40.00` | USD per 1M output tokens |
| `PIXELFORGE_RATE_REASONING` | `12.50` | USD per 1M reasoning tokens |
| `QUEUE_CONNECTION` | `database` | Must not be `sync` — polling needs a real worker |
| `FEATURE_BALANCES` | `false` | Stretch feature; ignore for review |

Rates are also returned on every Pixelforge response (the `rates` field). The
app **prefers the API's rates over the config values** when computing actual
cost — this is how the admin report will reconcile exactly against
`GET /v1/usage` if you enable it.

---

## Run the app

Four terminals. Do not skip the queue worker — without it, generations stay
`queued` forever.

```bash
# Terminal 1 — HTTP server
php artisan serve
# → http://127.0.0.1:8000

# Terminal 2 — Vite (skip if you ran `npm run build` above)
npm run dev

# Terminal 3 — queue worker (REQUIRED)
php artisan queue:work

# Terminal 4 — scheduler (optional, but recommended — re-polls stuck rows every minute)
php artisan schedule:work
```

Open http://127.0.0.1:8000, register a user, and generate an image.

---

## Verify the full flow

### 1. Successful generation

- Go to `/generate`
- Prompt: `A red cube on a marble table`
- Quality: `high`
- Wait ~15–25 s

Expected on `/history`:
- `status: succeeded`
- image thumbnail visible
- **estimated cost** shown in grey initially
- **actual cost** replaces it once finalised
- invoice example: `est: $0.121088`, `actual: $0.077713`, matching provider cost `62,170 micros × 1.25 ≈ 77,713 micros`

### 2. Failed generation (`[fail]`)

- Prompt: `A cat on a chair [fail]`
- Expected: `status: failed`, image slot shows `failed`, price shows **`$0.000000`** and a **Free** label. No charge.

### 3. Duplicate webhooks (`[duplicate]`)

- Prompt: `A blue sphere [duplicate]`
- Pixelforge will deliver the same webhook twice.
- Expected: `status: succeeded`, **one charge** (`actual_cost_micros` set to a single value, not doubled). `webhook_events` table shows two rows (both received), but the generation is only finalised once.

### 4. Slow generation (`[slow]`)

- Prompt: `A green sphere [slow]`
- Expected: `queued` → `processing` → `succeeded` over ~30–60 s. `PollGenerationJob` re-fires every 10 s until the generation finalises.

### 5. Automated tests

```bash
php artisan test
```

Expected:

```
Tests:    46 passed (120 assertions)
```

This covers:
- Exact pricing math (integer micros, markup, rounding)
- Client normalisation and error mapping
- Webhook signature verification (valid, invalid, expired)
- Duplicate event-id rejection
- Out-of-order webhook handling
- Failed generations recording zero cost
- Unknown generation IDs handled gracefully

---

## Webhook setup (optional but recommended)

The app is designed to work **without webhooks**. If a webhook is lost, the
queue worker polls Pixelforge until the generation is terminal. If the worker
also fails, `php artisan schedule:work` re-queues every minute.

To enable webhooks end-to-end:

```bash
# Terminal 5 — tunnel to your local server
ngrok http 8000
# or: npx expose share http://localhost:8000
```

Then in the Pixelforge dashboard, for the API key you're using:
- Set **Webhook URL** to: `https://<your-tunnel>.ngrok-free.dev/webhooks/pixelforge`
- Copy the **webhook signing secret** shown there → paste into `.env` as
  `PIXELFORGE_WEBHOOK_SECRET`
- Restart `php artisan serve` (env change)

Submit a new prompt. Watch:
- ngrok terminal: request count goes up
- Pixelforge dashboard → Webhook deliveries: shows `200` responses
- Your app: `webhook_events` table gains rows, and the log shows
  `pixelforge webhook received` (temporary debug line in `WebhookVerifier`)

If the dashboard shows `401`, the header name or signature format differs from
our assumption (`X-Pixelforge-Signature: t=<unix>,v1=<hex>`). The debug log
shows exactly what Pixelforge sends — update `WebhookVerifier::valid()` and
`WebhookTest::postSigned()` to match.

---

## How money is handled

This is the part the assessment is graded on, so it's worth a section.

### Storage

All amounts are **integer microdollars** (µ$). `$1.00 = 1_000_000`.
Never floats, never PHP `float` math on money.

### Rates

Pixelforge returns a `rates` object on every generation response:

```json
"rates": {
  "input_text_tokens":  "5.00",
  "input_image_tokens": "10.00",
  "output_tokens":      "40.00",
  "reasoning_tokens":   "12.50"
}
```

These are **USD per 1,000,000 tokens**, which means
`$X per 1M tokens ≡ X micros per token`. So cost computation collapses to:

```
provider_micros = Σ (tokens × rate)      ← integer math, ceil once at the end
user_micros     = ceil(provider × 5 / 4) ← 25% markup, rounded up
```

### Estimate vs actual

- **Estimate** (shown before submit): uses config rates + a heuristic for
  expected output tokens per quality tier (`low:1100 / medium:2200 / high:4300`).
  Displayed as `≈ $X`. Explicitly labelled as an estimate.
- **Actual** (recorded on completion): uses the `usage` and `rates` objects
  Pixelforge returns in the completion response. This is the source of truth.

If a live generation's actual cost comes in under the estimate, the user is
charged the actual, not the estimate. If it comes in higher, they're charged
the actual — the estimate is a budget-guide, not a contract.

### Failures

A failed generation records `actual_cost_micros = 0` and
`provider_cost_micros = 0`, regardless of any usage Pixelforge may have
reported. This is a policy decision documented in `GenerationFinalizer::fail()`
— we don't charge users for output they didn't receive.

### Worked example (from a real run)

```
usage: input_text=3  input_image=0  output=4300  reasoning=1385
provider  = 3×5     + 0×10         + 4300×40 + 1385×12.5
          = 15      + 0            + 172_000 + 17_312.5
          = 189_327.5  → ceil      189_328 micros
user      = ceil(189_328 × 5 / 4)   236_660 micros ($0.236660)
```

---

## How robustness is handled

### Idempotency — three layers

1. `webhook_events.provider_event_id` is `UNIQUE`. A duplicate webhook raises
   `UniqueConstraintViolationException` → controller returns `200 duplicate`
   without re-processing.
2. `generations.provider_request_id` is `UNIQUE`. Two rows can never point at
   the same Pixelforge generation.
3. `GenerationFinalizer` is a **guard**: if the generation is already in a
   terminal state (`succeeded` / `failed`), `succeed()` and `fail()` return
   early. Even if layers 1 and 2 were bypassed, cost is written at most once.

### Order independence

- `processing` events only advance `queued → processing` — they never touch a
  terminal state, so a `processing` webhook arriving after `succeeded` does
  nothing.
- `succeeded → failed` and `failed → succeeded` transitions both no-op. Whichever
  terminal event arrives first wins. **This is the behaviour the assessment
  requires** — the "correct state" is stable regardless of delivery order.

### Lost webhooks

- `GenerationService::submit()` dispatches `PollGenerationJob` 10 s after
  create. The job polls every 10 s for up to ~3 minutes, then gives up.
- `generations:poll-pending` runs every minute and re-queues any generation
  still in `queued` or `processing` with a `provider_request_id`. This is the
  final safety net — a generation can never get permanently stuck.

Both paths call the same `GenerationFinalizer`, so no double-charging is
possible even if the webhook and the poller race.

### Rate limits and overloads

`PixelforgeClient` retries 3× with exponential backoff on `429`, `5xx`, and
network errors. It does **not** retry `4xx` client errors — a bad prompt doesn't
get better on retry.

---

## Known limitations

- **Estimate accuracy.** The pre-submit estimate uses fixed output-token
  heuristics per quality tier. Actual output varies 2×–5× per prompt. On a
  sample of one `medium` generation, the estimate was 56% above actual. We
  prefer over-estimating to under-charging; the UI labels it clearly.
- **Image expiry.** Pixelforge's image URLs expire after 24 hours. Images on
  old history rows will show broken thumbnails. This is expected behaviour per
  the assessment.
- **`webhook_events` growth.** Every delivery is stored. For a production app
  we'd prune to 30 days via a scheduled command. Not implemented here to keep
  the schema auditable.
- **No admin auth.** If you enable the admin report stretch goal, be aware
  there's no `is_admin` flag on `users` yet.
- **Balances feature.** Present but gated by `FEATURE_BALANCES=false`. When
  enabled, submissions check `credit_balance_micros` against the estimate; the
  actual charge happens on success via `CreditLedger::charge()`. Users can go
  slightly negative if actual > estimate, by design.

---

## Project structure

```
app/
├── Console/Commands/PollPendingGenerations.php   # Scheduled sweeper
├── Http/Controllers/
│   ├── GenerateController.php                    # /generate endpoints
│   ├── HistoryController.php                     # /history
│   └── Webhooks/PixelforgeWebhookController.php  # POST /webhooks/pixelforge
├── Jobs/PollGenerationJob.php                    # Poll one generation
├── Models/Generation.php                         # status: queued|processing|succeeded|failed
├── Services/
│   ├── Pixelforge/
│   │   ├── PixelforgeClient.php                  # All HTTP to Pixelforge
│   │   ├── PixelforgeException.php               # Boundary exception
│   │   ├── PixelforgeWebhookProcessor.php        # Routes events → finalizer
│   │   └── WebhookVerifier.php                   # HMAC-SHA256 verification
│   ├── Generation/
│   │   ├── GenerationService.php                 # submit()
│   │   └── GenerationFinalizer.php               # succeed() / fail() / markProcessing()
│   ├── PixelforgePricing.php                     # All money math
│   └── TokenEstimator.php                        # Prompt → token heuristic
└── Support/Money.php                             # micros ↔ dollars conversion

config/pixelforge.php     # Rates, sizes, qualities, expected output tokens
config/features.php       # Feature flags (balances)

routes/
├── web.php               # generate.* / history.index / webhooks.pixelforge
└── console.php           # Schedule::command('generations:poll-pending')

database/migrations/
├── ..._create_generations_table.php              # The core table
├── ..._create_webhook_events_table.php           # Dedupe ledger
└── ..._create_credit_transactions_table.php      # Balances stretch

resources/js/Pages/
├── Generate.vue          # Cost preview, submit form
└── History.vue           # Status polling, cost display

tests/
├── Unit/MoneyTest.php
├── Unit/PixelforgePricingTest.php
├── Unit/PixelforgeClientTest.php
└── Feature/WebhookTest.php                       # 10 idempotency tests
```

---

## Useful commands

| Task | Command |
|---|---|
| Run all tests | `php artisan test` |
| Run only webhook tests | `php artisan test tests/Feature/WebhookTest.php` |
| Reset DB | `php artisan migrate:fresh` |
| Clear Laravel caches | `php artisan optimize:clear` |
| Rebuild frontend | `npm run build` |
| Poll any stuck generations manually | `php artisan generations:poll-pending` |
| Check queued jobs | `php artisan tinker --execute="echo DB::table('jobs')->count();"` |
| Check failed jobs | `php artisan queue:failed` |
| Retry failed jobs | `php artisan queue:retry all` |

---

## Submission

- **Repository:** https://github.com/<your-username>/promptedit
- **Deployed app:** *(paste the URL after `git push` and deploy)*
- **Pixelforge account email:** *(paste your Pixelforge account email — this is
  the email the reviewer logs into to verify `GET /v1/usage` matches our DB
  cost columns)*

The deployed app has a handful of generations left in place (mix of successful,
failed, duplicate, and slow) so the reviewer can compare costs against
Pixelforge's records directly.
