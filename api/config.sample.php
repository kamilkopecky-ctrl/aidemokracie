<?php
// Zkopírujte jako api/config.php a vyplňte. config.php NEVKLÁDEJTE do Gitu.
return [
    'db' => ['dsn' => 'mysql:host=localhost;dbname=aidemokracie;charset=utf8mb4', 'user' => 'aidemo', 'pass' => ''],
    // Anthropic API – předtřídění článků (https://console.anthropic.com/)
    'anthropic_key'   => '',
    'anthropic_model' => 'claude-haiku-5-5',
    // Heslo do administrace: vygenerujte  php -r "echo password_hash('VaseHeslo', PASSWORD_DEFAULT);"
    'admin_password_hash' => '',
    // Náhodný řetězec pro anonymní počítadlo návštěv
    'salt' => 'ZMENTE-NA-NAHODNY-RETEZEC',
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
