<?php
declare(strict_types=1);

namespace Merlitti\Ugo\NLP;

readonly class MorphoReading
{
    public function __construct(
        public string $lemma,
        public string $category,
        public ?string $mood = null,
        public ?VerbTense $tense = null,
        public ?string $rawTense = null,
        public ?int $person = null,
        public ?string $number = null,
        public ?string $gender = null,
        public string $raw = '',
    ) {
    }
}