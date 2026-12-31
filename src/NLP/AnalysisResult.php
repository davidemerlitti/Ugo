<?php
declare(strict_types=1);

namespace Merlitti\Ugo\NLP;

readonly class AnalysisResult
{
    /**
     * @param Token[] $tokens
     */
    public function __construct(
        public string $rawText,
        public array $tokens,
        public ?string $docDate = null,
    ) {
    }

    public function isEmpty(): bool
    {
        return $this->tokens === [];
    }

    public function count(): int
    {
        return count($this->tokens);
    }

    public function first(): ?Token
    {
        return $this->tokens[0] ?? null;
    }

    public function last(): ?Token
    {
        if ($this->tokens === []) {
            return null;
        }
        return $this->tokens[array_key_last($this->tokens)];
    }

    public function getByIndex(int $index): ?Token
    {
        foreach ($this->tokens as $token) {
            if ($token->index === $index) {
                return $token;
            }
        }
        return null;
    }

    public function getRoot(): ?Token
    {
        foreach ($this->tokens as $token) {
            if ($token->depRelation === 'ROOT') {
                return $token;
            }
        }
        return null;
    }

    /**
     * @return Token[]
     */
    public function getDependentsOf(int $headIndex, ?string $depRelation = null): array
    {
        $result = [];
        foreach ($this->tokens as $token) {
            if ($token->headIndex !== $headIndex) {
                continue;
            }
            if ($depRelation !== null && $token->depRelation !== $depRelation) {
                continue;
            }
            $result[] = $token;
        }
        return $result;
    }

    /**
     * Verifica se i POS tag della frase corrispondono al pattern.
     * Ogni posizione del pattern può essere una stringa (es. 'V') o un array di POS ammessi (es. ['PQ', 'PR']).
     *
     * @param array<int, string|string[]> $pattern
     */
    public function matchesPosPattern(array $pattern): bool
    {
        if (count($this->tokens) !== count($pattern)) {
            return false;
        }

        foreach ($pattern as $i => $expected) {
            $actual = $this->tokens[$i]->pos;
            if (is_array($expected)) {
                if (!in_array($actual, $expected, true)) {
                    return false;
                }
            } elseif ($actual !== $expected) {
                return false;
            }
        }

        return true;
    }

    public function endsWithText(string $text): bool
    {
        $last = $this->last();
        return $last !== null && $last->text === $text;
    }
}