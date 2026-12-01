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
        try { $pdo = new PDO($d['dsn'], $d['user'], $d['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]); }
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
