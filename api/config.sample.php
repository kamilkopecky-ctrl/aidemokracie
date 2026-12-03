<?php
// Zkopírujte jako api/config.php a vyplňte. config.php NEVKLÁDEJTE do Gitu.
return [
    'db' => ['dsn' => 'mysql:host=localhost;dbname=aidemokracie;charset=utf8mb4', 'user' => 'aidemo', 'pass' => ''],
    // AI předtřídění článků: 'openai' nebo 'anthropic'
    'ai_provider'     => 'openai',
    // OpenAI API (https://platform.openai.com/api-keys) – stačí levný model řady „mini“
    'openai_key'      => '',
    'openai_model'    => 'gpt-5.4-mini',
    // Anthropic API (nepovinné, jen při ai_provider = 'anthropic')
    'anthropic_key'   => '',
    'anthropic_model' => 'claude-haiku-5-5',
    // Heslo do administrace: vygenerujte  php -r "echo password_hash('VaseHeslo', PASSWORD_DEFAULT);"
    'admin_password_hash' => '',
    // Náhodný řetězec pro anonymní počítadlo návštěv
    'salt' => 'ZMENTE-NA-NAHODNY-RETEZEC',
    // Tajný klíč pro spouštění cronu přes URL (cron/web.php), aspoň 32 znaků. Prázdný = webový cron vypnutý.
    // Vygenerujte:  php -r "echo bin2hex(random_bytes(24));"
    'cron_key' => '',
    // Kolik sekund smí jeden běh cronu pracovat (hosting může dlouhé PHP běhy ukončit). Výchozí 25.
    // 'cron_budget' => 25,
    // Vyhledávací dotazy pro sběr kandidátů: [dotaz, jazyk, země pro Google News]
    'queries' => [
        ['deepfake volby', 'cs', 'CZ'], ['deepfake politik', 'cs', 'CZ'], ['umělá inteligence předvolební kampaň', 'cs', 'CZ'],
        ['deepfake voľby', 'sk', 'SK'],
        ['deepfake election', 'en', 'US'], ['AI voice clone election', 'en', 'US'], ['AI-generated video candidate', 'en', 'GB'],
        ['deepfake robocall', 'en', 'US'], ['AI disinformation election', 'en', 'GB'],
        ['KI-Fake Wahl', 'de', 'DE'], ['Deepfake Wahlkampf', 'de', 'DE'],
        ['deepfake wybory', 'pl', 'PL'], ['deepfake választás', 'hu', 'HU'],
        ['deepfake élection', 'fr', 'FR'], ['deepfake elecciones', 'es', 'ES'], ['deepfake eleições', 'pt-BR', 'BR'],
    ],
];
