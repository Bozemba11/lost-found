#!/usr/bin/env bash
# ============================================================
# tests/e2e_demo.sh — End-to-end demo over HTTP (curl + cookies)
#
# Walks the complete ARU Reunite flow the same way a browser
# would (sessions, CSRF, redirects, DB writes):
#
#   1. Student (Juma)  logs in          -> dashboard
#   2. Juma            reports LOST      -> success page
#   3. Security officer reports FOUND    -> success page
#   4. Match worker    drains queue      -> match_log + notifications
#   5. Juma            claims found item -> my_reports
#   6. Admin           approves claim    -> audit_log + notifications
#   7. Verify: item status, claim status, notifications, audit trail
#
# Prereqs: PHP dev server on :8090 serving the project root,
# MySQL running with schema imported. See README.
# ============================================================
set -u

BASE="http://127.0.0.1:8090"
# Override with PHP_BIN / MYSQL_BIN env vars on other machines.
PHP="${PHP_BIN:-/c/xampp_new/php/php.exe}"
MYSQL="${MYSQL_BIN:-/c/xampp_new/mysql/bin/mysql.exe}"
TMP="${E2E_TMP:-/tmp/e2e}"
mkdir -p "$TMP"
rm -f "$TMP"/*.jar "$TMP"/*.html

TODAY=$(date +%F)
PASS=0; FAIL=0

step() { echo; echo "============================================================"; echo "== $1"; echo "============================================================"; }
check() { # check <desc> <grep-pattern> <file>
  if grep -q -- "$2" "$3" 2>/dev/null; then
    echo "   [PASS] $1"; PASS=$((PASS+1))
  else
    echo "   [FAIL] $1  (missing: $2)"; FAIL=$((FAIL+1))
  fi
}
http() { # http <desc> <expected-code> <url> [jar]
  local desc="$1" want="$2" url="$3" jar="${4:-}"
  local code
  if [ -n "$jar" ]; then
    code=$(curl -s -b "$jar" -c "$jar" -L -o "$TMP/last.html" -w '%{http_code}' "$url")
  else
    code=$(curl -s -L -o "$TMP/last.html" -w '%{http_code}' "$url")
  fi
  if [ "$code" = "$want" ]; then
    echo "   [PASS] $desc (HTTP $code)"; PASS=$((PASS+1))
  else
    echo "   [FAIL] $desc (expected $want, got $code)"; FAIL=$((FAIL+1))
  fi
}
csrf() { sed -n 's/.*name="csrf_token" value="\([^"]*\)".*/\1/p' "$1" | head -1; }
login() { # login <jar> <email> <password>
  local jar="$1" email="$2" pass="$3" tok
  curl -s -c "$jar" -o "$TMP/login.html" "$BASE/auth/login.php"
  tok=$(csrf "$TMP/login.html")
  curl -s -b "$jar" -c "$jar" -L -o "$TMP/after_login.html" \
    --data-urlencode "csrf_token=$tok" \
    --data-urlencode "email=$email" \
    --data-urlencode "password=$pass" \
    --data-urlencode "redirect=" \
    "$BASE/auth/login.php"
}
dbq() { "$MYSQL" -u root -N -e "USE aru_lost_found; $1" 2>/dev/null; }

# ------------------------------------------------------------
step "1/7  Ensure Juma account (register, or login if exists) -> dashboard"
curl -s -c "$TMP/juma.jar" -o "$TMP/register.html" "$BASE/auth/register.php"
REG_CSRF=$(csrf "$TMP/register.html")
curl -s -b "$TMP/juma.jar" -c "$TMP/juma.jar" -L -o "$TMP/after_register.html" \
  --data-urlencode "csrf_token=$REG_CSRF" \
  --data-urlencode "full_name=Juma Mwakyusa" \
  --data-urlencode "email=juma.student@aru.ac.tz" \
  --data-urlencode "student_id=BSc-2023-0142" \
  --data-urlencode "password=TestPass@123" \
  --data-urlencode "password_confirm=TestPass@123" \
  "$BASE/auth/register.php"
if grep -q "already exists" "$TMP/after_register.html"; then
  echo "   [INFO] account exists — logging in"
  rm -f "$TMP/juma.jar"
  login "$TMP/juma.jar" "juma.student@aru.ac.tz" "TestPass@123"
  cp "$TMP/after_login.html" "$TMP/after_register.html"
fi
JUMA_ID=$(dbq "SELECT id FROM users WHERE email='juma.student@aru.ac.tz'")
echo "   [INFO] juma user id = ${JUMA_ID:-none}"
check "Juma reaches dashboard (welcome back)" "Welcome back" "$TMP/after_register.html"
http  "Dashboard responds for logged-in student" 200 "$BASE/pages/dashboard.php" "$TMP/juma.jar"

# ------------------------------------------------------------
step "2/7  Juma reports a LOST item"
curl -s -b "$TMP/juma.jar" -c "$TMP/juma.jar" -o "$TMP/lost_form.html" "$BASE/pages/report_lost.php"
LOST_CSRF=$(csrf "$TMP/lost_form.html")
curl -s -b "$TMP/juma.jar" -c "$TMP/juma.jar" -L -o "$TMP/lost_done.html" \
  --data-urlencode "csrf_token=$LOST_CSRF" \
  --data-urlencode "category_id=1" \
  --data-urlencode "location_id=1" \
  --data-urlencode "date_occurred=$TODAY" \
  --data-urlencode "title=Black iPhone 14 in blue case" \
  --data-urlencode "description=Black iPhone 14 with a dark blue silicone case and cracked screen protector, lost near the reading area in the Main Library" \
  --data-urlencode "contact_preference=phone" \
  --data-urlencode "contact_value=0712 345 678" \
  --data-urlencode "ownership_verification=IMEI ends in 8842, screen protector cracked at top-left corner" \
  "$BASE/pages/report_lost.php"
LOST_ID=$(dbq "SELECT id FROM items WHERE type='lost' ORDER BY id DESC LIMIT 1")
check "Lost report submitted (success page)" "submitted successfully" "$TMP/lost_done.html"
echo "   [INFO] lost item id = ${LOST_ID:-none}"

# ------------------------------------------------------------
step "3/7  Security officer reports a FOUND item"
login "$TMP/sec.jar" "security@aru.ac.tz" "${SECURITY_PASSWORD:?Set SECURITY_PASSWORD (same value used in database/install.php)}"
curl -s -b "$TMP/sec.jar" -c "$TMP/sec.jar" -o "$TMP/found_form.html" "$BASE/pages/report_found.php"
FOUND_CSRF=$(csrf "$TMP/found_form.html")
curl -s -b "$TMP/sec.jar" -c "$TMP/sec.jar" -L -o "$TMP/found_done.html" \
  --data-urlencode "csrf_token=$FOUND_CSRF" \
  --data-urlencode "category_id=1" \
  --data-urlencode "location_id=1" \
  --data-urlencode "date_occurred=$TODAY" \
  --data-urlencode "title=Found black iPhone 14 in blue case" \
  --data-urlencode "description=Found a black iPhone 14 in a dark blue silicone case with a cracked screen protector near the reading area of the Main Library" \
  --data-urlencode "custody=security_office" \
  --data-urlencode "contact_preference=phone" \
  --data-urlencode "contact_value=0712 999 888" \
  --data-urlencode "ownership_verification=Handed in at the security office" \
  "$BASE/pages/report_found.php"
FOUND_ID=$(dbq "SELECT id FROM items WHERE type='found' ORDER BY id DESC LIMIT 1")
check "Found report submitted (success page)" "published successfully" "$TMP/found_done.html"
echo "   [INFO] found item id = ${FOUND_ID:-none}"

# ------------------------------------------------------------
step "4/7  Run match worker -> potential match recorded"
"$PHP" api/process_matches.php
MATCH_CNT=$(dbq "SELECT COUNT(*) FROM match_log")
NOTIF_CNT=$(dbq "SELECT COUNT(*) FROM notifications WHERE user_id=$JUMA_ID")
echo "   [INFO] match_log rows = $MATCH_CNT, Juma notifications = $NOTIF_CNT"
[ "$MATCH_CNT" -ge 1 ] && { echo "   [PASS] match recorded"; PASS=$((PASS+1)); } || { echo "   [FAIL] no match recorded"; FAIL=$((FAIL+1)); }

# ------------------------------------------------------------
step "5/7  Juma claims the found item"
curl -s -b "$TMP/juma.jar" -c "$TMP/juma.jar" -o "$TMP/claim_form.html" "$BASE/pages/item_detail.php?id=$FOUND_ID"
CLAIM_CSRF=$(csrf "$TMP/claim_form.html")
check "Juma sees the claim form" "Submit a Claim" "$TMP/claim_form.html"
curl -s -b "$TMP/juma.jar" -c "$TMP/juma.jar" -L -o "$TMP/claim_done.html" \
  --data-urlencode "csrf_token=$CLAIM_CSRF" \
  --data-urlencode "submit_claim=1" \
  --data-urlencode "proof_description=This is my iPhone 14 with the distinctive cracked screen protector in the top-left corner and the dark blue silicone case. My IMEI ends in 8842 and I lost it near the reading area this week." \
  "$BASE/pages/item_detail.php?id=$FOUND_ID"
CLAIM_ID=$(dbq "SELECT id FROM claims ORDER BY id DESC LIMIT 1")
CLAIM_STATUS=$(dbq "SELECT status FROM claims WHERE id=$CLAIM_ID")
echo "   [INFO] claim id = ${CLAIM_ID:-none}, status = $CLAIM_STATUS"
check "Juma redirected to my reports" "my reports\|My Reports" "$TMP/claim_done.html"

# ------------------------------------------------------------
step "6/7  Admin approves the claim"
login "$TMP/admin.jar" "admin@aru.ac.tz" "${ADMIN_PASSWORD:?Set ADMIN_PASSWORD (same value used in database/install.php)}"
curl -s -b "$TMP/admin.jar" -c "$TMP/admin.jar" -o "$TMP/admin_dash.html" "$BASE/admin/dashboard.php"
ADMIN_CSRF=$(csrf "$TMP/admin_dash.html")
check "Admin sees pending claim on dashboard" "Approve" "$TMP/admin_dash.html"
curl -s -b "$TMP/admin.jar" -c "$TMP/admin.jar" -L -o "$TMP/approve_done.html" \
  --data-urlencode "csrf_token=$ADMIN_CSRF" \
  --data-urlencode "action=approve" \
  --data-urlencode "claim_id=$CLAIM_ID" \
  "$BASE/admin/dashboard.php"

# ------------------------------------------------------------
step "7/7  Verify final state"
NEW_STATUS=$(dbq "SELECT status FROM claims WHERE id=$CLAIM_ID")
ITEM_STATUS=$(dbq "SELECT status FROM items WHERE id=$FOUND_ID")
REF=$(dbq "SELECT reference_code FROM claims WHERE id=$CLAIM_ID")
AUDIT=$(dbq "SELECT COUNT(*) FROM audit_log WHERE entity_type='claim' AND entity_id=$CLAIM_ID AND action='approve'")
JUMA_NOTIFS=$(dbq "SELECT message FROM notifications WHERE user_id=$JUMA_ID ORDER BY id DESC LIMIT 3")
echo "   [INFO] claim status = $NEW_STATUS, item status = $ITEM_STATUS, ref = $REF, audit entries = $AUDIT"
echo "   [INFO] Juma's latest notifications:"
echo "$JUMA_NOTIFS" | sed 's/^/      - /'
[ "$NEW_STATUS" = "approved" ] && { echo "   [PASS] claim approved"; PASS=$((PASS+1)); } || { echo "   [FAIL] claim not approved"; FAIL=$((FAIL+1)); }
[ "$ITEM_STATUS" = "claimed" ] && { echo "   [PASS] item marked claimed"; PASS=$((PASS+1)); } || { echo "   [FAIL] item not claimed"; FAIL=$((FAIL+1)); }
[ "$AUDIT" -ge 1 ] && { echo "   [PASS] audit trail written"; PASS=$((PASS+1)); } || { echo "   [FAIL] audit trail missing"; FAIL=$((FAIL+1)); }

# Juma's notifications page shows the match + approval
curl -s -b "$TMP/juma.jar" -c "$TMP/juma.jar" -o "$TMP/juma_notifs.html" "$BASE/pages/notifications.php"
check "Juma's notifications page lists the match alert" "Possible match" "$TMP/juma_notifs.html"
check "Juma's notifications page lists the claim approval" "approved" "$TMP/juma_notifs.html"

# ------------------------------------------------------------
echo
echo "============================================================"
echo "E2E DEMO RESULT: $PASS passed, $FAIL failed"
echo "============================================================"
[ "$FAIL" -eq 0 ] && exit 0 || exit 1
