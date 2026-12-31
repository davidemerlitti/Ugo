<?php
declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use Merlitti\Ugo\Memory\DecayProfile;
use Merlitti\Ugo\Memory\SqliteKnowledgeBase;

$kb = new SqliteKnowledgeBase(':memory:');
$kb->seedDefaultOntology();

$t1000 = new DateTimeImmutable('2026-12-31 10:00:00');
$t1015 = new DateTimeImmutable('2026-12-31 10:15:00');
$t1100 = new DateTimeImmutable('2026-12-31 11:00:00');
$t1200 = new DateTimeImmutable('2026-12-31 12:00:00');
$t1400 = new DateTimeImmutable('2026-12-31 14:00:00');
$tDomani = new DateTimeImmutable('2027-01-01 10:00:00');

// 1. Identità permanente
$kb->assertState('io', 'essere', 'Davide', DecayProfile::Permanent, $t1000);
$kb->assertState('tu', 'essere', 'Ugo', DecayProfile::Permanent, $t1000);

// 2. Stanchezza alle 10:00 (ShortTerm)
$kb->assertState('io', 'essere', 'stanco', DecayProfile::ShortTerm, $t1000, rawText: 'Sono stanco');

echo "=== 1. STANCAHEZZA NEL TEMPO ===\n";
foreach (['10:15' => $t1015, '12:00' => $t1200, 'Domani 10:00' => $tDomani] as $label => $time) {
    $states = $kb->holdsAt('io', 'essere', $time, includeExpired: true);
    echo "Al tempo {$label}:\n";
    foreach ($states as $s) {
        echo "  - {$s->subject} {$s->predicate} {$s->object} => validità={$s->validity} ({$s->status->value})\n";
    }
}

echo "\n=== 2. TRIGGER EMPATICO ALLE 12:00 ===\n";
foreach ($kb->findUncertainStates($t1200, 'io') as $u) {
    echo "  [UGO potrebbe chiedere] Ancora {$u->object}? (validità={$u->validity})\n";
}

// 3. Clipping retroattivo non-monotono!
echo "\n=== 3. CLIPPING RETROATTIVO (POSIZIONE) ===\n";
$kb->assertState('io', 'posizione', 'casa', DecayProfile::ShortTerm, $t1000, rawText: 'Sono a casa');
$prima = $kb->holdsAt('io', 'posizione', $t1200);
echo "Prima di sapere delle 11:00, dov'ero alle 12:00? " . ($prima[0]->object ?? 'ignoto') . "\n";

// Più tardi informiamo UGO di un evento passato alle 11:00
$kb->assertState('io', 'posizione', 'fuori', DecayProfile::ShortTerm, $t1100, rawText: 'Alle 11 sono uscito');
$dopo12 = $kb->holdsAt('io', 'posizione', $t1200);
$dopo1015 = $kb->holdsAt('io', 'posizione', $t1015);
echo "Dopo aver saputo delle 11:00, dov'ero alle 12:00? " . ($dopo12[0]->object ?? 'ignoto') . "\n";
echo "Ma dov'ero alle 10:15? " . ($dopo1015[0]->object ?? 'ignoto') . "\n";

// 4. Meteo con incompatibilità (nuvoloso -> soleggiato)
echo "\n=== 4. METEO (INCOMPATIBILITÀ) ===\n";
$kb->assertState('meteo', 'essere', 'nuvoloso', DecayProfile::Daily, $t1000, rawText: 'Oggi è una giornata nuvolosa');
$kb->assertState('meteo', 'essere', 'soleggiato', DecayProfile::Daily, $t1400, rawText: 'È uscito il sole');
echo "Meteo alle 12:00: " . ($kb->holdsAt('meteo', 'essere', $t1200)[0]->object ?? 'ignoto') . "\n";
echo "Meteo alle 14:00: " . ($kb->holdsAt('meteo', 'essere', $t1400)[0]->object ?? 'ignoto') . "\n";
echo "Meteo domani: " . ($kb->holdsAt('meteo', 'essere', $tDomani)[0]->object ?? 'scaduto/ignoto') . "\n";

// 5. Evento puntuale nel passato
echo "\n=== 5. EVENTI STORICI ===\n";
$kb->recordAction('io', 'vedere', 'Mario', $t1015, rawText: 'Prima ho visto Mario');
foreach ($kb->findActions(subject: 'io', from: $t1000, to: $t1200) as $ev) {
    echo "  - [{$ev->happenedAt->format('H:i')}] {$ev->subject} {$ev->predicate} {$ev->object}\n";
}

