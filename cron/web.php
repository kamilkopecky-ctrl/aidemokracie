<?php
// Spouštění cronu přes URL (pro hostingy, které neumí spustit „php skript.php“).
//   https://www.e-bezpeci.cz/aidemokracie/cron/web.php?job=collect&key=TAJNY_KLIC   – každé 3 hodiny
//   https://www.e-bezpeci.cz/aidemokracie/cron/web.php?job=classify&key=TAJNY_KLIC  – každou hodinu
// Klíč se nastavuje v api/config.php jako 'cron_key' (aspoň 32 znaků). Bez něj je skript vypnutý.
header('Content-Type: text/plain; charset=utf-8');
header('X-Robots-Tag: noindex');
require_once __DIR__ . '/../api/lib.php';

$jobs = ['collect' => 'collect.php', 'classify' => 'classify.php'];
$secret = (string)(config()['cron_key'] ?? '');
$key = (string)($_GET['key'] ?? $_POST['key'] ?? '');
$job = (string)($_GET['job'] ?? $_POST['job'] ?? '');

if (strlen($secret) < 32) { http_response_code(403); exit("Webový cron je vypnutý (chybí cron_key v api/config.php)\n"); }
if (!hash_equals($secret, $key)) { usleep(500000); http_response_code(403); exit("Přístup odepřen\n"); }
if ($job === 'status') {
    header('Content-Type: application/json; charset=utf-8');
    exit(json_encode(cron_status(), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
}
if (!isset($jobs[$job])) { http_response_code(400); exit("Neznámá úloha (job=collect, job=classify nebo job=status)\n"); }

// Zabrání souběžnému běhu téže úlohy (např. když hosting volá URL dřív, než předchozí běh doběhne).
$lockDir = ROOT . '/cache';
if (!is_dir($lockDir)) @mkdir($lockDir, 0775, true);
$lock = @fopen("$lockDir/.cron-$job.lock", 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) { http_response_code(409); exit("Úloha $job už běží\n"); }

ignore_user_abort(true);   // doběhne i tehdy, když hosting spojení po čase ukončí
@set_time_limit(600);
define('AIDEMO_WEBCRON', true);
$start = microtime(true);
require __DIR__ . '/' . $jobs[$job];
printf("Hotovo: %s za %.1f s\n", $job, microtime(true) - $start);
