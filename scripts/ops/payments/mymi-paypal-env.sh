#!/usr/bin/env bash
# MyMI paid memberships: PayPal keys, plans, webhook and sales switches.
#
#   sudo bash mymi-paypal-env.sh staging       # sandbox keys, plans, webhook; switches ON (staging only)
#   sudo bash mymi-paypal-env.sh production    # live keys, plans, webhook; switches untouched (stay OFF)
#   sudo bash mymi-paypal-env.sh switch-on     # production: open sales (types APPROVE_MEMBERSHIP_SALES)
#   sudo bash mymi-paypal-env.sh switch-on-monthly  # production: also offer monthly auto-renew
#   sudo bash mymi-paypal-env.sh switch-off    # production: close sales again (no approval needed)
#   Day to day, the same switch is: sudo -u www-data php spark memberships:sales [status|on|off]
#   (a switch file that wins over .env; switch-on/switch-off here reset it so the two never disagree)
#   sudo bash mymi-paypal-env.sh rollback staging|production  # restore .env from before the last run
#
# Keys are typed at the prompt (the secret is hidden) and never printed or
# logged. An empty answer keeps the value already in .env. Every run backs up
# shared/.env to .env.bak-paypal-<UTC time> first, keeps the file's owner and
# mode, and ends with the read-only `php spark memberships:launch-check`.
# PayPal plans are created with `php spark memberships:paypal-setup`, which
# reuses plans and the webhook that already exist, so a rerun is safe.
set -u

MODE="${1:-}"; ARG="${2:-}"
STG_BASE="/apps/TBI/www/mymiwallet-staging"
PROD_BASE="/apps/TBI/www/mymiwallet"

stop() { echo "STOP: $*"; echo "SEMANTIC_RESULT=BLOCKED_SAFETY"; exit 2; }
[ "$(id -u)" -eq 0 ] || stop "run with sudo"

case "$MODE" in
  staging) BASE="$STG_BASE" ;;
  production|switch-on|switch-on-monthly|switch-off) BASE="$PROD_BASE" ;;
  rollback)
    case "$ARG" in staging) BASE="$STG_BASE" ;; production) BASE="$PROD_BASE" ;; *) stop "usage: sudo bash $0 rollback staging|production" ;; esac ;;
  *) sed -n '2,16p' "$0"; exit 1 ;;
esac

ENV_FILE="$BASE/shared/.env"
[ -f "$ENV_FILE" ] || stop "no .env at $ENV_FILE"
case "$(readlink -f "$ENV_FILE")" in "$BASE"/*) ;; *) stop "$ENV_FILE resolves outside $BASE" ;; esac
[ -d "$BASE/current" ] || stop "no current release at $BASE/current"
WR_USER="$(stat -c %U "$BASE/shared/writable")"
spark() { (cd "$BASE/current" && sudo -u "$WR_USER" php spark "$@"); }

if [ "$MODE" = "rollback" ]; then
  last="$(ls -1 "$ENV_FILE".bak-paypal-* 2>/dev/null | grep -v '\.used$' | sort | tail -1)"
  [ -n "$last" ] || stop "no .env.bak-paypal-* backup to restore"
  cat "$last" > "$ENV_FILE"
  mv "$last" "$last.used"
  echo "PASS: restored $last into $ENV_FILE"
  spark memberships:launch-check
  echo "SEMANTIC_RESULT=PASS"
  exit 0
fi

envget() { sed -nE "s/^[[:space:]]*$1[[:space:]]*=[[:space:]]*[\"']?([^\"']*)[\"']?[[:space:]]*$/\1/p" "$ENV_FILE" | tail -1; }

# set_keys KEY=value ...  (replaces an existing line or appends one)
set_keys() {
  local backup tmp kv k
  backup="$ENV_FILE.bak-paypal-$(date -u +%Y%m%dT%H%M%SZ)"
  cp -p "$ENV_FILE" "$backup" || stop "could not back up $ENV_FILE"
  echo "backup: $backup"
  tmp="$(mktemp)"; chmod 600 "$tmp"
  cp "$ENV_FILE" "$tmp"
  for kv in "$@"; do
    k="${kv%%=*}"
    grep -vE "^[[:space:]]*$k[[:space:]]*=" "$tmp" > "$tmp.next"; mv "$tmp.next" "$tmp"
    printf '%s\n' "$kv" >> "$tmp"
    echo "  set $k"
  done
  cat "$tmp" > "$ENV_FILE"   # keeps owner and mode of the existing file
  rm -f "$tmp"
}

approve() {
  local word
  read -r -p "Type $1 to continue (anything else stops): " word < /dev/tty
  [ "$word" = "$1" ] || stop "not approved; nothing changed"
}

ask_keys() { # ask_keys sandbox|live
  local id secret merchant pairs=()
  echo "PayPal $1 REST app keys (developer.paypal.com > Apps & Credentials > $1). Enter keeps the current value."
  read -r -p "Client ID: " id < /dev/tty
  read -r -s -p "Secret (hidden): " secret < /dev/tty; echo
  read -r -p "Merchant ID of the business account that receives the money: " merchant < /dev/tty
  [ -n "$id" ] && pairs+=("PAYPAL_REST_CLIENT_ID=$id")
  [ -n "$secret" ] && pairs+=("PAYPAL_REST_SECRET=$secret")
  [ -n "$merchant" ] && pairs+=("PAYPAL_MERCHANT_ID=$merchant")
  KEY_PAIRS=("${pairs[@]}")
}

merge_paypal_ids() { # runs paypal-setup and stores the plan and webhook ids it prints
  local out lines
  out="$(spark memberships:paypal-setup --apply "$@" --env-only)"; local rc=$?
  lines="$(printf '%s\n' "$out" | grep -E '^(PAYPAL_PLAN_ID_[A-Z0-9]+|PAYPAL_WEBHOOK_ID)=[A-Za-z0-9-]+$' || true)"
  if [ "$rc" -ne 0 ] || [ -z "$lines" ]; then
    printf '%s\n' "$out" | grep -vE '^(PAYPAL_REST_SECRET)' | tail -20
    echo "WARN: PayPal plan/webhook setup did not finish (rc=$rc); keys are saved, rerun this step after fixing the line above"
    return 1
  fi
  # shellcheck disable=SC2086
  set_keys $lines
}

case "$MODE" in
  staging)
    ask_keys sandbox
    set_keys "${KEY_PAIRS[@]}" "PAYPAL_REST_MODE=sandbox" "FEATURE_MEMBERSHIP_PURCHASES=true" "FEATURE_MEMBERSHIP_SUBSCRIPTIONS=true"
    merge_paypal_ids --webhook-url "https://staging.mymiwallet.com/API/PayPal/Webhook"
    spark memberships:launch-check --expect-open --expect-monthly --webhook-url "https://staging.mymiwallet.com/API/PayPal/Webhook"
    ;;
  production)
    echo "This writes LIVE PayPal keys to $ENV_FILE and creates live monthly plans and the webhook at PayPal."
    echo "Sales stay closed: FEATURE_MEMBERSHIP_* switches are not touched."
    approve APPROVE_PAYPAL_LIVE_KEYS
    ask_keys live
    [ "$(envget FEATURE_MEMBERSHIP_PURCHASES)" = "true" ] && echo "NOTE: FEATURE_MEMBERSHIP_PURCHASES is already true here"
    set_keys "${KEY_PAIRS[@]}" "PAYPAL_REST_MODE=live"
    merge_paypal_ids --live --webhook-url "https://www.mymiwallet.com/API/PayPal/Webhook"
    spark memberships:launch-check --webhook-url "https://www.mymiwallet.com/API/PayPal/Webhook"
    ;;
  switch-on|switch-on-monthly)
    echo "Pre-check (read-only):"
    if ! spark memberships:launch-check --webhook-url "https://www.mymiwallet.com/API/PayPal/Webhook"; then
      stop "launch check has STOP lines; sales stay closed"
    fi
    [ "$(envget PAYPAL_REST_MODE)" = "live" ] || stop "PAYPAL_REST_MODE is not live; sales stay closed"
    echo "This opens paid membership sales on www.mymiwallet.com with real money."
    approve APPROVE_MEMBERSHIP_SALES
    # .env decides from here: drop any `memberships:sales` switch file so it cannot disagree.
    spark memberships:sales reset >/dev/null || stop "could not remove the memberships:sales switch file"
    if [ "$MODE" = "switch-on-monthly" ]; then
      set_keys "FEATURE_MEMBERSHIP_PURCHASES=true" "FEATURE_MEMBERSHIP_SUBSCRIPTIONS=true"
      spark memberships:launch-check --expect-open --expect-monthly --webhook-url "https://www.mymiwallet.com/API/PayPal/Webhook"
    else
      set_keys "FEATURE_MEMBERSHIP_PURCHASES=true" "FEATURE_MEMBERSHIP_SUBSCRIPTIONS=false"
      spark memberships:launch-check --expect-open --webhook-url "https://www.mymiwallet.com/API/PayPal/Webhook"
    fi
    ;;
  switch-off)
    set_keys "FEATURE_MEMBERSHIP_PURCHASES=false" "FEATURE_MEMBERSHIP_SUBSCRIPTIONS=false"
    spark memberships:sales off >/dev/null || stop "could not write the memberships:sales switch file; check sales with: sudo -u $WR_USER php spark memberships:sales"
    echo "PASS: membership sales closed. Existing members keep the time they paid for; PayPal keeps billing live subscriptions, and their webhook payments are still recorded."
    ;;
esac
echo "SEMANTIC_RESULT=PASS"
