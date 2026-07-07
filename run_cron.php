<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

define('CRON_PASSWORD', 'solvingcron2026');

$pass = $_GET['pass'] ?? '';
if ($pass !== CRON_PASSWORD) {
    http_response_code(403);
    die('Acces interzis.');
}

header('Content-Type: text/plain; charset=utf-8');
echo "Start: " . date('Y-m-d H:i:s') . "\n";
flush();

require_once __DIR__ . '/cron_daily_puzzles.php';

echo "\nFinal: " . date('Y-m-d H:i:s') . "\n";
