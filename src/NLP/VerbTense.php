<?php
declare(strict_types=1);

namespace Merlitti\Ugo\NLP;

enum VerbTense: string
{
    case Present = 'present';
    case Imperfect = 'imperfect';
    case Past = 'past';
    case Future = 'future';

    public static function fromDigiMorph(?string $code): ?self
    {
        if ($code === null) {
            return null;
        }

        return match (strtolower($code)) {
            'pres' => self::Present,
            'impf', 'imperf' => self::Imperfect,
            'past', 'rem', 'pass', 'passrem' => self::Past,
            'fut' => self::Future,
            default => null,
        };
    }

    public function isPast(): bool
    {
        return $this === self::Past || $this === self::Imperfect;
    }

    public function isPresent(): bool
    {
        return $this === self::Present;
    }

    public function isFuture(): bool
    {
        return $this === self::Future;
    }
}