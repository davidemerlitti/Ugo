<?php
declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use Merlitti\Ugo\NLP\TintLinguisticAnalyzer;

$analyzer = new TintLinguisticAnalyzer(
    baseUrl: 'http://localhost:8012/tint',
    tintLibDir: __DIR__ . '/tint/lib',
);

$sentences = [
    'Io sono Davide',
    'Chi sei?',
    'Chi eri?',
    'Chi sarai?',
    'Chi erano?',
    'Sono stanco',
    'Oggi è una giornata nuvolosa',
    'Prima ho visto Mario',
];

foreach ($sentences as $sentence) {
    echo ">>> {$sentence}\n";
    $result = $analyzer->analyze($sentence);
    foreach ($result->tokens as $token) {
        echo '  ' . $token->toDebugString() . "\n";
        if ($token->isVerb() && $token->rawMorpho !== '') {
            echo "    [raw_morpho: {$token->rawMorpho}]\n";
        }
    }
    echo "\n";
}