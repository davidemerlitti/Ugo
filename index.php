<?php
declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use Merlitti\Ugo\IO\ConsoleChannel;
use Merlitti\Ugo\Memory\SqliteKnowledgeBase;
use Merlitti\Ugo\NLP\TintLinguisticAnalyzer;
use Merlitti\Ugo\Ugo;

$analyzer = new TintLinguisticAnalyzer(
    baseUrl: 'http://localhost:8012/tint',
    tintLibDir: __DIR__ . '/tint/lib',
);

$kb = new SqliteKnowledgeBase(__DIR__ . '/data/ugo.sqlite');
$kb->seedDefaultOntology();

$channel = new ConsoleChannel(debug: true);

$ugo = new Ugo(
    analyzer: $analyzer,
    kb: $kb,
    channel: $channel,
    assetsDir: __DIR__ . '/assets',
);

$ugo->run();