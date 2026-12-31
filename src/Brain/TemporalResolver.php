<?php
declare(strict_types=1);

namespace Merlitti\Ugo\Brain;

use DateTimeImmutable;
use Merlitti\Ugo\Memory\DecayProfile;
use Merlitti\Ugo\NLP\AnalysisResult;
use Merlitti\Ugo\NLP\VerbTense;

class TemporalResolver
{
    public function resolve(AnalysisResult $analysis, ?DateTimeImmutable $now = null): TemporalContext
    {
        $now ??= new DateTimeImmutable();
        $lemmas = array_map(
            static fn($t) => mb_strtolower($t->lemma),
            $analysis->tokens
        );

        // 1. Avverbi temporali espliciti
        if (in_array('ieri', $lemmas, true)) {
            $yesterday = $now->modify('-1 day');
            return new TemporalContext(
                point: $yesterday->setTime(12, 0, 0),
                label: 'yesterday',
                windowStart: $yesterday->setTime(0, 0, 0),
                windowEnd: $yesterday->setTime(23, 59, 59),
                suggestedDecay: DecayProfile::Daily,
            );
        }

        if (in_array('domani', $lemmas, true)) {
            $tomorrow = $now->modify('+1 day');
            return new TemporalContext(
                point: $tomorrow->setTime(12, 0, 0),
                label: 'tomorrow',
                windowStart: $tomorrow->setTime(0, 0, 0),
                windowEnd: $tomorrow->setTime(23, 59, 59),
                suggestedDecay: DecayProfile::Daily,
            );
        }

        if (in_array('oggi', $lemmas, true)) {
            return new TemporalContext(
                point: $now,
                label: 'today',
                windowStart: $now->setTime(0, 0, 0),
                windowEnd: $now->setTime(23, 59, 59),
                suggestedDecay: DecayProfile::Daily,
            );
        }

        if (in_array('prima', $lemmas, true) || $this->containsSequence($lemmas, ['poco', 'fa'])) {
            return new TemporalContext(
                point: $now->modify('-30 minutes'),
                label: 'before',
                windowStart: $now->modify('-4 hours'),
                windowEnd: $now,
                suggestedDecay: DecayProfile::ShortTerm,
            );
        }

        // 2. Deduzione dal tempo verbale (incluso passato prossimo: ausiliare VA + verbo V)
        $hasAuxPast = false;
        $tenses = [];
        foreach ($analysis->tokens as $token) {
            if ($token->pos === 'VA' && in_array(mb_strtolower($token->lemma), ['avere', 'essere'], true)) {
                $hasAuxPast = true;
            }
            if ($token->isVerb()) {
                foreach ($token->getVerbTenses() as $tense) {
                    $tenses[$tense->value] = $tense;
                }
            }
        }

        if ($hasAuxPast) {
            return new TemporalContext(
                point: $now->modify('-30 minutes'),
                label: 'past',
                windowStart: $now->modify('-24 hours'),
                windowEnd: $now,
            );
        }

        if (isset($tenses[VerbTense::Future->value]) && !isset($tenses[VerbTense::Present->value])) {
            return new TemporalContext(
                point: $now->modify('+1 day'),
                label: 'future',
            );
        }

        if (
            (isset($tenses[VerbTense::Imperfect->value]) || isset($tenses[VerbTense::Past->value]))
            && !isset($tenses[VerbTense::Present->value])
        ) {
            return new TemporalContext(
                point: $now->modify('-1 hour'),
                label: 'past',
                windowStart: $now->modify('-24 hours'),
                windowEnd: $now->modify('-1 second'),
            );
        }

        return new TemporalContext(point: $now, label: 'now');
    }

    /**
     * @param string[] $haystack
     * @param string[] $needle
     */
    private function containsSequence(array $haystack, array $needle): bool
    {
        $n = count($needle);
        $max = count($haystack) - $n;
        for ($i = 0; $i <= $max; $i++) {
            if (array_slice($haystack, $i, $n) === $needle) {
                return true;
            }
        }
        return false;
    }
}