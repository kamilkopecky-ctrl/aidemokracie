<?php
/*
 * Diagnostika instalace (AI a demokracie / Atlas konfliktů).
 * Otevřete v prohlížeči: https://www.e-bezpeci.cz/aidemokracie/kontrola.php
 * Nevypisuje hesla ani klíče. PO POUŽITÍ SOUBOR SMAŽTE.
 * Záměrně psáno tak, aby běželo i na starém PHP (5.6/7.x) a ukázalo, co je potřeba změnit.
 */
header('Content-Type: text/plain; charset=utf-8');
error_reporting(E_ALL);
ini_set('display_errors', '1');

$root = __DIR__;
$ok = 0; $bad = 0;
function line($status, $text) {
    global $ok, $bad;
    if ($status === true) { $ok++; echo "[ OK ] $text\n"; }
    elseif ($status === false) { $bad++; echo "[CHYBA] $text\n"; }
    else { echo "[ !! ] $text\n"; }
}

echo "=== Kontrola instalace ===\n\n";

// 1. PHP
$v = PHP_VERSION;
line(version_compare($v, '8.0.0', '>='), "PHP verze $v" . (version_compare($v, '8.0.0', '>=') ? '' : '  → je potřeba PHP 8.0 nebo novější (doporučeno 8.2+). Změňte verzi v administraci hostingu.'));

// 2. Rozšíření
foreach (array('pdo_mysql' => 'databáze', 'curl' => 'stahování dat', 'simplexml' => 'čtení RSS', 'mbstring' => 'čeština', 'iconv' => 'čeština', 'json' => 'data', 'session' => 'přihlášení do administrace') as $ext => $why) {
    line(extension_loaded($ext), "rozšíření $ext ($why)" . (extension_loaded($ext) ? '' : '  → zapněte v nastavení PHP na hostingu'));
}

// 3. config.php
$cfgFile = $root . '/api/config.php';
$cfg = null;
if (!is_file($cfgFile)) {
    line(false, 'api/config.php neexistuje  → zkopírujte api/config.sample.php jako api/config.php a vyplňte');
} else {
    try {
        $cfg = include $cfgFile;
        if (!is_array($cfg)) { line(false, 'api/config.php nevrací pole  → soubor musí začínat "<?php" a obsahovat "return [ ... ];"'); $cfg = null; }
        else line(true, 'api/config.php se načetl bez chyby');
    } catch (ParseError $e) {
        line(false, 'api/config.php obsahuje syntaktickou chybu na řádku ' . $e->getLine() . ': ' . $e->getMessage() . '  → nejčastěji chybí čárka na konci řádku nebo uvozovka');
    } catch (Throwable $e) {
        line(false, 'api/config.php: ' . $e->getMessage());
    }
}

if ($cfg) {
    // 4. Heslo do administrace
    if (array_key_exists('admin_password_hash', $cfg)) {
        $hash = (string)$cfg['admin_password_hash'];
        if ($hash === '') line(false, 'admin_password_hash je prázdný  → vygenerujte hash hesla (viz README)');
        elseif (strpos($hash, '$2y$') === 0 || strpos($hash, '$argon2') === 0) line(true, 'admin_password_hash má správný formát');
        else line(false, 'admin_password_hash nemá formát hashe (má začínat "$2y$")  → pravděpodobně je tam heslo místo hashe, nebo byl hash v dvojitých uvozovkách');
    }
    // 5. Databáze
    if (!empty($cfg['db']['dsn'])) {
        if (!extension_loaded('pdo_mysql')) line(false, 'databázi nelze otestovat bez pdo_mysql');
        else {
            try {
                $pdo = new PDO($cfg['db']['dsn'], $cfg['db']['user'], $cfg['db']['pass'], array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION));
                line(true, 'připojení k databázi funguje');
                $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
                $need = is_file($root . '/admin/index.php') ? array('visits_daily', 'visit_seen', 'candidates') : array('visits_daily', 'visit_seen', 'acled_stats');
                $missing = array_diff($need, $tables);
                if ($missing && is_file($root . '/sql/schema.sql')) {
                    // tabulky vytvoříme rovnou (totéž dělá aplikace při prvním připojení)
                    $body = preg_replace('/^\s*--.*$/m', '', file_get_contents($root . '/sql/schema.sql'));
                    foreach (array_filter(array_map('trim', explode(';', $body))) as $stmt) $pdo->exec($stmt);
                    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
                    echo "[ .. ] chybějící tabulky byly právě vytvořeny\n";
                }
                foreach ($need as $t) line(in_array($t, $tables, true), "tabulka $t" . (in_array($t, $tables, true) ? '' : '  → databázový uživatel nemá právo vytvářet tabulky (CREATE) – povolte ho v administraci hostingu'));
            } catch (Throwable $e) {
                $m = $e->getMessage();
                $hint = stripos($m, 'Access denied') !== false ? 'špatné jméno nebo heslo k databázi'
                      : (stripos($m, 'Unknown database') !== false ? 'databáze s tímto názvem neexistuje (dbname v dsn)'
                      : (stripos($m, 'getaddrinfo') !== false || stripos($m, 'Connection refused') !== false || stripos($m, 'No such file') !== false ? 'nesprávný host v dsn – zkuste místo "localhost" adresu "127.0.0.1", nebo host uvedený v administraci hostingu' : ''));
                line(false, 'připojení k databázi selhalo: ' . preg_replace('/password\S*/i', '***', $m) . ($hint ? "  → $hint" : ''));
            }
        }
    }
    // 6. Klíče (jen zda jsou vyplněné)
    if (array_key_exists('openai_key', $cfg)) line(!empty($cfg['openai_key']) ? true : null, 'openai_key ' . (!empty($cfg['openai_key']) ? 'je vyplněný' : 'není vyplněný (bez něj nepoběží AI předtřídění)'));
    if (array_key_exists('salt', $cfg)) line(true, 'salt ' . (strpos((string)$cfg['salt'], 'ZMENTE') === false ? 'je nastavený' : 'je výchozí – aplikace si vygeneruje vlastní náhodný (cache/.salt)'));
}

// 7. Zápis do složek
foreach (array('data', 'cache') as $d) {
    $p = $root . '/' . $d;
    line(is_dir($p) && is_writable($p), "zápis do složky $d/" . ((is_dir($p) && is_writable($p)) ? '' : '  → nastavte práva pro zápis (např. 775) v FTP klientovi'));
}

// 8. Session (přihlášení do administrace)
if (is_file($root . '/admin/index.php')) {
    $sp = $root . '/cache/sessions';
    if (!is_dir($sp)) @mkdir($sp, 0770, true);
    line(is_dir($sp) && is_writable($sp), 'úložiště přihlášení cache/sessions/' . ((is_dir($sp) && is_writable($sp)) ? '' : ' není zapisovatelné  → povolte zápis do složky cache/'));
}

// 9. Kontrola syntaxe PHP souborů na této verzi PHP
foreach (array('api/lib.php', 'api/data.php', 'api/visit.php', 'admin/index.php', 'cron/collect.php', 'cron/classify.php', 'api/news.php', 'cron/update_acled.php') as $f) {
    if (!is_file($root . '/' . $f)) continue;
    try { token_get_all(file_get_contents($root . '/' . $f), TOKEN_PARSE); line(true, "syntaxe $f"); }
    catch (Throwable $e) { line(false, "syntaxe $f: řádek " . $e->getLine() . ' – ' . $e->getMessage() . '  → většinou příliš stará verze PHP'); }
}

echo "\nHotovo: $ok v pořádku, $bad chyb.\n";
echo $bad ? "Opravte položky označené [CHYBA] a stránku obnovte.\n" : "Vše vypadá v pořádku.\n";
echo "\n!!! Po dokončení tento soubor (kontrola.php) ze serveru SMAŽTE. !!!\n";
