<?php
declare(strict_types=1);

namespace Merlitti\Ugo;

use DateTimeImmutable;
use Merlitti\Ugo\Brain\ItalianConjugator;
use Merlitti\Ugo\Brain\TemporalContext;
use Merlitti\Ugo\Brain\TemporalResolver;
use Merlitti\Ugo\IO\ChannelInterface;
use Merlitti\Ugo\Memory\DecayProfile;
use Merlitti\Ugo\Memory\FluentState;
use Merlitti\Ugo\Memory\KnowledgeBaseInterface;
use Merlitti\Ugo\Memory\ValidityStatus;
use Merlitti\Ugo\NLP\AnalysisResult;
use Merlitti\Ugo\NLP\LinguisticAnalyzerInterface;
use Merlitti\Ugo\NLP\Token;
use Merlitti\Ugo\NLP\VerbTense;

class Ugo
{
    private const CLITICS = [
        'mi' => 'io',
        'ti' => 'tu',
        'si' => 'lui',
        'ci' => 'noi',
        'vi' => 'voi',
    ];

    private const COMMAND_ALIASES = [
        'morire' => 'uscire',
        'terminare' => 'uscire',
        'basta' => 'uscire',
    ];

    private const SHORT_TERM_ADJECTIVES = [
        'stanco', 'riposato', 'felice', 'triste', 'infelice', 'arrabbiato',
        'affamato', 'assetato', 'assonnato', 'malato', 'annoiato', 'contento',
        'nervoso', 'preoccupato', 'caldo', 'freddo',
    ];

    private const WEATHER_ADJECTIVES = [
        'nuvoloso', 'soleggiato', 'sereno', 'piovoso', 'ventoso', 'nebbioso', 'bello', 'brutto',
    ];

    private const WEEKDAYS = [
        1 => 'lunedì',
        2 => 'martedì',
        3 => 'mercoledì',
        4 => 'giovedì',
        5 => 'venerdì',
        6 => 'sabato',
        7 => 'domenica',
    ];

    /** @var string[] */
    private array $greetings = [];

    /** @var string[] */
    private array $commands = [];

    private bool $running = false;

    public function __construct(
        private readonly LinguisticAnalyzerInterface $analyzer,
        private readonly KnowledgeBaseInterface $kb,
        private readonly ChannelInterface $channel,
        private readonly string $assetsDir,
        private readonly TemporalResolver $temporalResolver = new TemporalResolver(),
        private readonly ItalianConjugator $conjugator = new ItalianConjugator(),
    ) {
        $this->loadAssets();
        $this->ensureSelfIdentity();
    }

    public function run(): void
    {
        $this->running = true;
        $this->greet();

        while ($this->running) {
            $input = $this->channel->read();
            if ($input === null) {
                break;
            }
            if ($input === '') {
                continue;
            }

            $this->handleInput($input);
        }
    }

    public function handleInput(string $input): void
    {
        $analysis = $this->analyzer->analyze($input);
        if ($analysis->isEmpty()) {
            return;
        }

        $debugTokens = implode(' ', array_map(
            static fn(Token $t) => $t->toDebugString(),
            $analysis->tokens
        ));
        $this->channel->writeDebug($debugTokens);

        if ($analysis->endsWithText('?')) {
            $this->channel->writeDebug("[È una domanda: rispondo]");
            $this->reply($analysis);
            return;
        }

        $first = $analysis->first();
        if ($first !== null && in_array(mb_strtolower($first->text), $this->greetings, true)) {
            $this->channel->writeDebug("[È un saluto: saluto]");
            $this->greet();
            return;
        }

        if ($first !== null && $this->isCommand($first)) {
            $this->channel->writeDebug("[È un comando: eseguo]");
            $this->executeCommand($first);
            return;
        }

        $this->channel->writeDebug("[È un'affermazione: imparo]");
        $this->learn($analysis);
    }

    private function greet(): void
    {
        $this->channel->write('Ciao');

        // Trigger empatico: controlla se ci sono stati personali nella "zona grigia"
        $uncertain = $this->kb->findUncertainStates(subject: 'io');
        foreach ($uncertain as $state) {
            if ($state->predicate === 'essere') {
                $this->channel->write("A proposito, sei ancora {$state->object}?");
                break;
            }
        }
    }

    private function learn(AnalysisResult $analysis): void
    {
        $temporal = $this->temporalResolver->resolve($analysis);
        $tokens = $analysis->tokens;
        $raw = $analysis->rawText;

        // 1. "Io sono Davide" / "Tu sei Ugo" -> [PE, V, SP]
        if ($analysis->matchesPosPattern(['PE', 'V', 'SP'])) {
            $subject = mb_strtolower($tokens[0]->lemma);
            $verb = mb_strtolower($tokens[1]->lemma);
            $object = $tokens[2]->text;

            $this->kb->assertState($subject, $verb, $object, DecayProfile::Permanent, $temporal->point, rawText: $raw);
            if ($verb === 'essere' && $tokens[2]->ner === 'PER') {
                $this->kb->assertState($subject, 'chiamare', $object, DecayProfile::Permanent, $temporal->point, source: 'inference', rawText: $raw);
            }
            $this->channel->write("Ok, ho memorizzato.");
            return;
        }

        // 2. "Davide ama Maria" -> [SP, V, SP]
        if ($analysis->matchesPosPattern(['SP', 'V', 'SP'])) {
            $this->kb->assertState($tokens[0]->text, mb_strtolower($tokens[1]->lemma), $tokens[2]->text, DecayProfile::Permanent, $temporal->point, rawText: $raw);
            $this->channel->write("Ok, ho memorizzato.");
            return;
        }

        // 3. "Io sono stanco" -> [PE, V, A]
        if ($analysis->matchesPosPattern(['PE', 'V', 'A'])) {
            $subject = mb_strtolower($tokens[0]->lemma);
            $verb = mb_strtolower($tokens[1]->lemma);
            $adj = mb_strtolower($tokens[2]->lemma);
            $decay = $this->chooseAdjectiveDecay($adj);

            $this->kb->assertState($subject, $verb, $adj, $decay, $temporal->point, rawText: $raw);
            $this->channel->write("Ok, ho capito che " . $this->conjugator->composeStatement($subject, $verb, $adj) . ".");
            return;
        }

        // 4. "Sono stanco" (soggetto sottinteso!) -> [V, A]
        if ($analysis->matchesPosPattern(['V', 'A'])) {
            $subject = $this->inferSubjectFromVerb($tokens[0], $tokens[1]);
            $verb = mb_strtolower($tokens[0]->lemma);
            $adj = mb_strtolower($tokens[1]->lemma);

            if ($subject !== null) {
                $decay = $this->chooseAdjectiveDecay($adj);
                $this->kb->assertState($subject, $verb, $adj, $decay, $temporal->point, rawText: $raw);
                $this->channel->write("Ok, ho capito che " . $this->conjugator->composeStatement($subject, $verb, $adj) . ".");
                return;
            }
        }

        // 5. "Sono a casa" / "Io sono a casa" -> [V, E, S] o [PE, V, E, S]
        if ($analysis->matchesPosPattern(['V', 'E', 'S']) && mb_strtolower($tokens[0]->lemma) === 'essere') {
            $subject = $this->inferSubjectFromVerb($tokens[0], $tokens[2]);
            if ($subject !== null) {
                $place = mb_strtolower($tokens[2]->lemma);
                $this->kb->assertState($subject, 'posizione', $place, DecayProfile::ShortTerm, $temporal->point, rawText: $raw);
                $this->channel->write("Ok, ho capito che ti trovi a {$place}.");
                return;
            }
        }
        if ($analysis->matchesPosPattern(['PE', 'V', 'E', 'S']) && mb_strtolower($tokens[1]->lemma) === 'essere') {
            $subject = mb_strtolower($tokens[0]->lemma);
            $place = mb_strtolower($tokens[3]->lemma);
            $this->kb->assertState($subject, 'posizione', $place, DecayProfile::ShortTerm, $temporal->point, rawText: $raw);
            $this->channel->write("Ok, ho capito.");
            return;
        }

        // 6. "Il mio nome è Davide" -> [RD, AP, S, V, SP]
        if ($analysis->matchesPosPattern(['RD', 'AP', 'S', 'V', 'SP'])) {
            $ap = mb_strtolower($tokens[1]->lemma);
            $noun = mb_strtolower($tokens[2]->lemma);
            $verb = mb_strtolower($tokens[3]->lemma);
            $name = $tokens[4]->text;

            if ($noun === 'nome' && $verb === 'essere') {
                $subject = match ($ap) {
                    'mio' => 'io',
                    'tuo' => 'tu',
                    default => null,
                };
                if ($subject !== null) {
                    $this->kb->assertState($subject, 'essere', $name, DecayProfile::Permanent, $temporal->point, rawText: $raw);
                    $this->kb->assertState($subject, 'chiamare', $name, DecayProfile::Permanent, $temporal->point, source: 'inference', rawText: $raw);
                    $this->channel->write("Piacere di saperlo!");
                    return;
                }
            }
        }

        // 7. "Oggi è una giornata nuvolosa" -> [B, V, RI, S, A]
        if ($analysis->matchesPosPattern(['B', 'V', 'RI', 'S', 'A'])) {
            $adj = mb_strtolower($tokens[4]->lemma);
            $this->kb->assertState('meteo', 'essere', $adj, DecayProfile::Daily, $temporal->point, rawText: $raw);
            $this->channel->write("Ok, ho imparato che il tempo ({$temporal->label}) è {$adj}.");
            return;
        }

        // 8. "Oggi è nuvoloso" / "Ieri era sereno" -> [B, V, A]
        if ($analysis->matchesPosPattern(['B', 'V', 'A'])) {
            $adj = mb_strtolower($tokens[2]->lemma);
            $target = in_array($adj, self::WEATHER_ADJECTIVES, true) ? 'meteo' : 'giorno';
            $this->kb->assertState($target, 'essere', $adj, DecayProfile::Daily, $temporal->point, rawText: $raw);
            $this->channel->write("Ok, ho memorizzato.");
            return;
        }

        // 9. "Oggi è venerdì" -> [B, V, S] (con controllo di coerenza sul calendario reale!)
        if ($analysis->matchesPosPattern(['B', 'V', 'S'])) {
            $dayWord = mb_strtolower($tokens[2]->lemma);
            if (in_array($dayWord, self::WEEKDAYS, true)) {
                $realWeekday = self::WEEKDAYS[(int) $temporal->point->format('N')];
                if ($dayWord !== $realWeekday) {
                    $dateStr = $temporal->point->format('d/m/Y');
                    $this->channel->write("Falso! Il {$dateStr} è {$realWeekday}, non {$dayWord}.");
                    return;
                }
            }
            $this->kb->assertState('giorno', 'essere', $dayWord, DecayProfile::Daily, $temporal->point, rawText: $raw);
            $this->channel->write("Ok, confermato!");
            return;
        }

        // 10. "Prima ho visto Mario" -> [B, VA, V, SP]
        if ($analysis->matchesPosPattern(['B', 'VA', 'V', 'SP'])) {
            $subject = $this->inferSubjectFromVerb($tokens[1]) ?? 'io';
            $verb = $this->normalizeVerbLemma($tokens[2], hasAux: true);
            $object = $tokens[3]->text;

            $this->kb->recordAction($subject, $verb, $object, $temporal->point, rawText: $raw);
            $this->channel->write("Ok, ho registrato questo evento nella mia memoria.");
            return;
        }

        $this->channel->write("Non ho capito :-(");
    }

    private function reply(AnalysisResult $analysis): void
    {
        $temporal = $this->temporalResolver->resolve($analysis);
        $tokens = $analysis->tokens;

        // 1. "Chi sei?" / "Chi eri?" / "Chi sarai?" / "Chi erano?" -> [['PQ', 'PR'], 'V', 'FS']
        if ($analysis->matchesPosPattern([['PQ', 'PR'], 'V', 'FS'])) {
            $pronoun = mb_strtolower($tokens[0]->lemma);
            $verbToken = $tokens[1];
            $verb = mb_strtolower($verbToken->lemma);

            if ($pronoun === 'chi' && $verb === 'essere') {
                if ($temporal->isFuture()) {
                    $this->channel->write("Non lo so");
                    return;
                }

                $subject = $this->inferSubjectFromVerb($verbToken);
                if ($subject === null) {
                    $this->channel->write("Non lo so");
                    return;
                }

                $this->replyWithStates($subject, 'essere', $temporal, onlyNames: true);
                return;
            }
        }

        // 2. "Chi sei tu?" / "Chi sono io?" -> [['PQ', 'PR'], 'V', 'PE', 'FS']
        if ($analysis->matchesPosPattern([['PQ', 'PR'], 'V', 'PE', 'FS'])) {
            if (mb_strtolower($tokens[0]->lemma) === 'chi') {
                if ($temporal->isFuture()) {
                    $this->channel->write("Non lo so");
                    return;
                }
                $this->replyWithStates(mb_strtolower($tokens[2]->lemma), mb_strtolower($tokens[1]->lemma), $temporal, onlyNames: true);
                return;
            }
        }

        // 3. "Tu chi sei?" -> ['PE', ['PQ', 'PR'], 'V', 'FS']
        if ($analysis->matchesPosPattern(['PE', ['PQ', 'PR'], 'V', 'FS'])) {
            if (mb_strtolower($tokens[1]->lemma) === 'chi') {
                if ($temporal->isFuture()) {
                    $this->channel->write("Non lo so");
                    return;
                }
                $this->replyWithStates(mb_strtolower($tokens[0]->lemma), mb_strtolower($tokens[2]->lemma), $temporal, onlyNames: true);
                return;
            }
        }

        // 4. "Qual è il tuo nome?" -> ['PQ', 'V', 'RD', 'AP', 'S', 'FS']
        if ($analysis->matchesPosPattern(['PQ', 'V', 'RD', 'AP', 'S', 'FS'])) {
            if (mb_strtolower($tokens[0]->lemma) === 'qual' && mb_strtolower($tokens[4]->lemma) === 'nome') {
                $subject = match (mb_strtolower($tokens[3]->lemma)) {
                    'tuo' => 'tu',
                    'mio' => 'io',
                    default => null,
                };
                if ($subject !== null) {
                    $this->replyWithStates($subject, 'essere', $temporal, onlyNames: true);
                    return;
                }
            }
        }

        // 5. "Come ti chiami?" / "Come mi chiamo?" -> [['CS', 'B', 'PQ'], 'PC', 'V', 'FS']
        if ($analysis->matchesPosPattern([['CS', 'B', 'PQ'], 'PC', 'V', 'FS'])) {
            $clitic = mb_strtolower($tokens[1]->lemma);
            if (mb_strtolower($tokens[0]->lemma) === 'come' && isset(self::CLITICS[$clitic])) {
                $this->replyWithStates(self::CLITICS[$clitic], mb_strtolower($tokens[2]->lemma), $temporal);
                return;
            }
        }

        // 6. "Come sto?" / "Come stavo ieri?" -> [['CS', 'B', 'PQ'], 'V', ...]
        if (
            $analysis->matchesPosPattern([['CS', 'B', 'PQ'], 'V', 'FS'])
            || $analysis->matchesPosPattern([['CS', 'B', 'PQ'], 'V', 'B', 'FS'])
        ) {
            $first = mb_strtolower($tokens[0]->lemma);
            $verbToken = $tokens[1];
            $verbLemma = mb_strtolower($verbToken->lemma);

            if ($first === 'come' && in_array($verbLemma, ['stare', 'essere'], true)) {
                $subject = $this->inferSubjectFromVerb($verbToken);
                if ($subject !== null) {
                    $this->replyWithStates($subject, 'essere', $temporal, onlyAdjectives: true);
                    return;
                }
            }

            if ($first === 'dove' && $verbLemma === 'essere') {
                $subject = $this->inferSubjectFromVerb($verbToken);
                if ($subject !== null) {
                    $this->replyWithStates($subject, 'posizione', $temporal);
                    return;
                }
            }
        }

        // 7. Domande sul tempo atmosferico o sul giorno ("Com'è il tempo oggi?", "Cosa è oggi?", "Che giorno è oggi?")
        $lemmas = array_map(static fn(Token $t) => mb_strtolower($t->lemma), $tokens);
        if (in_array('tempo', $lemmas, true) || in_array('meteo', $lemmas, true)) {
            $this->replyWithStates('meteo', 'essere', $temporal);
            return;
        }
        if (in_array('giorno', $lemmas, true) || $analysis->matchesPosPattern(['PQ', ['V', 'VA'], 'B', 'FS'])) {
            $weekday = self::WEEKDAYS[(int) $temporal->point->format('N')];
            $dateStr = $temporal->point->format('d/m/Y');
            $verb = $temporal->isPast() ? 'era' : 'è';
            $this->channel->write("Il {$dateStr} {$verb} {$weekday}.");
            return;
        }

        // 8. "Chi ho visto prima?" -> [['PQ', 'PR'], 'VA', 'V', 'B', 'FS'] o [['PQ', 'PR'], 'VA', 'V', 'FS']
        if (
            $analysis->matchesPosPattern([['PQ', 'PR'], 'VA', 'V', 'B', 'FS'])
            || $analysis->matchesPosPattern([['PQ', 'PR'], 'VA', 'V', 'FS'])
        ) {
            if (mb_strtolower($tokens[0]->lemma) === 'chi') {
                $subject = $this->inferSubjectFromVerb($tokens[1]) ?? 'io';
                $verb = $this->normalizeVerbLemma($tokens[2], hasAux: true);
                $events = $this->kb->findActions(
                    subject: $subject,
                    predicate: $verb,
                    from: $temporal->windowStart,
                    to: $temporal->windowEnd,
                );
                if ($events === []) {
                    $this->channel->write("Non lo so");
                    return;
                }
                foreach ($events as $ev) {
                    $this->channel->write("Alle {$ev->happenedAt->format('H:i')} hai incontrato/visto {$ev->object}.");
                }
                return;
            }
        }

        $this->channel->write("Non so rispondere :-(");
    }

    private function replyWithStates(
        string $subject,
        string $predicate,
        TemporalContext $temporal,
        bool $onlyNames = false,
        bool $onlyAdjectives = false,
    ): void {
        $states = $this->kb->holdsAt($subject, $predicate, $temporal->point);

        // Filtra nomi propri vs stati/aggettivi quando il contesto della domanda lo richiede
        $states = array_values(array_filter($states, static function (FluentState $s) use ($onlyNames, $onlyAdjectives): bool {
            $startsUpper = preg_match('/^\p{Lu}/u', $s->object) === 1;
            if ($onlyNames) {
                return $startsUpper;
            }
            if ($onlyAdjectives) {
                return !$startsUpper;
            }
            return true;
        }));

        if ($states === []) {
            $this->channel->write("Non lo so");
            return;
        }

        $outTense = $temporal->isPast() ? VerbTense::Imperfect : VerbTense::Present;
        $prefix = match ($temporal->label) {
            'yesterday' => 'ieri',
            'before' => 'prima',
            default => null,
        };

        foreach ($states as $state) {
            if ($predicate === 'posizione') {
                $verb = $this->conjugator->conjugate('essere', $subject === 'io' ? 2 : ($subject === 'tu' ? 1 : 3), $outTense);
                $subjOut = $subject === 'io' ? 'tu' : ($subject === 'tu' ? 'io' : $subject);
                $sentence = trim(($prefix ? "{$prefix} " : '') . "{$subjOut} {$verb} a {$state->object}");
            } else {
                $sentence = $this->conjugator->composeStatement($state->subject, $state->predicate, $state->object, $outTense, $prefix);
            }

            if ($state->status === ValidityStatus::Uncertain) {
                $this->channel->write("Non sono del tutto sicuro, ma forse {$sentence}");
            } else {
                $this->channel->write($sentence);
            }
        }
    }

    private function isCommand(Token $token): bool
    {
        $lemma = mb_strtolower($token->lemma);
        $text = mb_strtolower($token->text);
        return in_array($lemma, $this->commands, true)
            || in_array($text, $this->commands, true)
            || isset(self::COMMAND_ALIASES[$lemma]);
    }

    private function executeCommand(Token $token): void
    {
        $command = mb_strtolower($token->lemma);
        if (isset(self::COMMAND_ALIASES[$command])) {
            $command = self::COMMAND_ALIASES[$command];
        }

        match ($command) {
            'uscire' => $this->cmdExit(),
            'dimenticare' => $this->cmdForget(),
            'dump' => $this->cmdDump(),
            default => $this->channel->write("Impossibile eseguire il comando '{$command}'"),
        };
    }

    private function cmdExit(): void
    {
        $this->channel->write('Ciao!');
        $this->running = false;
    }

    private function cmdForget(): void
    {
        $this->kb->clear();
        $this->ensureSelfIdentity();
        $this->channel->write('Ho dimenticato tutto.');
    }

    private function cmdDump(): void
    {
        $events = $this->kb->getAllEvents();
        if ($events === []) {
            $this->channel->write('[KB vuota]');
            return;
        }
        $this->channel->write('--- TIMELINE EVENTI IN SQLITE ---');
        foreach ($events as $ev) {
            $this->channel->write(sprintf(
                '#%d [%s] (%s | %s) %s -> %s -> %s',
                $ev->id,
                $ev->happenedAt->format('Y-m-d H:i:s'),
                $ev->type->value,
                $ev->decayProfile->value,
                $ev->subject,
                $ev->predicate,
                $ev->object,
            ));
        }
    }

    private function inferSubjectFromVerb(Token $verb, ?Token $complement = null): ?string
    {
        $persons = $verb->getPersons();
        if ($persons === []) {
            return null;
        }

        // Caso ambiguo tipico dell'italiano: "sono" (1ª singolare vs 3ª plurale)
        if (in_array(1, $persons, true) && in_array(3, $persons, true)) {
            if ($complement !== null) {
                foreach ($complement->morphoReadings as $r) {
                    if ($r->number === 'plur') {
                        return 'loro';
                    }
                    if ($r->number === 'sing') {
                        return 'io';
                    }
                }
            }
            return 'io';
        }

        $person = $persons[0];
        $isPlural = false;
        foreach ($verb->morphoReadings as $r) {
            if ($r->category === 'v' && $r->person === $person && $r->number === 'plur') {
                $isPlural = true;
                break;
            }
        }

        return match ($person) {
            1 => $isPlural ? 'noi' : 'io',
            2 => $isPlural ? 'voi' : 'tu',
            3 => $isPlural ? 'loro' : 'lui',
            default => null,
        };
    }

    private function chooseAdjectiveDecay(string $adjective): DecayProfile
    {
        if (in_array($adjective, self::SHORT_TERM_ADJECTIVES, true)) {
            return DecayProfile::ShortTerm;
        }
        return DecayProfile::Permanent;
    }

    private function normalizeVerbLemma(Token $verb, bool $hasAux): string
    {
        $lemma = mb_strtolower($verb->lemma);
        // Workaround per Tint 2016 che lemmatizza "ho visto" come "vistare"
        if ($hasAux && mb_strtolower($verb->text) === 'visto' && $lemma === 'vistare') {
            return 'vedere';
        }
        return $lemma;
    }

    private function ensureSelfIdentity(): void
    {
        if ($this->kb->holdsAt('tu', 'essere') === []) {
            $this->kb->assertState('tu', 'essere', 'Ugo', DecayProfile::Permanent, source: 'system');
        }
        if ($this->kb->holdsAt('tu', 'chiamare') === []) {
            $this->kb->assertState('tu', 'chiamare', 'Ugo', DecayProfile::Permanent, source: 'system');
        }
    }

    private function loadAssets(): void
    {
        $this->greetings = $this->readWordList('greetings.txt');
        $this->commands = $this->readWordList('commands.txt');
    }

    /**
     * @return string[]
     */
    private function readWordList(string $filename): array
    {
        $path = rtrim($this->assetsDir, '/\\') . DIRECTORY_SEPARATOR . $filename;
        if (!is_file($path)) {
            return [];
        }
        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        return array_values(array_filter(array_map(
            static fn(string $line) => mb_strtolower(trim($line)),
            $lines
        )));
    }
}
