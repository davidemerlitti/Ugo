<?php
declare(strict_types=1);

namespace Merlitti\Ugo\Brain;

use Merlitti\Ugo\NLP\VerbTense;

class ItalianConjugator
{
    private const PRESENT = [
        'essere' => ['sono', 'sei', 'è', 'siamo', 'siete', 'sono'],
        'avere' => ['ho', 'hai', 'ha', 'abbiamo', 'avete', 'hanno'],
        'amare' => ['amo', 'ami', 'ama', 'amiamo', 'amate', 'amano'],
        'chiamare' => ['mi chiamo', 'ti chiami', 'si chiama', 'ci chiamiamo', 'vi chiamate', 'si chiamano'],
        'stare' => ['sto', 'stai', 'sta', 'stiamo', 'state', 'stanno'],
        'vedere' => ['vedo', 'vedi', 'vede', 'vediamo', 'vedete', 'vedono'],
    ];

    private const IMPERFECT = [
        'essere' => ['ero', 'eri', 'era', 'eravamo', 'eravate', 'erano'],
        'avere' => ['avevo', 'avevi', 'aveva', 'avevamo', 'avevate', 'avevano'],
        'amare' => ['amavo', 'amavi', 'amava', 'amavamo', 'amavate', 'amavano'],
        'chiamare' => ['mi chiamavo', 'ti chiamavi', 'si chiamava', 'ci chiamavamo', 'vi chiamavate', 'si chiamavano'],
        'stare' => ['stavo', 'stavi', 'stava', 'stavamo', 'stavate', 'stavano'],
        'vedere' => ['vedevo', 'vedevi', 'vedeva', 'vedevamo', 'vedevate', 'vedevano'],
    ];

    public function conjugate(string $lemma, int $person, VerbTense $tense = VerbTense::Present): string
    {
        $table = $tense->isPast() ? self::IMPERFECT : self::PRESENT;
        $key = mb_strtolower($lemma);

        if (isset($table[$key][$person - 1])) {
            return $table[$key][$person - 1];
        }

        return $lemma;
    }

    /**
     * Compone una frase invertendo il punto di vista tra utente ('io') e UGO ('tu').
     */
    public function composeStatement(
        string $subject,
        string $predicate,
        string $object,
        VerbTense $tense = VerbTense::Present,
        ?string $prefix = null,
    ): string {
        [$renderedSubject, $person] = match (mb_strtolower($subject)) {
            'io' => ['tu', 2],
            'tu' => ['io', 1],
            'noi' => ['voi', 5],
            'voi' => ['noi', 4],
            'loro' => ['loro', 6],
            'meteo' => ['il tempo', 3],
            'giorno' => ['il giorno', 3],
            default => [$subject, 3],
        };

        $verb = $this->conjugate($predicate, $person, $tense);
        $parts = [];

        if ($prefix !== null && $prefix !== '') {
            $parts[] = $prefix;
        }
        $parts[] = $renderedSubject;
        $parts[] = $verb;
        $parts[] = $object;

        return implode(' ', $parts);
    }
}