<?php
// Cron (každou hodinu, po sběru): AI předtřídění nových kandidátů (OpenAI, případně Anthropic).
//   37 * * * * php /cesta/aidemokracie/cron/classify.php
// Model posoudí, zda článek popisuje skutečný volební případ s AI, a navrhne strukturovaný záznam.
// Nic se nezveřejňuje automaticky – návrhy schvaluje redaktor v admin/.
if (PHP_SAPI !== 'cli' && !defined('AIDEMO_WEBCRON')) { http_response_code(403); exit; }
require_once __DIR__ . '/../api/lib.php';
$cfg = config();
$provider = $cfg['ai_provider'] ?? 'openai';
if ($provider === 'openai' && empty($cfg['openai_key'])) exit("Chybí openai_key v api/config.php\n");
if ($provider === 'anthropic' && empty($cfg['anthropic_key'])) exit("Chybí anthropic_key v api/config.php\n");

/** Pošle dotaz zvolenému poskytovateli AI a vrátí textovou odpověď. */
function ask_ai(string $system, string $user): string {
    $cfg = config();
    if (($cfg['ai_provider'] ?? 'openai') === 'anthropic') {
        $body = json_encode(['model' => $cfg['anthropic_model'], 'max_tokens' => 900, 'system' => $system,
            'messages' => [['role' => 'user', 'content' => $user]]], JSON_UNESCAPED_UNICODE);
        $res = http_request('https://api.anthropic.com/v1/messages',
            ['x-api-key: ' . $cfg['anthropic_key'], 'anthropic-version: 2023-06-01', 'content-type: application/json'], $body, 25);
        return json_decode((string)$res, true)['content'][0]['text'] ?? '';
    }
    $body = json_encode(['model' => $cfg['openai_model'], 'max_completion_tokens' => 2000,
        'response_format' => ['type' => 'json_object'],
        'messages' => [['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => $user]]], JSON_UNESCAPED_UNICODE);
    $res = http_request('https://api.openai.com/v1/chat/completions',
        ['Authorization: Bearer ' . $cfg['openai_key'], 'Content-Type: application/json'], $body, 25);
    if ($res === null) error_log('aidemo: OpenAI API nevrátila odpověď (zkontrolujte klíč a název modelu)');
    return json_decode((string)$res, true)['choices'][0]['message']['content'] ?? '';
}
$pdo = db() ?? exit("Chybí databáze\n");

$existing = array_map(fn($c) => $c['id'] . ' | ' . $c['date'] . ' | ' . $c['name']['en'], read_json('data/cases.json')['cases'] ?? []);
$system = <<<TXT
You screen news articles for a curated database of cases where generative AI (deepfake video or audio, cloned voices, AI images, synthetic news anchors, networks of accounts posting AI content) was used in connection with an ELECTION or political campaign anywhere in the world.
Include: real incidents that reached the public, including authorised campaign use. Exclude: general commentary, laws/regulation news without a concrete incident, non-AI manipulations, intimate deepfakes, celebrity scams unrelated to politics.
Return ONLY a JSON object:
{"is_case": true|false, "reason": "one sentence", "duplicate_of": "existing id or null",
 "case": {"date":"YYYY-MM-DD (date of the incident, not the article)","country":"ISO 3166-1 alpha-2 lowercase",
  "type":"video|audio|voice|image|avatar|network","purpose":"attack|campaign|suppression|fraud|parody",
  "actor":"party|individual|unknown|foreign","foreign":"ISO2 of the state the operation is attributed to, only if attributed by an authority or reputable investigation, else null",
  "certainty":"confirmed|reported",
  "election":{"cs":"...","en":"..."},"name":{"cs":"Země: krátký název","en":"Country: short title"},
  "summary":{"cs":"2 věty česky, neutrálně, fakta z článku","en":"2 sentences in English"}}}
Set "case" to null when is_case is false. Never invent facts not supported by the article title/snippet.
TXT;

$rows = $pdo->query("SELECT * FROM candidates WHERE status='new' ORDER BY fetched_at DESC LIMIT 40")->fetchAll();
$upd = $pdo->prepare('UPDATE candidates SET status=?, ai_json=? WHERE id=?');
$stat = ['processed' => 0, 'candidates' => 0, 'rejected' => 0, 'errors' => 0];
$t0 = microtime(true);
cron_mark('classify', ['running' => true] + $stat);
foreach ($rows as $r) {
    if (microtime(true) - $t0 > cron_budget()) break;   // zbytek zpracuje příští běh
    $page = http_request($r['url'], [], null, 8) ?? '';
    $desc = '';
    if (preg_match('/<meta[^>]+(?:name|property)=["\'](?:og:)?description["\'][^>]+content=["\']([^"\']{20,})/i', $page, $m)) $desc = html_entity_decode($m[1]);
    $user = "Existing cases (id | date | name):\n" . implode("\n", $existing) .
            "\n\nArticle:\nTitle: {$r['title']}\nSource: {$r['source']}\nPublished: {$r['published']}\nURL: {$r['url']}\nDescription: $desc";
    $text = ask_ai($system, $user);
    if (!preg_match('/\{.*\}/s', $text, $m) || !($j = json_decode($m[0], true))) { echo "? {$r['id']}\n"; $stat['errors']++; continue; }
    $status = (!empty($j['is_case']) && empty($j['duplicate_of'])) ? 'candidate' : 'rejected_ai';
    $upd->execute([$status, json_encode($j, JSON_UNESCAPED_UNICODE), $r['id']]);
    echo "{$r['id']}: $status – {$r['title']}\n";
    $stat['processed']++; $stat[$status === 'candidate' ? 'candidates' : 'rejected']++;
    cron_mark('classify', ['running' => true] + $stat);
}
$stat['waiting'] = (int)$pdo->query("SELECT COUNT(*) FROM candidates WHERE status='new'")->fetchColumn();
$stat['seconds'] = round(microtime(true) - $t0, 1);
cron_mark('classify', $stat + ['model' => ($cfg['ai_provider'] ?? 'openai') === 'anthropic' ? ($cfg['anthropic_model'] ?? '') : ($cfg['openai_model'] ?? '')]);
echo "Zpracováno: {$stat['processed']}, návrhů: {$stat['candidates']}, chyb AI: {$stat['errors']}\n";
