<?php
declare(strict_types=1);

namespace Merlitti\Ugo\NLP;

readonly class Token
{
    /**
     * @param MorphoReading[] $morphoReadings
     */
    public function __construct(
        public int $index,
        public string $text,
        public string $lemma,
        public string $pos,
        public string $ner = 'O',
        public ?string $depRelation = null,
        public ?int $headIndex = null,
        public string $rawMorpho = '',
        public array $morphoReadings = [],
    ) {
    }

    public function isVerb(): bool
    {
        return in_array($this->pos, ['V', 'VA', 'VM'], true);
    }

    public function isPunctuation(): bool
    {
        return in_array($this->pos, ['FS', 'FF', 'FC', 'FB'], true);
    }

    /**
     * @return VerbTense[]
     */
    public function getVerbTenses(): array
    {
        if (!$this->isVerb()) {
            return [];
        }

        $tenses = [];
        foreach ($this->morphoReadings as $reading) {
            if ($reading->category === 'v' && $reading->tense !== null) {
                $tenses[$reading->tense->value] = $reading->tense;
            }
        }
        return array_values($tenses);
    }

    /**
     * @return int[]
     */
    public function getPersons(): array
    {
        $isPronoun = str_starts_with($this->pos, 'P');
        if (!$this->isVerb() && !$isPronoun) {
            return [];
        }

        $expectedCategory = $this->isVerb() ? 'v' : 'pron';
        $persons = [];
        foreach ($this->morphoReadings as $reading) {
            if ($reading->category !== $expectedCategory) {
                continue;
            }
            if ($reading->person !== null) {
                $persons[$reading->person] = $reading->person;
            }
        }
        return array_values($persons);
    }

    public function hasTense(VerbTense $tense): bool
    {
        return in_array($tense, $this->getVerbTenses(), true);
    }

    public function hasPerson(int $person): bool
    {
        return in_array($person, $this->getPersons(), true);
    }

    public function toDebugString(): string
    {
        $parts = [
            "text:{$this->text}",
            "lemma:{$this->lemma}",
            "pos:{$this->pos}",
        ];

        if ($this->ner !== 'O') {
            $parts[] = "ner:{$this->ner}";
        }

        if ($this->depRelation !== null) {
            $parts[] = "dep:{$this->depRelation}->{$this->headIndex}";
        }

        $tenses = array_map(fn(VerbTense $t) => $t->value, $this->getVerbTenses());
        if ($tenses !== []) {
            $parts[] = 'tense:' . implode('|', $tenses);
        }

        $persons = $this->getPersons();
        if ($persons !== []) {
            $parts[] = 'pers:' . implode('|', $persons);
        }

        return '{' . implode(' ', $parts) . '}';
    }
}