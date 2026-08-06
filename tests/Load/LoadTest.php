<?php
// ============================================================
// tests/Load/LoadTest.php — scale the two hottest paths
//
// The review asked for load coverage on the search query at 50k
// rows and the match worker at 10k open items. These are disabled
// by default (and skip cleanly) because they seed tens of
// thousands of rows into the test database; opt in with:
//     RUN_LOAD_TESTS=1 vendor/bin/phpunit --testsuite load
// ============================================================

declare(strict_types=1);

require_once __DIR__ . '/../support/bootstrap.php';

final class LoadTest extends WebTestCase
{
    private int $finderId;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('RUN_LOAD_TESTS') !== '1') {
            $this->markTestSkipped('Set RUN_LOAD_TESTS=1 to run the heavy load tests.');
        }
        $this->finderId = (int)TestDb::pdo()->query("SELECT id FROM users WHERE email='student@aru.ac.tz'")->fetchColumn();
    }

    private function seedItems(int $count, callable $titleForRow): void
    {
        $pdo = TestDb::pdo();
        $pdo->exec("DELETE FROM items WHERE title LIKE 'LOAD_%'");
        $cat = (int)$pdo->query('SELECT id FROM categories ORDER BY id LIMIT 1')->fetchColumn();
        $loc = (int)$pdo->query('SELECT id FROM locations  ORDER BY id LIMIT 1')->fetchColumn();

        $chunk = 5000;
        for ($batch = 0; $batch < (int)ceil($count / $chunk); $batch++) {
            $rows = [];
            for ($i = $batch * $chunk; $i < min($count, ($batch + 1) * $chunk); $i++) {
                $rows[] = "(" . $this->finderId . ",'found',{$cat},{$loc},'" . $titleForRow($i) . "','load test item','" . date('Y-m-d') . "','open')";
            }
            $pdo->exec('INSERT INTO items (user_id,type,category_id,location_id,title,description,date_occurred,status) VALUES ' . implode(',', $rows));
        }
    }

    public function testSearchRendersWithinBoundsOverFiftyThousandRows(): void
    {
        $count = 50_000;
        $this->seedItems($count, static function (int $i): string {
            // ~1 in 10 rows matches so the query has real work to do.
            return 'LOAD_Item' . $i . (($i % 10 === 0) ? ' silver wallet' : ' generic object');
        });

        $c = new WebClient();
        $start = microtime(true);
        $r   = $c->get('/pages/browse.php?q=' . urlencode('wallet'));
        $elapsed = microtime(true) - $start;

        fwrite(STDERR, sprintf("\nSearch over %d rows: %.2fs (HTTP %d)\n", $count, $elapsed, $r['code']));

        $this->assertSame(200, $r['code']);
        $this->assertLessThan(15.0, $elapsed, 'search must stay responsive at scale');
    }

    public function testMatchWorkerScansTenThousandOpenItemsWithinBounds(): void
    {
        // Found pool owned by a DIFFERENT user so the worker's same-user
        // exclusion doesn't zero out the scan.
        $pdo = TestDb::pdo();
        $pdo->prepare("INSERT INTO users (full_name,email,password,role) VALUES (?,?,?,?)")
            ->execute(['Load Pool Owner', 'loadpool@aru.ac.tz', password_hash('TestPass@123', PASSWORD_DEFAULT), 'student']);
        $poolOwner = (int)$pdo->lastInsertId();

        // Silence the per-match notification + mailer side effects so we time
        // the worker's scan + scoring (the review's actual concern), not I/O.
        $pdo->prepare("INSERT INTO notification_preferences (user_id, in_app, email, whatsapp, potential_matches, claims_updates)
                       VALUES (?, 0, 0, 0, 0, 0)")->execute([$poolOwner]);
        $pdo->prepare("UPDATE notification_preferences SET in_app=0, email=0, whatsapp=0, potential_matches=0, claims_updates=0
                       WHERE user_id=?")->execute([$this->finderId]);

        $this->seedItemsForOwner(10_000, $poolOwner, static function (int $i): string {
            // ~1% of the pool matches, so the test measures scan+scoring cost;
            // dense matches would be dominated by per-match row writes.
            return 'LOAD_Device ' . $i . (($i % 100 === 0) ? ' silver phone' : '');
        });

        $cat = (int)$pdo->query('SELECT id FROM categories ORDER BY id LIMIT 1')->fetchColumn();
        $loc = (int)$pdo->query('SELECT id FROM locations  ORDER BY id LIMIT 1')->fetchColumn();

        $pdo->prepare(
            "INSERT INTO items (user_id,type,category_id,location_id,title,description,date_occurred,status)
         VALUES (?,?,?,?,?,?,?,?)"
        )->execute([$this->finderId, 'lost', $cat, $loc, 'My lost silver phone', 'silver phone lost near library', date('Y-m-d'), 'open']);
        $lostId = (int)$pdo->lastInsertId();

        $start = microtime(true);
        $matched = \match_item($pdo, $lostId);
        $elapsed = microtime(true) - $start;

        fwrite(STDERR, sprintf("\nMatch worker over 10k pool: %.2fs, %d matches found\n", $elapsed, $matched));
        $this->assertGreaterThan(0, $matched, 'worker should surface matches from a large pool');
        $this->assertLessThan(20.0, $elapsed, 'match worker must complete within bounds at scale');
    }

    private function seedItemsForOwner(int $count, int $ownerId, callable $titleForRow): void
    {
        $pdo = TestDb::pdo();
        $pdo->exec("DELETE FROM items WHERE title LIKE 'LOAD_%'");
        $cat = (int)$pdo->query('SELECT id FROM categories ORDER BY id LIMIT 1')->fetchColumn();
        $loc = (int)$pdo->query('SELECT id FROM locations  ORDER BY id LIMIT 1')->fetchColumn();

        $chunk = 5000;
        for ($batch = 0; $batch < (int)ceil($count / $chunk); $batch++) {
            $rows = [];
            for ($i = $batch * $chunk; $i < min($count, ($batch + 1) * $chunk); $i++) {
                $rows[] = "({$ownerId},'found',{$cat},{$loc},'" . $titleForRow($i) . "','load test item','" . date('Y-m-d') . "','open')";
            }
            $pdo->exec('INSERT INTO items (user_id,type,category_id,location_id,title,description,date_occurred,status) VALUES ' . implode(',', $rows));
        }
    }
}