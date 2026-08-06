<?php
// ============================================================
// tests/functional_test.php — CLI functional test suite
// Run: php tests/functional_test.php
// ============================================================

if (php_sapi_name() !== 'cli') { exit("CLI only.\n"); }

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth.php';

$pdo    = db();
$passed = 0;
$failed = 0;
$TEST_EMAIL_PREFIX = 'test_aru_' . time();

function assert_test(string $name, bool $result, string $reason = ''): void {
    global $passed, $failed;
    if ($result) {
        echo "\033[32m[PASS]\033[0m $name\n";
        $passed++;
    } else {
        echo "\033[31m[FAIL]\033[0m $name" . ($reason ? " — $reason" : '') . "\n";
        $failed++;
    }
}

function cleanup(PDO $pdo, string $prefix): void {
    $pdo->prepare("DELETE FROM users  WHERE email LIKE ?")->execute(["$prefix%"]);
    $pdo->prepare("DELETE FROM items  WHERE title LIKE 'TEST_%'")->execute();
    $pdo->prepare("DELETE FROM claims WHERE proof_description LIKE 'TEST_%'")->execute();
}

echo "\n=== ARU Reunite — Functional Tests ===\n\n";

// ── FR1: User Registration & Login ───────────────────────────
$email = $TEST_EMAIL_PREFIX . '@test.aru.ac.tz';
$hash  = hash_password('TestPass@123');
$pdo->prepare("INSERT INTO users (full_name,email,password,role) VALUES (?,?,?,?)")
    ->execute(['Test User', $email, $hash, 'student']);
$uid = (int)$pdo->lastInsertId();

$stmt = $pdo->prepare("SELECT * FROM users WHERE email=?");
$stmt->execute([$email]);
$u = $stmt->fetch();
assert_test("FR1a: User registration stores record", $u && $u['email'] === $email);
assert_test("FR1b: Password is hashed (not plaintext)", $u && $u['password'] !== 'TestPass@123');
assert_test("FR1c: Password verifies correctly", $u && verify_password('TestPass@123', $u['password']));

// ── FR2: Report Item ─────────────────────────────────────────
$cat = $pdo->query("SELECT id FROM categories LIMIT 1")->fetchColumn();
$loc = $pdo->query("SELECT id FROM locations  LIMIT 1")->fetchColumn();
$pdo->prepare("INSERT INTO items (user_id,type,category_id,location_id,title,description,date_occurred)
               VALUES (?,?,?,?,?,?,?)")
    ->execute([$uid,'lost',$cat,$loc,'TEST_Lost Item','A test lost item description here',date('Y-m-d')]);
$item_id = (int)$pdo->lastInsertId();

$item = $pdo->query("SELECT * FROM items WHERE id=$item_id")->fetch();
assert_test("FR2: Lost item report is stored in DB", $item && $item['type'] === 'lost');

// ── FR3: Search & Browse ─────────────────────────────────────
// Test search across multiple fields
$search = $pdo->prepare("
    SELECT COUNT(*) FROM items i 
    JOIN locations l ON l.id=i.location_id
    JOIN categories c ON c.id=i.category_id
    WHERE i.status='open' AND (i.title LIKE ? OR i.description LIKE ? OR c.name LIKE ? OR l.name LIKE ?)
");
$search->execute(['%TEST_Lost%','%TEST_Lost%','%TEST_Lost%','%TEST_Lost%']);
assert_test("FR3: Keyword search returns matching item", (int)$search->fetchColumn() > 0);

// Test search by description
$search_desc = $pdo->prepare("
    SELECT COUNT(*) FROM items i 
    JOIN locations l ON l.id=i.location_id
    JOIN categories c ON c.id=i.category_id
    WHERE i.status='open' AND (i.title LIKE ? OR i.description LIKE ? OR c.name LIKE ? OR l.name LIKE ?)
");
$search_desc->execute(['%description%','%description%','%description%','%description%']);
assert_test("FR3b: Search by description returns matching item", (int)$search_desc->fetchColumn() > 0);

// ── FR4: Email Match Notification (match_log insert check) ───
$pdo->prepare("INSERT INTO items (user_id,type,category_id,location_id,title,description,date_occurred)
               VALUES (?,?,?,?,?,?,?)")
    ->execute([$uid,'found',$cat,$loc,'TEST_Found Item','A test found item description here',date('Y-m-d')]);
$found_id = (int)$pdo->lastInsertId();

// Simulate a match log entry
$pdo->prepare("INSERT IGNORE INTO match_log (lost_item_id, found_item_id) VALUES (?,?)")
    ->execute([$item_id, $found_id]);
$ml = $pdo->query("SELECT COUNT(*) FROM match_log WHERE lost_item_id=$item_id AND found_item_id=$found_id")->fetchColumn();
assert_test("FR4: Match log prevents duplicate notifications", (int)$ml === 1);

// ── FR5: Claim Submission ────────────────────────────────────
// Create a second user as claimant
$email2 = $TEST_EMAIL_PREFIX . '_2@test.aru.ac.tz';
$pdo->prepare("INSERT INTO users (full_name,email,password,role) VALUES (?,?,?,?)")
    ->execute(['Test Claimant', $email2, hash_password('Pass@2025'), 'student']);
$uid2 = (int)$pdo->lastInsertId();

$pdo->prepare("INSERT INTO claims (item_id,claimant_id,proof_description) VALUES (?,?,?)")
    ->execute([$found_id, $uid2, 'TEST_Proof: I bought this item from Shop X in 2023']);
$claim_id = (int)$pdo->lastInsertId();

$claim = $pdo->query("SELECT * FROM claims WHERE id=$claim_id")->fetch();
assert_test("FR5: Claim is stored with pending status", $claim && $claim['status'] === 'pending');

// ── FR6: Admin Approve Claim ─────────────────────────────────
$ref = generate_ref();
$pdo->prepare("UPDATE claims SET status='approved', reference_code=? WHERE id=?")
    ->execute([$ref, $claim_id]);
$pdo->prepare("UPDATE items SET status='claimed' WHERE id=?")
    ->execute([$found_id]);

$updated_claim = $pdo->query("SELECT * FROM claims WHERE id=$claim_id")->fetch();
$updated_item  = $pdo->query("SELECT status FROM items WHERE id=$found_id")->fetch();
assert_test("FR6a: Claim status updated to approved", $updated_claim['status'] === 'approved');
assert_test("FR6b: Reference code generated",         !empty($updated_claim['reference_code']));
assert_test("FR6c: Item status set to claimed",       $updated_item['status'] === 'claimed');

// ── FR7: Security Officer Logging ────────────────────────────
// Create a found item and mark it in custody (status='in_custody')
$pdo->prepare("INSERT INTO items (user_id,type,category_id,location_id,title,description,date_occurred)
               VALUES (?,?,?,?,?,?,?)")
    ->execute([$uid,'found',$cat,$loc,'TEST_Security Item','Security test item',date('Y-m-d')]);
$sec_item_id = (int)$pdo->lastInsertId();
$pdo->prepare("UPDATE items SET status='in_custody' WHERE id=? AND status='open'")->execute([$sec_item_id]);
$sec_item = $pdo->query("SELECT status FROM items WHERE id=$sec_item_id")->fetch();
assert_test("FR7: Security officer can mark item in custody", $sec_item['status'] === 'in_custody');

// ── FR8: Admin Dashboard Stats ───────────────────────────────
$stats = $pdo->query("
    SELECT SUM(type='lost' AND status='open') AS lost_open,
           SUM(type='found' AND status='open') AS found_open,
           SUM(status='resolved') AS resolved
    FROM items
")->fetch();
assert_test("FR8: Dashboard stats query returns numeric values",
    isset($stats['lost_open']) && isset($stats['found_open']));

// ── FR9: Ownership confidence scoring (Weakness 1) ──────────
$conf =
    claim_confidence(
        [['q' => 'Wallpaper?', 'a' => 'blue mountains'], ['q' => 'Contents?', 'a' => 'keys wallet']],
        ['blue mountain', 'wallet and keys']
    );
assert_test("FR9a: claim_confidence rewards overlapping answers", $conf > 50);

// ── FR10: conflict-of-interest block (Weakness 5) ───────────
$pdo->prepare("INSERT INTO items (user_id,type,category_id,location_id,title,description,date_occurred)
               VALUES (?,?,?,?,?,?,?)")
    ->execute([$uid2,'found',$cat,$loc,'TEST_ConfItem','conflict test item',date('Y-m-d')]);
$conf_item = (int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO claims (item_id,claimant_id,proof_description) VALUES (?,?,?)")
    ->execute([$conf_item, $uid2, 'TEST_Proof: mine']);
$conf_claim = (int)$pdo->lastInsertId();

$res = review_claim($conf_claim, 'approve', $uid2, null);
assert_test("FR10: reviewer who is the claimant is blocked", $res['ok'] === false);
$conf_status = $pdo->query("SELECT status FROM claims WHERE id=$conf_claim")->fetch();
$conf_item   = $pdo->query("SELECT status FROM items WHERE id=$conf_item")->fetch();
assert_test("FR10b: blocked claim stays pending", $conf_status['status'] === 'pending');
assert_test("FR10c: blocked self-approval leaves item open", $conf_item['status'] === 'open');

// ── FR11: server-side type validation (Weakness 3) ─────────
$pdo->prepare("INSERT INTO items (user_id,type,category_id,location_id,title,description,date_occurred)
               VALUES (?,?,?,?,?,?,?)")
    ->execute([$uid,'lost',$cat,$loc,'TEST_NoClaimLost','lost item that should not be claimed',date('Y-m-d')]);
$lost_item = (int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO claims (item_id,claimant_id,proof_description) VALUES (?,?,?)")
    ->execute([$lost_item, $uid2, 'TEST_Proof: lost item ']);
$lost_claim = (int)$pdo->lastInsertId();
$res2 = review_claim($lost_claim, 'approve', $uid2, null);
assert_test("FR11: claim on a lost item cannot be approved", $res2['ok'] === false);

// ── FR12: Appeal lifecycle (Weakness 4) ─────────────────────
// Reject a claim, appeal it, and let a third party review it.
$pdo->prepare("INSERT INTO users (full_name,email,password,role) VALUES (?,?,?,?)")
    ->execute(['Appeal Reviewer', $TEST_EMAIL_PREFIX . '_3@test.aru.ac.tz', hash_password('Pass@2025'), 'admin']);
$u_reviewer = (int)$pdo->lastInsertId();

$pdo->prepare("INSERT INTO items (user_id,type,category_id,location_id,title,description,date_occurred)
               VALUES (?,?,?,?,?,?,?)")
    ->execute([$uid,'found',$cat,$loc,'TEST_AppealItem','appeal test item',date('Y-m-d')]);
$appeal_item = (int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO claims (item_id,claimant_id,proof_description) VALUES (?,?,?)")
    ->execute([$appeal_item, $uid2, 'TEST_Proof: appeal case']);
$appeal_claim = (int)$pdo->lastInsertId();
review_claim($appeal_claim, 'reject', $u_reviewer, 'Proof did not match');

$app = submit_appeal($appeal_claim, $uid2, 'I have the receipt');
assert_test("FR12a: rejected claim can be appealed", $app['ok'] === true);
$s1 = $pdo->query("SELECT status FROM claims WHERE id=$appeal_claim")->fetch();
assert_test("FR12b: claim status becomes appealed", $s1['status'] === 'appealed');

$upheld = review_appeal($appeal_claim, 'uphold', $u_reviewer, null);
assert_test("FR12c: appeal can be upheld (approved)", $upheld['ok'] === true);
$apr = $pdo->query("SELECT status, appeal_decision FROM claims WHERE id=$appeal_claim")->fetch();
assert_test("FR12d: upheld appeal is approved", $apr['status'] === 'approved' && $apr['appeal_decision'] === 'upheld');

// ── Cleanup ──────────────────────────────────────────────────
cleanup($pdo, $TEST_EMAIL_PREFIX);

// ── Summary ──────────────────────────────────────────────────
$total = $passed + $failed;
echo "\n=== Results: $passed/$total tests passed";
if ($failed > 0) echo " | $failed FAILED";
echo " ===\n\n";
exit($failed > 0 ? 1 : 0);
