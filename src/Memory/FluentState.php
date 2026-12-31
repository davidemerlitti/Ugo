<?php
declare(strict_types=1);

namespace Merlitti\Ugo\Memory;

use DateTimeImmutable;

readonly class FluentState
{
    public function __construct(
        public int $eventId,
        public string $subject,
        public string $predicate,
        public string $object,
        public DateTimeImmutable $startedAt,
        public DateTimeImmutable $evaluatedAt,
        public DecayProfile $decayProfile,
        public float $validity,
        public ValidityStatus $status,
        public string $source,
    ) {
    }
}