<?php
// Cron (každé 3 hodiny): sběr kandidátních článků z Google News podle dotazů v api/config.php.
//   7 */3 * * * php /cesta/aidemokracie/cron/collect.php
if (PHP_SAPI !== 'cli' && !defined('AIDEMO_WEBCRON')) { http_response_code(403); exit; }
require_once __DIR__ . '/../api/lib.php';
$pdo = db() ?? exit("Chybí databáze\n");
$ins = $pdo->prepare('INSERT IGNORE INTO candidates (url_hash, url, title, source, published, query, lang, fetched_at) VALUES (?,?,?,?,?,?,?,NOW())');
$new = 0;
// Dotazy se střídají: každý běh pokračuje tam, kde minulý skončil, a končí před vypršením časového rozpočtu.
$queries = array_values(config()['queries']);
$n = count($queries);
$cursorFile = ROOT . '/cache/collect-cursor.txt';
$cursor = is_file($cursorFile) ? ((int)file_get_contents($cursorFile)) % max(1, $n) : 0;
$t0 = microtime(true); $done = 0;
cron_mark('collect', ['running' => true, 'from' => $cursor, 'of' => $n]);
while ($done < $n && microtime(true) - $t0 < cron_budget()) {
    [$q, $lang, $gl] = $queries[($cursor + $done) % $n];
    $done++;
    $hl = $lang === 'pt-BR' ? 'pt-BR' : $lang;
    $url = 'https://news.google.com/rss/search?q=' . rawurlencode($q . ' when:3d') . "&hl=$hl&gl=$gl&ceid=$gl:" . explode('-', $hl)[0];
    $xml = http_request($url, [], null, 10);
    $rss = $xml ? @simplexml_load_string($xml) : null;
    if (!$rss) { echo "! $q\n"; continue; }
    foreach ($rss->channel->item as $it) {
        $link = (string)$it->link; $title = trim((string)$it->title);
        $ins->execute([hash('sha256', $link), $link, mb_substr($title, 0, 600), mb_substr((string)$it->source, 0, 200),
            date('Y-m-d H:i:s', strtotime((string)$it->pubDate) ?: time()), $q, $lang]);
        $new += $ins->rowCount();
    }
    @file_put_contents($cursorFile, (string)(($cursor + $done) % $n));
    cron_mark('collect', ['running' => true, 'new' => $new, 'queries' => $done, 'of' => $n]);
    usleep(400000);
}
echo "Nových kandidátů: $new (dotazů $done z $n)\n";
cron_mark('collect', ['new' => $new, 'queries' => $done, 'of' => $n, 'seconds' => round(microtime(true) - $t0, 1)]);
