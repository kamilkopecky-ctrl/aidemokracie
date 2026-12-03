<?php
// Redakční administrace: kontrola návrhů od AI, úprava a schválení případů do data/cases.json.
declare(strict_types=1);
require __DIR__ . '/../api/lib.php';
// sessions ukládáme do chráněné složky projektu (hosting s open_basedir nepovoluje systémovou)
$sessDir = ROOT . '/cache/sessions';
if (!is_dir($sessDir)) @mkdir($sessDir, 0770, true);
if (is_dir($sessDir) && is_writable($sessDir)) session_save_path($sessDir);
session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict', 'secure' => !empty($_SERVER['HTTPS']), 'path' => dirname($_SERVER['SCRIPT_NAME']) . '/']);
session_start();
set_exception_handler(function (Throwable $e) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Chyba administrace: " . (!empty($_SESSION['ok']) ? $e->getMessage() : 'neočekávaná chyba') . "\nPodrobnosti jsou v chybovém logu serveru. Pomoci může kontrola.php.";
    error_log('aidemo admin: ' . $e);
});
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:");

$cfg = config();
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');

// ── přihlášení ──
if (isset($_POST['password'])) {
    if ($cfg['admin_password_hash'] && password_verify($_POST['password'], $cfg['admin_password_hash'])) {
        session_regenerate_id(true); $_SESSION['ok'] = true; $_SESSION['csrf'] = bin2hex(random_bytes(16));
    } else { sleep(2); $err = 'Nesprávné heslo.'; }
}
if (isset($_GET['logout'])) { session_destroy(); header('Location: ./'); exit; }
if (empty($_SESSION['ok'])) { ?>
<!doctype html><meta charset="utf-8"><title>Přihlášení – AI a demokracie</title>
<style>body{font:15px system-ui;background:#0b1220;color:#eef;display:grid;place-items:center;height:100vh}form{background:#111b2e;padding:28px;border:1px solid #2a3e57}input,button{font:inherit;padding:8px;margin-top:8px;width:100%}</style>
<form method="post"><h2>AI a demokracie – redakce</h2><?= isset($err) ? '<p style="color:#f77">' . $h($err) . '</p>' : '' ?>
<input type="password" name="password" placeholder="Heslo" autofocus><button>Přihlásit</button></form>
<?php exit; }

$pdo = db() ?? exit('Chybí databáze – zkontrolujte api/config.php');
$msg = '';

// ── akce ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) exit('Neplatný požadavek');
    $id = (int)$_POST['cid'];
    if ($_POST['action'] === 'reject') {
        $pdo->prepare("UPDATE candidates SET status='rejected', reviewed_at=NOW() WHERE id=?")->execute([$id]);
        $msg = 'Zamítnuto.';
    } elseif ($_POST['action'] === 'approve') {
        $row = $pdo->prepare('SELECT * FROM candidates WHERE id=?'); $row->execute([$id]); $row = $row->fetch();
        if (!$row) { $msg = 'Návrh nebyl nalezen (možná už byl zpracován).'; goto done; }
        $f = fn($k) => trim((string)($_POST[$k] ?? ''));
        $data = read_json('data/cases.json');
        $slug = strtolower(preg_replace('/[^a-z0-9]+/i', '-', iconv('UTF-8', 'ASCII//TRANSLIT', $f('name_en')) ?: 'case'));
        $cid = substr($f('country') . '-' . substr($f('date'), 0, 4) . '-' . trim($slug, '-'), 0, 50);
        $ids = array_column($data['cases'], 'id'); $base = $cid; $n = 2; while (in_array($cid, $ids, true)) $cid = $base . '-' . $n++;
        $case = [
            'id' => $cid, 'date' => $f('date'), 'country' => strtolower($f('country')),
            'type' => $f('type'), 'purpose' => $f('purpose'), 'actor' => $f('actor'), 'certainty' => $f('certainty'),
            'election' => ['cs' => $f('election_cs'), 'en' => $f('election_en')],
            'name' => ['cs' => $f('name_cs'), 'en' => $f('name_en')],
            'summary' => ['cs' => $f('summary_cs'), 'en' => $f('summary_en')],
            'sources' => [[$row['source'] ?: 'Zdroj', $row['url']]],
        ];
        if ($f('foreign')) $case['foreign'] = strtolower($f('foreign'));
        if ($f('source2_url')) $case['sources'][] = [$f('source2_label') ?: 'Zdroj', $f('source2_url')];
        $ok = preg_match('/^\d{4}-\d{2}-\d{2}$/', $case['date']) && preg_match('/^[a-z]{2}$/', $case['country'])
            && $case['name']['cs'] && $case['name']['en'] && $case['summary']['cs'] && $case['summary']['en'];
        if (!$ok) { $msg = 'Chybí povinné údaje (datum, země, názvy a shrnutí v obou jazycích).'; }
        else {
            copy(ROOT . '/data/cases.json', ROOT . '/data/backup-cases-' . date('Ymd-His') . '.json');
            $data['cases'][] = $case; $data['updated'] = date('Y-m-d');
            write_json('data/cases.json', $data);
            $pdo->prepare("UPDATE candidates SET status='published', case_id=?, reviewed_at=NOW() WHERE id=?")->execute([$cid, $id]);
            $msg = "Případ $cid zveřejněn.";
        }
    }
}

done:
$view = $_GET['v'] ?? 'candidate';
$rows = $pdo->prepare('SELECT * FROM candidates WHERE status=? ORDER BY published DESC LIMIT 100'); $rows->execute([$view]); $rows = $rows->fetchAll();
$counts = $pdo->query('SELECT status, COUNT(*) n FROM candidates GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR);
$opts = fn($name, $vals, $cur) => '<select name="' . $name . '">' . implode('', array_map(fn($v) => '<option' . ($v === $cur ? ' selected' : '') . ">$v</option>", $vals)) . '</select>';
?>
<!doctype html><html lang="cs"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Redakce – AI a demokracie</title>
<style>
body{font:14px/1.45 system-ui,sans-serif;background:#0b1220;color:#e6edf6;margin:0}header{display:flex;gap:16px;align-items:center;padding:12px 20px;background:#111b2e;border-bottom:1px solid #2a3e57;flex-wrap:wrap}
a{color:#c084fc}nav a{margin-right:12px}.msg{background:#183a2a;padding:8px 20px}main{padding:16px 20px;display:grid;gap:14px;max-width:1200px}
.c{background:#111b2e;border:1px solid #2a3e57;padding:14px}.c h3{margin:0 0 4px;font-size:15px}.meta{color:#8aa;font-size:12px}
form.g{display:grid;grid-template-columns:repeat(4,1fr);gap:8px;margin-top:10px}form.g label{font-size:11px;color:#9ab;display:flex;flex-direction:column;gap:3px}
form.g .w2{grid-column:span 2}form.g .w4{grid-column:span 4}input,select,textarea{font:inherit;background:#0b1220;color:#e6edf6;border:1px solid #2a3e57;padding:5px}textarea{min-height:58px}
.btns{grid-column:span 4;display:flex;gap:8px}button{font:inherit;padding:6px 14px;cursor:pointer;border:1px solid #2a3e57;background:#1b2a44;color:#fff}button.ok{background:#3b1d63;border-color:#c084fc}
.reason{font-size:12px;color:#fbbf24}
.sys{margin:12px 20px 0;padding:8px 12px;border:1px solid #1f5136;background:#10261b;color:#cfe8da;border-radius:6px;font-size:13px}.sys.bad{border-color:#6b2730;background:#2a1416}.sys div{color:#fca5a5;margin-top:3px}
</style>
<header><b>AI a demokracie – redakce</b>
<nav><?php foreach (['candidate' => 'Ke schválení', 'new' => 'Nezpracované', 'rejected_ai' => 'Zamítnuté AI', 'rejected' => 'Zamítnuté', 'published' => 'Zveřejněné'] as $k => $l): ?>
<a href="?v=<?= $k ?>"<?= $view === $k ? ' style="font-weight:700;text-decoration:underline"' : '' ?>><?= $l ?> (<?= (int)($counts[$k] ?? 0) ?>)</a><?php endforeach; ?></nav>
<a href="../" target="_blank">Web ↗</a><a href="?logout=1">Odhlásit</a></header>
<?php $st = cron_status(); $ago = function ($iso) { if (!$iso) return 'nikdy'; $m = (int)round((time() - strtotime($iso)) / 60); return $m < 60 ? "před $m min" : ($m < 2880 ? 'před ' . round($m / 60) . ' h' : date('j. n. Y H:i', strtotime($iso))); }; ?>
<div class="sys<?= $st['ok'] ? '' : ' bad' ?>">
  <b><?= $st['ok'] ? '✓ Systém běží' : '⚠ Pozor' ?></b>
  · Sběr: <?= $h($ago($st['runs']['collect']['at'] ?? null)) ?><?= isset($st['runs']['collect']['new']) ? ' (+' . (int)$st['runs']['collect']['new'] . ')' : '' ?>
  · Třídění AI: <?= $h($ago($st['runs']['classify']['at'] ?? null)) ?><?= isset($st['runs']['classify']['processed']) ? ' (' . (int)$st['runs']['classify']['processed'] . ' zprac., ' . (int)$st['runs']['classify']['errors'] . ' chyb)' : '' ?>
  · Model: <?= $h($st['config']['ai_model']) ?>
  · Verze <?= $h($st['version']['version'] ?? '?') ?><?= !empty($st['version']['commit']) ? ' (' . $h($st['version']['commit']) . ')' : '' ?><?= !empty($st['version']['deployed']) ? ', nasazeno ' . $h(date('j. n. Y H:i', strtotime($st['version']['deployed']))) : '' ?>
  <?php foreach ($st['warnings'] as $w): ?><div><?= $h($w) ?></div><?php endforeach; ?>
</div>
<?php if ($msg): ?><div class="msg"><?= $h($msg) ?></div><?php endif; ?>
<main>
<?php if (!$rows): ?><p>Nic tu není.</p><?php endif; ?>
<?php foreach ($rows as $r): $j = json_decode((string)$r['ai_json'], true) ?: []; $c = $j['case'] ?? []; ?>
<div class="c">
  <h3><a href="<?= $h($r['url']) ?>" target="_blank" rel="noopener noreferrer"><?= $h($r['title']) ?></a></h3>
  <div class="meta"><?= $h($r['source']) ?> · <?= $h($r['published']) ?> · dotaz „<?= $h($r['query']) ?>“ <?= $r['case_id'] ? '· případ ' . $h($r['case_id']) : '' ?></div>
  <?php if (!empty($j['reason'])): ?><div class="reason">AI: <?= $h($j['reason']) ?><?= !empty($j['duplicate_of']) ? ' · možný duplikát ' . $h($j['duplicate_of']) : '' ?></div><?php endif; ?>
  <?php if (in_array($view, ['candidate', 'new', 'rejected_ai'], true)): ?>
  <form class="g" method="post"><input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf']) ?>"><input type="hidden" name="cid" value="<?= (int)$r['id'] ?>">
    <label>Datum<input name="date" value="<?= $h($c['date'] ?? '') ?>" placeholder="RRRR-MM-DD"></label>
    <label>Země (ISO2)<input name="country" value="<?= $h($c['country'] ?? '') ?>" maxlength="2"></label>
    <label>Technika<?= $opts('type', ['video', 'audio', 'voice', 'image', 'avatar', 'network'], $c['type'] ?? 'video') ?></label>
    <label>Účel<?= $opts('purpose', ['attack', 'campaign', 'suppression', 'fraud', 'parody'], $c['purpose'] ?? 'attack') ?></label>
    <label>Aktér<?= $opts('actor', ['party', 'individual', 'unknown', 'foreign'], $c['actor'] ?? 'unknown') ?></label>
    <label>Zahraniční původ (ISO2)<input name="foreign" value="<?= $h($c['foreign'] ?? '') ?>" maxlength="2"></label>
    <label>Ověření<?= $opts('certainty', ['confirmed', 'reported'], $c['certainty'] ?? 'reported') ?></label>
    <label>&nbsp;</label>
    <label class="w2">Volby (cs)<input name="election_cs" value="<?= $h($c['election']['cs'] ?? '') ?>"></label>
    <label class="w2">Volby (en)<input name="election_en" value="<?= $h($c['election']['en'] ?? '') ?>"></label>
    <label class="w2">Název (cs)<input name="name_cs" value="<?= $h($c['name']['cs'] ?? '') ?>"></label>
    <label class="w2">Název (en)<input name="name_en" value="<?= $h($c['name']['en'] ?? '') ?>"></label>
    <label class="w2">Shrnutí (cs)<textarea name="summary_cs"><?= $h($c['summary']['cs'] ?? '') ?></textarea></label>
    <label class="w2">Shrnutí (en)<textarea name="summary_en"><?= $h($c['summary']['en'] ?? '') ?></textarea></label>
    <label class="w2">Další zdroj – název<input name="source2_label"></label>
    <label class="w2">Další zdroj – URL<input name="source2_url"></label>
    <div class="btns"><button class="ok" name="action" value="approve">Ověřeno ve zdroji – zveřejnit</button><button name="action" value="reject">Zamítnout</button></div>
  </form>
  <?php endif; ?>
</div>
<?php endforeach; ?>
</main></html>
