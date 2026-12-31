<?php
declare(strict_types=1);

namespace Merlitti\Ugo\Memory;

use DateTimeImmutable;

readonly class TimelineEvent
{
    public function __construct(
        public int $id,
        public EventType $type,
        public string $subject,
        public string $predicate,
        public string $object,
        public DateTimeImmutable $happenedAt,
        public DateTimeImmutable $recordedAt,
        public DecayProfile $decayProfile,
        public float $confidence,
        public string $source,
        public ?string $rawText = null,
    ) {
    }
}