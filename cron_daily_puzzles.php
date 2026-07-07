<?php
/**
 * Script cron - Selecteaza 5 probleme zilnice per categorie + importa probleme noi din YACPDB
 *
 * Configureaza in crontab (la 02:00 GMT zilnic):
 *   0 2 * * * /usr/local/bin/php /home/sahclubdrobeta/public_html/solving/cron_daily_puzzles.php
 */

require_once __DIR__ . '/lib/puzzle_helpers.php';

define('DB_HOST', 'localhost');
define('DB_NAME', 'sahclubdrobeta_solving');
define('DB_USER', 'sahclubdrobeta_solving');
define('DB_PASS', 'solving2026');

// Categorii (identice cu config.php)
$CATEGORIES = [
    'mat2' => ['name' => 'Mat in 2', 'yacpdb_query' => 'Stip(%22%232%22)', 'side_to_move' => 'w', 'puzzles_per_day' => 5],
    'mat3' => ['name' => 'Mat in 3', 'yacpdb_query' => 'Stip(%22%233%22)', 'side_to_move' => 'w', 'puzzles_per_day' => 5],
    'matn' => ['name' => 'Mat in n', 'yacpdb_query' => 'Stip(%22%234%22)', 'side_to_move' => 'w', 'puzzles_per_day' => 5],
    'study' => ['name' => 'Studii', 'yacpdb_query' => 'Stip(%22%3D%22)%20OR%20Stip(%22Win%22)', 'side_to_move' => 'w', 'puzzles_per_day' => 5],
    'helpmate' => ['name' => 'Helpmate', 'yacpdb_query' => 'Stip(%22h%232%22)', 'side_to_move' => 'b', 'puzzles_per_day' => 5],
    'selfmate' => ['name' => 'Selfmate', 'yacpdb_query' => 'Stip(%22s%232%22)', 'side_to_move' => 'w', 'puzzles_per_day' => 5],
];

$isCli = php_sapi_name() === 'cli';
if (!$isCli) {
    header('Content-Type: text/plain; charset=utf-8');
}

function out($msg) {
    echo date('[Y-m-d H:i:s] ') . $msg . "\n";
    flush();
}

try {
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
        DB_USER, DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
} catch (PDOException $e) {
    die("Eroare DB: " . $e->getMessage() . "\n");
}

// Suport pentru categorie individuala (evita timeout)
if ($isCli) {
    $catFilter = $argv[1] ?? null;
} else {
    $catFilter = $_GET['cat'] ?? null;
}

$toProcess = $CATEGORIES;
if ($catFilter) {
    if (!isset($CATEGORIES[$catFilter])) {
        die("Categorie necunoscuta: $catFilter\n");
    }
    $toProcess = [$catFilter => $CATEGORIES[$catFilter]];
}

// Data de azi (UTC)
$today = gmdate('Y-m-d');

out("=== Selectie Probleme Zilnice pentru $today ===");

$totalSelected = 0;

foreach ($toProcess as $cat => $info) {
    $puzzlesPerDay = $info['puzzles_per_day'];

    out("--- Categoria: {$info['name']} ($cat) ---");

    // Verifica daca exista deja probleme pentru azi in aceasta categorie
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM daily_puzzles WHERE puzzle_date = ? AND category = ?');
    $stmt->execute([$today, $cat]);
    if ((int)$stmt->fetchColumn() > 0) {
        out("  Problemele pentru $cat sunt deja selectate. Skip.");
        continue;
    }

    // Verifica cate probleme neutilizate avem in aceasta categorie
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM puzzles WHERE category = ? AND used = 0');
    $stmt->execute([$cat]);
    $available = (int)$stmt->fetchColumn();
    out("  Probleme disponibile (neutilizate): $available");

    // Daca avem mai putin de 10, importa mai multe din YACPDB
    if ($available < $puzzlesPerDay * 2) {
        out("  Putine probleme disponibile, import din YACPDB...");
        $imported = importFromYACPDB($pdo, $cat, $info['yacpdb_query'], $info['side_to_move'], 50);
        out("  Importate $imported probleme noi.");

        $stmt = $pdo->prepare('SELECT COUNT(*) FROM puzzles WHERE category = ? AND used = 0');
        $stmt->execute([$cat]);
        $available = (int)$stmt->fetchColumn();
        out("  Probleme disponibile dupa import: $available");
    }

    if ($available < $puzzlesPerDay) {
        // Reseteaza marcajul 'used' pentru aceasta categorie
        out("  Resetez marcajul 'used' pentru categoria $cat...");
        $stmt = $pdo->prepare('UPDATE puzzles SET used = 0 WHERE category = ?');
        $stmt->execute([$cat]);
    }

    // Selecteaza N probleme random neutilizate din aceasta categorie
    $limit = (int)$puzzlesPerDay;
    $stmt = $pdo->prepare("SELECT id FROM puzzles WHERE category = ? AND used = 0 ORDER BY RAND() LIMIT $limit");
    $stmt->execute([$cat]);
    $puzzleIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

    if (count($puzzleIds) < $puzzlesPerDay) {
        out("  EROARE: Nu sunt suficiente probleme in categoria $cat! (gasit " . count($puzzleIds) . ", nevoie de $puzzlesPerDay)");
        continue;
    }

    // Insereaza problemele zilei
    $insertStmt = $pdo->prepare('INSERT INTO daily_puzzles (puzzle_date, category, puzzle_id, puzzle_order) VALUES (?, ?, ?, ?)');
    $markUsed = $pdo->prepare('UPDATE puzzles SET used = 1 WHERE id = ?');

    foreach ($puzzleIds as $i => $pid) {
        $insertStmt->execute([$today, $cat, $pid, $i + 1]);
        $markUsed->execute([$pid]);
        out("  Problema " . ($i + 1) . ": puzzle_id=$pid");
    }

    $totalSelected += count($puzzleIds);
    out("  OK: $puzzlesPerDay probleme selectate pentru $cat");
}

out("=== Selectie completa: $totalSelected probleme totale pentru $today ===");

// =============================================
// Cleanup
// =============================================
$cleanupDate = gmdate('Y-m-d', strtotime('-30 days'));
out("--- Cleanup ---");

// Sterge daily_answers mai vechi de 30 zile (nu mai sunt necesare)
$stmt = $pdo->prepare('DELETE FROM daily_answers WHERE session_id IN (SELECT id FROM daily_sessions WHERE session_date < ?)');
$stmt->execute([$cleanupDate]);
out("  Sterse: " . $stmt->rowCount() . " daily_answers (>30 zile)");

// daily_sessions - PASTREAZA permanent pentru all-time leaderboard
out("  daily_sessions pastrate permanent (all-time leaderboard)");

// Sterge daily_puzzles mai vechi de 30 zile
$stmt = $pdo->prepare('DELETE FROM daily_puzzles WHERE puzzle_date < ?');
$stmt->execute([$cleanupDate]);
out("  Sterse: " . $stmt->rowCount() . " daily_puzzles (>30 zile)");

out("=== Cleanup complet ===");

// =============================================
// Genereaza probleme Blitz (25 x mat2)
// =============================================
out("--- Generare Blitz pentru $today ---");

$stmt = $pdo->prepare('SELECT COUNT(*) FROM blitz_daily WHERE blitz_date = ?');
$stmt->execute([$today]);
if ((int)$stmt->fetchColumn() >= 25) {
    out("Blitz: problemele sunt deja generate. Skip.");
} else {
    // Sterge puzzles blitz din ziua anterioara (nu raman in DB)
    $stmt = $pdo->query("DELETE FROM puzzles WHERE category = 'blitz'");
    out("Blitz: sterse " . $stmt->rowCount() . " puzzles vechi din categoria blitz");

    // Importa 25 probleme mat2 noi din YACPDB in categoria 'blitz' (pool separat de mat2)
    out("Blitz: import 25 probleme mat2 noi din YACPDB...");
    $imported = importFromYACPDB($pdo, 'blitz', 'Stip(%22%232%22)', 'w', 35);
    out("Blitz: importate $imported probleme noi");

    // Selecteaza 25 din pool-ul blitz proaspat importat
    $stmt = $pdo->query("SELECT id FROM puzzles WHERE category = 'blitz' ORDER BY RAND() LIMIT 25");
    $blitzIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

    if (count($blitzIds) < 25) {
        out("Blitz EROARE: Nu sunt suficiente probleme blitz (gasit " . count($blitzIds) . ")");
    } else {
        $insertBlitz = $pdo->prepare('INSERT IGNORE INTO blitz_daily (blitz_date, puzzle_id, puzzle_order) VALUES (?, ?, ?)');
        foreach ($blitzIds as $i => $pid) {
            $insertBlitz->execute([$today, $pid, $i + 1]);
        }
        out("Blitz: generate 25 probleme pentru $today");
    }
}

// Cleanup blitz
// blitz_answers - sterge raspunsurile vechi (nu mai sunt necesare dupa zi)
$stmt = $pdo->prepare('DELETE FROM blitz_answers WHERE session_id IN (SELECT id FROM blitz_sessions WHERE blitz_date < ?)');
$stmt->execute([$today]);
out("Blitz cleanup: sterse " . $stmt->rowCount() . " blitz_answers");

// blitz_sessions - PASTREAZA permanent pentru all-time leaderboard
out("Blitz cleanup: blitz_sessions pastrate permanent (all-time leaderboard)");

// blitz_daily - sterge puzzle assignments din ziua anterioara
$stmt = $pdo->prepare('DELETE FROM blitz_daily WHERE blitz_date < ?');
$stmt->execute([$today]);
out("Blitz cleanup: sterse " . $stmt->rowCount() . " blitz_daily");
