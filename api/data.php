<?php
// Vrací aktuální data případů (data/cases.json).
require __DIR__ . '/lib.php';
json_out(['cases' => read_json('data/cases.json')], 300);
