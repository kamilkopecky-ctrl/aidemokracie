<?php
// Anonymní počítadlo návštěv: každého návštěvníka počítá nejvýše jednou za den.
// Neukládá IP adresu ani cookies – jen jednosměrný otisk (hash), který se druhý den maže.
require __DIR__ . '/lib.php';

$pdo = db();
if (!$pdo) json_out(['total' => null]);

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !preg_match('/bot|crawl|spider|slurp|preview/i', $_SERVER['HTTP_USER_AGENT'] ?? '')) {
        $day = date('Y-m-d');
        $hash = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . ($_SERVER['HTTP_USER_AGENT'] ?? '') . '|' . $day . '|' . config()['salt']);
        $ins = $pdo->prepare('INSERT IGNORE INTO visit_seen (hash, day) VALUES (?, ?)');
        $ins->execute([$hash, $day]);
        if ($ins->rowCount() > 0) {
            $pdo->prepare('INSERT INTO visits_daily (day, hits) VALUES (?, 1) ON DUPLICATE KEY UPDATE hits = hits + 1')->execute([$day]);
        }
        if (random_int(1, 50) === 1) $pdo->prepare('DELETE FROM visit_seen WHERE day < ?')->execute([$day]);
    }
    $total = (int)$pdo->query('SELECT COALESCE(SUM(hits),0) FROM visits_daily')->fetchColumn();
    json_out(['total' => $total]);
} catch (Throwable $e) {
    json_out(['total' => null]);
}
