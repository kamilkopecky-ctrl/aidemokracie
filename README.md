# AI a demokracie / AI & Democracy

Interaktivní globus, mapa a časová osa případů, kdy byla umělá inteligence zneužita (nebo použita) ve volbách:
deepfake videa a audio, klonované hlasy, AI obrázky, syntetičtí moderátoři a sítě účtů s AI obsahem. CZ/EN.
Běží na **https://www.e-bezpeci.cz/aidemokracie/**. Sesterský projekt: [Atlas konfliktů](https://www.e-bezpeci.cz/atlaskonfliktu/).

Institut výzkumu a vzdělávání v oblasti digitálních technologií a kyberbezpečnosti, PdF UP v Olomouci · E-Bezpečí.

## Funkce
- **Globus i plochá mapa:** body případů jsou barevné podle techniky, země podbarvené podle počtu případů, oblouky ukazují zahraniční vměšování.
- **Časová osa:** histogram po čtvrtletích, kliknutím se vybere období, tlačítkem ▶ (nebo mezerníkem) se celý vývoj přehraje.
- **Filtry:** technika, účel a aktér, plus vyhledávání. Čísla v záhlaví se mění podle filtrů.
- **Detail případu:** volby, datum, účel, aktér, přisouzený původ, míra ověření a zdroje.
- **Stažení a metodika:** export do CSV a JSON, metodika ve vyskakovacím okně, textový seznam případů pro vyhledávače.

## Automatizovaný sběr dat
```
cron/collect.php   každé 3 h – Google News RSS podle vícejazyčných dotazů (api/config.php) → tabulka candidates
cron/classify.php  každou hodinu – AI (OpenAI API, volitelně Anthropic) posoudí článek a navrhne záznam (země, datum, technika, účel,
                   aktér, popis CZ/EN) a označí duplicity
admin/             redaktor návrh ověří ve zdroji, opraví a schválí → zapíše se do data/cases.json (s zálohou)
```
Nic se nezveřejní bez lidského schválení.

## Nasazení na e-bezpeci.cz/aidemokracie
1. Nahrajte složku do `/aidemokracie/`.
2. Vytvořte prázdnou databázi. Tabulky se vytvoří samy při prvním připojení.
3. Zkopírujte `api/config.sample.php` jako `api/config.php` a vyplňte:
   - přístup k DB,
   - klíč OpenAI API (`openai_key`) a případně model (`openai_model`, výchozí `gpt-5.4-mini`),
   - hash hesla do administrace: `php -r "echo password_hash('heslo', PASSWORD_DEFAULT);"`,
   - `salt` můžete nechat výchozí, aplikace si vygeneruje vlastní.
4. Nastavte webovému serveru zápis do `data/` a `cache/`. Ve `cache/` se ukládá i přihlášení do administrace.
   Kontrolu instalace provede `kontrola.php` (po použití ho smažte).
5. Nastavte cron:
```cron
7 */3 * * *  php /cesta/aidemokracie/cron/collect.php  >/dev/null
37 * * * *   php /cesta/aidemokracie/cron/classify.php >/dev/null
```
   Pokud hosting umí cron jen jako volání URL, doplňte do `api/config.php` řádek `'cron_key' => '…'` (aspoň 32 náhodných znaků)
   a nastavte volání `https://…/aidemokracie/cron/web.php?job=collect&key=…` (každé 3 h) a `…?job=classify&key=…` (každou hodinu).
   Bez `cron_key` je webový cron vypnutý; ostatní soubory ve složce `cron/` zůstávají z webu nedostupné.
6. Administrace je na `/aidemokracie/admin/`. Doporučuji ji navíc chránit přes IP nebo HTTP heslem ve webovém serveru.

## Úprava dat ručně
Upravte `data/cases.json` a nahrajte ho na server. Volitelně spusťte `python3 scripts/build.py`, který obnoví zálohu dat v `index.html` a zkontroluje JSON.
Pole: `type` = video | audio | voice | image | avatar | network; `purpose` = attack | campaign | suppression | fraud | parody;
`actor` = party | individual | unknown | foreign (+ `foreign` = ISO2 státu); `certainty` = confirmed | reported.
`lat`/`lng` jsou nepovinné, bez nich se bod umístí doprostřed země.

## Zdroje a srovnávací databáze
GMF Spitting Images · Political Deepfakes Incidents Database (Purdue) · AI Incident Database · OECD AI Incidents Monitor · ověřovatelé faktů (Demagog.cz, EDMO a další).

## Obrázky k případům
Screenshot přidá `python3 scripts/add_media.py obrazek.png --case <id> --credit "Zdroj" --cs "Popisek" --en "Caption"`.
Skript obrázek zmenší, odstraní metadata, převede na WebP do `media/`, vloží štítek „AI · MANIPULACE“ a doplní pole
`media` k případu (`[{"src":"media/…webp","credit":"…","caption":{"cs":"…","en":"…"}}]`). Pak spusťte `scripts/build.py`.
Zveřejňujeme jen označené statické snímky se zdrojem, žádná videa ani nahrávky.

## Automatické nasazení (GitHub Actions)
Workflow `.github/workflows/deploy.yml` po každé změně ve větvi `main` (a jednou denně) nahraje web přes FTP/FTPS/SFTP.
V Settings → Secrets → Actions nastavte `FTP_HOST`, `FTP_USER`, `FTP_PASSWORD`, `FTP_DIR` (např. `/www/aidemokracie`)
a volitelně `FTP_PROTOCOL` (`ftp` | `ftps` | `sftp`). Bez nich se nasazení přeskočí.
Před nahráním workflow stáhne `data/cases.json` ze serveru a převezme případy schválené v administraci
(`scripts/merge_server.py`), takže se nepřepíšou. Na server se nenahrává `api/config.php`, `cache/`, `kontrola.php`,
`src/`, `scripts/` a nic se na serveru nemaže.
