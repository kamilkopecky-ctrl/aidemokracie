<?php
// Cron (každé 3 hodiny): sběr kandidátních článků z Google News podle dotazů v api/config.php.
//   7 */3 * * * php /cesta/aidemokracie/cron/collect.php
if (PHP_SAPI !== 'cli' && !defined('AIDEMO_WEBCRON')) { http_response_code(403); exit; }
require_once __DIR__ . '/../api/lib.php';
$pdo = db() ?? exit("Chybí databáze\n");
$ins = $pdo->prepare('INSERT IGNORE INTO candidates (url_hash, url, title, source, published, query, lang, fetched_at) VALUES (?,?,?,?,?,?,?,NOW())');
$new = 0;
foreach (config()['queries'] as [$q, $lang, $gl]) {
    $hl = $lang === 'pt-BR' ? 'pt-BR' : $lang;
    $url = 'https://news.google.com/rss/search?q=' . rawurlencode($q . ' when:3d') . "&hl=$hl&gl=$gl&ceid=$gl:" . explode('-', $hl)[0];
    $xml = http_request($url, [], null, 20);
    $rss = $xml ? @simplexml_load_string($xml) : null;
    if (!$rss) { echo "! $q\n"; continue; }
    foreach ($rss->channel->item as $it) {
        $link = (string)$it->link; $title = trim((string)$it->title);
        $ins->execute([hash('sha256', $link), $link, mb_substr($title, 0, 600), mb_substr((string)$it->source, 0, 200),
            date('Y-m-d H:i:s', strtotime((string)$it->pubDate) ?: time()), $q, $lang]);
        $new += $ins->rowCount();
    }
    usleep(700000);
}
echo "Nových kandidátů: $new\n";
cron_mark('collect', ['new' => $new]);
