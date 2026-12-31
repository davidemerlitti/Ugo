<?php
declare(strict_types=1);

namespace Merlitti\Ugo\Memory;

enum ValidityStatus: string
{
    case Active = 'active';
    case Uncertain = 'uncertain';
    case Expired = 'expired';

    public static function fromScore(float $score): self
    {
        if ($score >= 0.7) {
            return self::Active;
        }
        if ($score >= 0.3) {
            return self::Uncertain;
        }
        return self::Expired;
    }
}