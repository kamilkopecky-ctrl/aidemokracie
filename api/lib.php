<?php
declare(strict_types=1);
const ROOT = __DIR__ . '/..';

function config(): array {
    static $c = null;
    if ($c === null) { $f = __DIR__ . '/config.php'; $c = is_file($f) ? require $f : require __DIR__ . '/config.sample.php'; }
    return $c;
}
function db(): ?PDO {
    static $pdo = false;
    if ($pdo === false) {
        $d = config()['db'];
        try { $pdo = new PDO($d['dsn'], $d['user'], $d['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]); ensure_schema($pdo); }
        catch (Throwable $e) { error_log('aidemo db: ' . $e->getMessage()); $pdo = null; }
    }
    return $pdo;
}
function read_json(string $rel): ?array { $f = ROOT . '/' . $rel; if (!is_file($f)) return null; $j = json_decode((string)file_get_contents($f), true); return is_array($j) ? $j : null; }
function write_json(string $rel, array $data): void {
    $f = ROOT . '/' . $rel; $tmp = $f . '.tmp';
    file_put_contents($tmp, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
    rename($tmp, $f);
}
function json_out($data, int $maxAge = 0): void {
    header('Content-Type: application/json; charset=utf-8'); header('X-Content-Type-Options: nosniff');
    header($maxAge > 0 ? "Cache-Control: public, max-age=$maxAge" : 'Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit;
}
function http_request(string $url, array $headers = [], ?string $post = null, int $timeout = 30): ?string {
    $ch = curl_init($url);
    $opt = [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => $timeout, CURLOPT_HTTPHEADER => $headers,
            CURLOPT_USERAGENT => 'AIDemokracie/1.0 (+https://www.e-bezpeci.cz/aidemokracie/)'];
    if ($post !== null) { $opt[CURLOPT_POST] = true; $opt[CURLOPT_POSTFIELDS] = $post; }
    curl_setopt_array($ch, $opt);
    $body = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return ($body !== false && $code >= 200 && $code < 300) ? $body : null;
}

/** Při prvním připojení vytvoří tabulky podle sql/schema.sql (není třeba phpMyAdmin). */
function ensure_schema(PDO $pdo): void {
    $sql = ROOT . '/sql/schema.sql';
    $flag = ROOT . '/cache/.schema-' . substr(md5_file($sql) ?: 'x', 0, 8);
    if (is_file($flag)) return;
    $body = preg_replace('/^\s*--.*$/m', '', (string)file_get_contents($sql));
    foreach (array_filter(array_map('trim', explode(';', $body))) as $stmt) $pdo->exec($stmt);
    @file_put_contents($flag, date('c'));
}

/** Tajný řetězec pro anonymizaci návštěv; pokud v konfiguraci zůstal výchozí, vygeneruje se a uloží do cache/. */
function app_salt(): string {
    $s = (string)(config()['salt'] ?? '');
    if ($s !== '' && strpos($s, 'ZMENTE') === false) return $s;
    $f = ROOT . '/cache/.salt';
    if (!is_file($f)) @file_put_contents($f, bin2hex(random_bytes(24)));
    return (string)@file_get_contents($f) ?: 'fallback-salt';
}

// ── Stav cronu (zapisují cron/collect.php a cron/classify.php, čte admin a cron/web.php?job=status) ──
// Kolik sekund smí jeden běh cronu pracovat (hosting může PHP ukončit dřív, než skript doběhne).
function cron_budget(): float { return (float)(config()['cron_budget'] ?? 25); }
function cron_mark(string $job, array $info): void {
    $dir = ROOT . '/cache';
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    $f = "$dir/cron-status.json";
    $all = is_file($f) ? (json_decode((string)file_get_contents($f), true) ?: []) : [];
    $all[$job] = ['at' => date('c'), 'via' => PHP_SAPI === 'cli' ? 'cli' : 'web'] + $info;
    @file_put_contents($f, json_encode($all, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
}
function app_version(): array {
    $v = read_json('version.json') ?? [];
    if (empty($v['version']) && is_file(ROOT . '/VERSION')) $v['version'] = trim((string)file_get_contents(ROOT . '/VERSION'));
    return $v;
}
function cron_status(): array {
    $runs = read_json('cache/cron-status.json') ?? [];
    $cfg = config();
    $out = ['now' => date('c'), 'version' => app_version(), 'runs' => $runs,
            'php' => ['version' => PHP_VERSION, 'max_execution_time' => ini_get('max_execution_time'), 'budget_s' => cron_budget()],
            'config' => ['cron_key' => strlen((string)($cfg['cron_key'] ?? '')) >= 32,
                         'ai_provider' => $cfg['ai_provider'] ?? 'openai',
                         'ai_key' => (($cfg['ai_provider'] ?? 'openai') === 'anthropic' ? !empty($cfg['anthropic_key']) : !empty($cfg['openai_key'])),
                         'ai_model' => ($cfg['ai_provider'] ?? 'openai') === 'anthropic' ? ($cfg['anthropic_model'] ?? '') : ($cfg['openai_model'] ?? '')]];
    $pdo = db();
    $out['db'] = (bool)$pdo;
    if ($pdo) {
        $out['candidates'] = $pdo->query('SELECT status, COUNT(*) n FROM candidates GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR);
        $out['last_fetched'] = $pdo->query('SELECT MAX(fetched_at) FROM candidates')->fetchColumn() ?: null;
        $out['new_waiting_2h'] = (int)$pdo->query("SELECT COUNT(*) FROM candidates WHERE status='new' AND fetched_at < NOW() - INTERVAL 2 HOUR")->fetchColumn();
    }
    // Varování: sběr má běžet každé 3 h, třídění každou hodinu
    $warn = [];
    $age = fn($job) => isset($runs[$job]['at']) ? (time() - strtotime($runs[$job]['at'])) / 3600 : null;
    if ($age('collect') === null) $warn[] = 'Sběr (collect) ještě nikdy neproběhl.';
    elseif ($age('collect') > 4) $warn[] = sprintf('Sběr neproběhl %.0f h (má každé 3 h).', $age('collect'));
    if ($age('classify') === null) $warn[] = 'Třídění (classify) ještě nikdy neproběhlo.';
    elseif ($age('classify') > 2) $warn[] = sprintf('Třídění neproběhlo %.0f h (má každou hodinu).', $age('classify'));
    foreach (['collect', 'classify'] as $j) if (!empty($runs[$j]['running']) && $age($j) !== null && $age($j) > 0.2)
        $warn[] = "Poslední běh $j se nedokončil (nejspíš ho ukončil časový limit hostingu).";
    if (!empty($runs['classify']['errors'])) $warn[] = 'Poslední třídění mělo chyby AI: ' . (int)$runs['classify']['errors'] . ' (zkontrolujte klíč a model).';
    if (!$out['config']['ai_key']) $warn[] = 'Chybí klíč k AI v api/config.php.';
    if (!$out['db']) $warn[] = 'Nepodařilo se připojit k databázi.';
    $out['ok'] = !$warn;
    $out['warnings'] = $warn;
    return $out;
}

