<?php
declare(strict_types=1);

namespace Merlitti\Ugo\Memory;

use DateTimeImmutable;

interface KnowledgeBaseInterface
{
    public function recordAction(
        string $subject,
        string $predicate,
        string $object,
        ?DateTimeImmutable $happenedAt = null,
        float $confidence = 1.0,
        string $source = 'user',
        ?string $rawText = null,
    ): int;

    public function assertState(
        string $subject,
        string $predicate,
        string $object,
        DecayProfile $decayProfile = DecayProfile::Permanent,
        ?DateTimeImmutable $happenedAt = null,
        float $confidence = 1.0,
        string $source = 'user',
        ?string $rawText = null,
    ): int;

    public function terminateState(
        string $subject,
        string $predicate,
        string $object,
        ?DateTimeImmutable $happenedAt = null,
        string $source = 'user',
        ?string $rawText = null,
    ): int;

    public function addIncompatibility(string $objectA, string $objectB, ?string $predicate = null): void;

    public function registerFunctionalPredicate(string $predicate): void;

    /**
     * @return FluentState[]
     */
    public function holdsAt(
        string $subject,
        string $predicate,
        ?DateTimeImmutable $at = null,
        bool $includeExpired = false,
    ): array;

    /**
     * @return FluentState[]
     */
    public function findUncertainStates(?DateTimeImmutable $at = null, ?string $subject = null): array;

    /**
     * @return TimelineEvent[]
     */
    public function findActions(
        ?string $subject = null,
        ?string $predicate = null,
        ?string $object = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
    ): array;

    /**
     * @return TimelineEvent[]
     */
    public function getAllEvents(): array;

    public function clear(): void;
}

