<?php
declare(strict_types=1);

namespace Merlitti\Ugo\Memory;

use DateTimeImmutable;

enum DecayProfile: string
{
    case Permanent = 'permanent';
    case LongTerm = 'long_term';   // emivita ~1 anno
    case Daily = 'daily';          // valido nella stessa giornata di calendario
    case ShortTerm = 'short_term'; // emivita ~3 ore (stati fisici, umore, posizione)

    /**
     * Calcola il fattore di decadimento [0.0 .. 1.0] al tempo $at
     * rispetto al momento in cui lo stato è iniziato ($startedAt).
     */
    public function calculateDecay(DateTimeImmutable $startedAt, DateTimeImmutable $at): float
    {
        $elapsedSeconds = $at->getTimestamp() - $startedAt->getTimestamp();
        if ($elapsedSeconds < 0) {
            return 0.0;
        }

        return match ($this) {
            self::Permanent => 1.0,
            self::Daily => $startedAt->format('Y-m-d') === $at->format('Y-m-d') ? 1.0 : 0.0,
            self::ShortTerm => 0.5 ** ($elapsedSeconds / (3 * 3600)),
            self::LongTerm => 0.5 ** ($elapsedSeconds / (365 * 86400)),
        };
    }
}

