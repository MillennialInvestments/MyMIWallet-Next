# MyMI paid memberships: Jan 1, 2027 launch packet

Status: DRAFT for owner review (2026-12-08). Scope recommended to the owner:
**paid memberships only** (Starter $9.99, Basic $29.99, Pro $49.99, Premium
$99.99 per month, USD, from `Config\SiteSettings`). Crypto checkout, MyMI Gold,
Exchange and MyMI Coin stay off; they need counsel (G8) first.

This packet replaces the PayPal parts of
`HUMAN_GATES_COMPLETION_PACKET_2026-11-16.md`, which named keys the code never
reads (`PAYPAL_SANDBOX_CLIENT_ID`/`SECRET`). The code reads
`PAYPAL_REST_CLIENT_ID`, `PAYPAL_REST_SECRET`, `PAYPAL_REST_MODE`,
`PAYPAL_MERCHANT_ID`, `PAYPAL_PLAN_ID_<PLAN>` and `PAYPAL_WEBHOOK_ID`.

## What a buyer gets

| Path | Switch | What happens |
| --- | --- | --- |
| 30-day pass | `FEATURE_MEMBERSHIP_PURCHASES` | One PayPal payment at the site price. The server asks PayPal for the order, checks it was captured, paid in USD, at least the plan price, and paid to our merchant id, then grants 30 days. An order id works once. |
| Monthly auto-renew | `FEATURE_MEMBERSHIP_SUBSCRIPTIONS` (plus the first) | PayPal subscription on our billing plan, bound to the member (`custom_id`). Access starts when PayPal shows the first payment; each `PAYMENT.SALE.COMPLETED` webhook extends it to paid time + 2 days. Cancel on the plan page or in PayPal; paid time is kept. |

Access is `bf_users_subscriptions` (tier, status, expires_at), which
`PremiumEntitlementService` reads. Receipts and 3-day expiry reminders are
email (Postmark, G12); a mail failure never blocks or undoes an activation.

## What the launch-readiness PR fixed

1. **Payee check.** The browser creates the PayPal order, so a buyer could set
   the payee to their own PayPal account and get a plan for free. Orders now
   must pay `PAYPAL_MERCHANT_ID`; in live mode checkout stays closed until it
   is set.
2. **Custom bundle page** (`/Memberships/Customize`) took any amount through a
   hard-coded PayPal app id with no plan behind it, so money could be taken
   with nothing granted. It now sends people to the fixed plans; the banner
   is hidden (`customizableMemberships = 0`).
3. **NEWYEARS promo page** advertised discounts the checkout never charged.
   Unknown plan segments now show the normal plan list.
4. **Simulated purchase** (staging smoke suite) can grant a plan with no
   payment; it now runs only on a staging host with `PAYPAL_REST_MODE=sandbox`.
5. **Terms of Service** had no membership billing terms and said "all
   transactions are final". Added a "Paid Memberships" section (single pass,
   monthly renewal, cancel, price changes, refunds) and a Terms link next to
   the pay button. **Counsel must review this wording (G8).**
6. New tools: `php spark memberships:launch-check` (read-only go/no-go),
   `php spark memberships:paypal-setup` (creates the product, four monthly
   plans at the site prices and the webhook; preview unless `--apply`),
   `scripts/ops/payments/mymi-paypal-env.sh` (prompts for keys, backs up
   `.env`, merges plan/webhook ids, opens/closes sales with a typed approval),
   and `mymi-staging.sh paypal-webhook-open` (lets PayPal reach the webhook
   past the staging password prompt; only that one path).

## Gates

| Gate | Who | Needed for |
| --- | --- | --- |
| G5 scope: memberships only | Owner | Everything below |
| PR merge (exact reviewed head, owner "merge") | Owner | Staging run |
| G9 PayPal sandbox app keys + sandbox business merchant id, typed at the prompt | Owner | Staging certification |
| G10 staging certification (matrix below) | Owner + Claude | Production |
| G8 counsel: Terms "Paid Memberships", Privacy, investment disclaimers | Owner / counsel | Switch-on |
| G12 Postmark approval | Owner | Receipts and reminders (not a blocker for taking payments) |
| Live PayPal keys + merchant id, `APPROVE_PAYPAL_LIVE_KEYS` | Owner | Production setup |
| G14 `APPROVE_MEMBERSHIP_SALES` | Owner | Taking money |

## Step 1: staging certification (after the PR merges)

Run on gq-ai01 as the owner. The PayPal prompts come last; type the sandbox
keys there (never in chat).

```bash
cd /apps/TBI/repos/mymiwallet-next && git fetch origin main && git log -1 --format='%h %s' origin/main
sudo MIGRATE='2026-11-15-000300_CreateFormFeatureTables 2026-11-18-000100_EnsureMembershipSubscriptionColumns 2026-11-19-000100_CreateMembershipSubscriptions' bash scripts/ops/staging/mymi-staging.sh deploy "$(git rev-parse origin/main)"
sudo bash /apps/TBI/www/mymiwallet-staging/current/scripts/ops/staging/mymi-staging.sh paypal-webhook-open
sudo bash /apps/TBI/www/mymiwallet-staging/current/scripts/ops/payments/mymi-paypal-env.sh staging
```

PASS: the last screen ends with `RESULT=PASS` and `SEMANTIC_RESULT=PASS`.

### Test matrix (sandbox buyer account, signed in as staging-tester)

| # | Do | Expect |
| --- | --- | --- |
| 1 | `/Memberships/Starter` with `?billing=once`, pay | "Your membership is active", Starter until +30 days, receipt row `fulfilled` |
| 2 | Same plan again | expiry +30 days more |
| 3 | `/Memberships/Pro`, subscribe monthly | active (or "starts as soon as PayPal confirms"), row in `bf_membership_subscriptions` |
| 4 | Wait for the webhook (minutes) | `launch-check` shows a `paypal/fulfilled` claim for the sale |
| 5 | "Turn off auto-renew" | status `cancelled`, access kept to the paid date |
| 6 | `/Memberships/Customize` and `/Memberships/NEWYEARS` | no PayPal button / normal plan list |
| 7 | Signed out on a plan page | "Please sign in" instead of a button |

Then: `cd /apps/TBI/www/mymiwallet-staging/current && sudo -u www-data php spark memberships:launch-check --expect-open --expect-monthly --webhook-url https://staging.mymiwallet.com/API/PayPal/Webhook`

## Step 2: production setup (sales stay closed)

Builds and activates a release of the same merged commit staging runs, then
stores live keys and creates the live plans and webhook. No one can buy yet.

```bash
cd /apps/TBI/repos/mymiwallet-next && git fetch origin main && git log -1 --format='%h %s' origin/main
out="$(bash scripts/ops/deploy/mymi-release.sh build main)"; printf '%s\n' "$out" | tail -n 8
REL="$(printf '%s\n' "$out" | sed -nE 's/^Building ([^ ]+) from .*/\1/p')"; echo "RELEASE=$REL"
MIGRATE='2026-11-15-000300_CreateFormFeatureTables 2026-11-18-000100_EnsureMembershipSubscriptionColumns 2026-11-19-000100_CreateMembershipSubscriptions' bash scripts/ops/deploy/mymi-release.sh activate "$REL"
systemctl list-timers --all | grep -E 'mymi-membership-reminders' || echo "reminder timer not installed: sudo bash /apps/TBI/www/mymiwallet/current/scripts/ops/systemd/install-mymi-app-timers.sh"
sudo bash /apps/TBI/www/mymiwallet/current/scripts/ops/payments/mymi-paypal-env.sh production
```

PASS: `launch-check` shows no STOP except `FEATURE_MEMBERSHIP_PURCHASES is off`
(that is a WARN). Activate refuses if staging is not on the same commit.

## Step 3: open sales (G14, on or before Jan 1)

```bash
sudo bash /apps/TBI/www/mymiwallet/current/scripts/ops/payments/mymi-paypal-env.sh switch-on
```

Use `switch-on-monthly` instead to also offer auto-renew. It re-runs the
read-only check first and refuses on any STOP. Then the owner buys one
Starter pass on www.mymiwallet.com as a live smoke test and refunds it in
PayPal (see Refunds).

## Rollback

- Close sales now: `sudo bash /apps/TBI/www/mymiwallet/current/scripts/ops/payments/mymi-paypal-env.sh switch-off` (members keep paid time; webhooks still record renewals).
- Undo the last `.env` change: `... mymi-paypal-env.sh rollback production` (or `staging`).
- Code: `bash scripts/ops/deploy/mymi-release.sh rollback <previous release>` (no DB changes).
- Staging webhook opening: restore the `.bak-paypal-webhook-*` copy of the staging nginx site and `sudo systemctl reload nginx`.

## Refunds and disputes (manual for launch)

Refund in the PayPal dashboard. Then end the access it paid for: set that
member's `bf_users_subscriptions.expires_at` back by the refunded days (a
person does this; there is no automatic refund handling yet). Claims held for
review show as `review_*` or `unverified_*` in `launch-check`; check them daily
during launch week.

## After launch (not Jan 1 blockers)

- Webhook handling for `PAYMENT.CAPTURE.REFUNDED` / `PAYMENT.SALE.REFUNDED` so refunds end access automatically.
- Annual plans, promo codes with a server-side price, custom bundles with real fulfilment.

## Opening and closing sales day to day

From the live site folder, as the web user:

```bash
cd /apps/TBI/www/mymiwallet/current
sudo -u www-data php spark memberships:sales          # status: SALES=open|closed MONTHLY=on|off
sudo -u www-data php spark memberships:sales off      # close now (no approval)
sudo -u www-data php spark memberships:sales on       # launch check, then type APPROVE_MEMBERSHIP_SALES
sudo -u www-data php spark memberships:sales on --monthly
```

The command writes `writable/ops/membership-sales.json`, which wins over the
`FEATURE_MEMBERSHIP_*` lines in `.env` and takes effect on the next page load.
`memberships:sales reset` removes it so `.env` decides again; the
`mymi-paypal-env.sh switch-on|switch-off` script does that reset itself.
