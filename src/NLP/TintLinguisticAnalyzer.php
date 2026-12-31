<?php
declare(strict_types=1);

namespace Merlitti\Ugo\NLP;

use RuntimeException;

class TintLinguisticAnalyzer implements LinguisticAnalyzerInterface
{
    public function __construct(
        private readonly string $baseUrl = 'http://localhost:8012/tint',
        private readonly ?string $tintLibDir = null,
        private readonly int $timeoutSeconds = 10,
        private readonly int $maxStartRetries = 3,
    ) {
    }

    public function analyze(string $text): AnalysisResult
    {
        $trimmed = trim($text);
        if ($trimmed === '') {
            return new AnalysisResult($text, []);
        }

        $json = $this->fetchFromTint($trimmed);
        $data = json_decode($json, false);

        if (!is_object($data)) {
            throw new RuntimeException('Risposta JSON non valida da Tint.');
        }

        $docDate = isset($data->docDate) && is_string($data->docDate) ? $data->docDate : null;

        if (empty($data->sentences) || !is_array($data->sentences)) {
            return new AnalysisResult($trimmed, [], $docDate);
        }

        $sentence = $data->sentences[0];
        $depsByDependent = $this->indexDependencies($sentence->{'basic-dependencies'} ?? []);

        $tokens = [];
        foreach ($sentence->tokens ?? [] as $rawToken) {
            $index = (int) $rawToken->index;
            $depInfo = $depsByDependent[$index] ?? null;
            $rawMorpho = isset($rawToken->full_morpho) && is_string($rawToken->full_morpho)
                ? $rawToken->full_morpho
                : '';

            $tokens[] = new Token(
                index: $index,
                text: (string) $rawToken->word,
                lemma: (string) $rawToken->lemma,
                pos: (string) $rawToken->pos,
                ner: (string) ($rawToken->ner ?? 'O'),
                depRelation: $depInfo['dep'] ?? null,
                headIndex: $depInfo['governor'] ?? null,
                rawMorpho: $rawMorpho,
                morphoReadings: $this->parseDigiMorph($rawMorpho),
            );
        }

        return new AnalysisResult($trimmed, $tokens, $docDate);
    }

    private function fetchFromTint(string $text): string
    {
        $url = $this->baseUrl . '?text=' . urlencode($text);
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => $this->timeoutSeconds,
                'ignore_errors' => true,
            ],
        ]);

        $attempts = 0;
        while (true) {
            $response = @file_get_contents($url, false, $context);
            if ($response !== false) {
                return $response;
            }

            if ($this->tintLibDir === null || $attempts >= $this->maxStartRetries) {
                throw new RuntimeException("Impossibile contattare Tint all'indirizzo {$this->baseUrl}");
            }

            $attempts++;
            $this->tryStartTintServer();
            sleep(5);
        }
    }

    private function tryStartTintServer(): void
    {
        $realLib = realpath($this->tintLibDir);
        if ($realLib === false) {
            throw new RuntimeException("Cartella Tint lib non trovata: {$this->tintLibDir}");
        }

        $classpath = $realLib . DIRECTORY_SEPARATOR . '*';
        $command = "java -cp \"{$classpath}\" eu.fbk.dh.tint.runner.TintServer";

       if (PHP_OS_FAMILY === 'Windows') {
            pclose(popen("start \"TintServer\" /B {$command} < NUL > NUL 2>&1", 'r'));
        } else {
            exec("{$command} < /dev/null > /dev/null 2>&1 &");
        }
    }

    /**
     * @param array<int, object> $dependencies
     * @return array<int, array{dep: string, governor: int}>
     */
    private function indexDependencies(array $dependencies): array
    {
        $indexed = [];
        foreach ($dependencies as $dep) {
            if (!isset($dep->dependent, $dep->dep, $dep->governor)) {
                continue;
            }
            $indexed[(int) $dep->dependent] = [
                'dep' => (string) $dep->dep,
                'governor' => (int) $dep->governor,
            ];
        }
        return $indexed;
    }

    /**
     * Esempio DigiMorph:
     * "sono essere+v+indic+pres+nil+1+sing essere+v+indic+pres+nil+3+plur"
     *
     * @return MorphoReading[]
     */
    private function parseDigiMorph(string $rawMorpho): array
    {
        if ($rawMorpho === '') {
            return [];
        }

        $chunks = preg_split('/\s+/', trim($rawMorpho)) ?: [];
        // Il primo elemento è la parola di superficie (es. "sono")
        array_shift($chunks);

        $readings = [];
        $seen = [];

        foreach ($chunks as $chunk) {
            if (!str_contains($chunk, '+') || isset($seen[$chunk])) {
                continue;
            }
            $seen[$chunk] = true;

            $reading = $this->parseMorphoChunk($chunk);
            if ($reading !== null) {
                $readings[] = $reading;
            }
        }

        return $readings;
    }

    private function parseMorphoChunk(string $chunk): ?MorphoReading
    {
        $parts = explode('+', $chunk);
        if (count($parts) < 2) {
            return null;
        }

        $lemma = $parts[0];
        $category = $parts[1];

        if ($category === 'v') {
            $mood = self::cleanFeature($parts[2] ?? null);
            $rawTense = self::cleanFeature($parts[3] ?? null);
            $gender = self::cleanFeature($parts[4] ?? null);
            $personRaw = self::cleanFeature($parts[5] ?? null);
            $number = self::cleanFeature($parts[6] ?? null);

            return new MorphoReading(
                lemma: $lemma,
                category: $category,
                mood: $mood,
                tense: VerbTense::fromDigiMorph($rawTense),
                rawTense: $rawTense,
                person: ($personRaw !== null && ctype_digit($personRaw)) ? (int) $personRaw : null,
                number: $number,
                gender: $gender,
                raw: $chunk,
            );
        }

        if ($category === 'pron') {
            $gender = self::cleanFeature($parts[3] ?? null);
            $personRaw = self::cleanFeature($parts[4] ?? null);
            $number = self::cleanFeature($parts[5] ?? null);

            return new MorphoReading(
                lemma: $lemma,
                category: $category,
                person: ($personRaw !== null && ctype_digit($personRaw)) ? (int) $personRaw : null,
                number: $number,
                gender: $gender,
                raw: $chunk,
            );
        }

        if ($category === 'n' || $category === 'adj') {
            return new MorphoReading(
                lemma: $lemma,
                category: $category,
                number: self::cleanFeature($parts[3] ?? null),
                gender: self::cleanFeature($parts[2] ?? null),
                raw: $chunk,
            );
        }

        return new MorphoReading(
            lemma: $lemma,
            category: $category,
            raw: $chunk,
        );
    }

    private static function cleanFeature(?string $value): ?string
    {
        if ($value === null || $value === '' || $value === 'nil' || $value === '_') {
            return null;
        }
        return $value;
    }
}