<?php
declare(strict_types=1);

namespace Merlitti\Ugo\Brain;

use DateTimeImmutable;
use Merlitti\Ugo\Memory\DecayProfile;

readonly class TemporalContext
{
    public function __construct(
        public DateTimeImmutable $point,
        public string $label = 'now',
        public ?DateTimeImmutable $windowStart = null,
        public ?DateTimeImmutable $windowEnd = null,
        public ?DecayProfile $suggestedDecay = null,
    ) {
    }

    public function isPast(): bool
    {
        return in_array($this->label, ['yesterday', 'before', 'past'], true);
    }

    public function isFuture(): bool
    {
        return in_array($this->label, ['tomorrow', 'future'], true);
    }
}