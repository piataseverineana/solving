<?php
/**
 * Script de import probleme din YACPDB
 * Ruleaza din linia de comanda:
 *   php import_puzzles.php              (importa toate categoriile)
 *   php import_puzzles.php mat2         (importa doar mat2)
 *   php import_puzzles.php helpmate 100 (importa 100 helpmate)
 *
 * Sau din browser: import_puzzles.php?cat=mat2&count=50
 */

require_once __DIR__ . '/lib/puzzle_helpers.php';

// Configurare DB (fara session_start si headers JSON)
define('DB_HOST', 'localhost');
define('DB_NAME', 'sahclubdrobeta_solving');
define('DB_USER', 'sahclubdrobeta_solving');
define('DB_PASS', 'solving2026');

// Categorii (identice cu config.php)
$CATEGORIES = [
    'mat2' => ['name' => 'Mat in 2', 'yacpdb_query' => 'Stip(%22%232%22)', 'side_to_move' => 'w'],
    'mat3' => ['name' => 'Mat in 3', 'yacpdb_query' => 'Stip(%22%233%22)', 'side_to_move' => 'w'],
    'matn' => ['name' => 'Mat in n', 'yacpdb_query' => 'Stip(%22%234%22)', 'side_to_move' => 'w'],
    'study' => ['name' => 'Studii', 'yacpdb_query' => 'Stip(%22%3D%22)%20OR%20Stip(%22Win%22)', 'side_to_move' => 'w'],
    'helpmate' => ['name' => 'Helpmate', 'yacpdb_query' => 'Stip(%22h%232%22)', 'side_to_move' => 'b'],
    'selfmate' => ['name' => 'Selfmate', 'yacpdb_query' => 'Stip(%22s%232%22)', 'side_to_move' => 'w'],
];

$isCli = php_sapi_name() === 'cli';
if (!$isCli) {
    header('Content-Type: text/html; charset=utf-8');
    echo '<pre>';
}

function out($msg) {
    echo $msg . "\n";
    if (php_sapi_name() !== 'cli') ob_flush();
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

// Determina categoria si numarul de probleme
if ($isCli) {
    $catFilter = $argv[1] ?? null;
    $count = (int)($argv[2] ?? 50);
} else {
    $catFilter = $_GET['cat'] ?? null;
    $count = (int)($_GET['count'] ?? 50);
}
if ($count < 1) $count = 50;

// Filtreaza categoriile
$toImport = $CATEGORIES;
if ($catFilter) {
    if (!isset($CATEGORIES[$catFilter])) {
        die("Categorie necunoscuta: $catFilter\nCategorii valide: " . implode(', ', array_keys($CATEGORIES)) . "\n");
    }
    $toImport = [$catFilter => $CATEGORIES[$catFilter]];
}

out("=== Import Probleme din YACPDB ===\n");

$totalImported = 0;

foreach ($toImport as $cat => $info) {
    out("--- Categoria: {$info['name']} ($cat) ---");
    out("Query YACPDB: {$info['yacpdb_query']}");
    out("Side to move: {$info['side_to_move']}");

    $imported = importFromYACPDB($pdo, $cat, $info['yacpdb_query'], $info['side_to_move'], $count);
    out("Importate: $imported probleme noi\n");
    $totalImported += $imported;
}

out("=== Import complet ===");
out("Total importate: $totalImported");

// Afiseaza statistici per categorie
$stmt = $pdo->query('SELECT category, COUNT(*) as cnt FROM puzzles GROUP BY category ORDER BY category');
$stats = $stmt->fetchAll();
out("\nStatistici baza de date:");
foreach ($stats as $s) {
    out("  {$s['category']}: {$s['cnt']} probleme");
}
$total = $pdo->query('SELECT COUNT(*) FROM puzzles')->fetchColumn();
out("  TOTAL: $total probleme");

if (!$isCli) echo '</pre>';
