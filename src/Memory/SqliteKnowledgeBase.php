<?php
declare(strict_types=1);

namespace Merlitti\Ugo\Memory;

use DateTimeImmutable;
use PDO;

class SqliteKnowledgeBase implements KnowledgeBaseInterface
{
    private PDO $pdo;

    public function __construct(string $dbPath = ':memory:')
    {
        if ($dbPath !== ':memory:') {
            $dir = dirname($dbPath);
            if (!is_dir($dir)) {
                mkdir($dir, 0775, true);
            }
        }

        $this->pdo = new PDO("sqlite:{$dbPath}", null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);

        $this->initializeSchema();
    }

    private function initializeSchema(): void
    {
        $this->pdo->exec(<<<'SQL'
            CREATE TABLE IF NOT EXISTS timeline_events (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                event_type TEXT NOT NULL,
                subject TEXT NOT NULL,
                predicate TEXT NOT NULL,
                object TEXT NOT NULL,
                happened_at INTEGER NOT NULL,
                recorded_at INTEGER NOT NULL,
                decay_profile TEXT NOT NULL,
                confidence REAL NOT NULL DEFAULT 1.0,
                source TEXT NOT NULL DEFAULT 'user',
                raw_text TEXT NULL
            );

            CREATE INDEX IF NOT EXISTS idx_timeline_sp_time
                ON timeline_events (subject, predicate, happened_at, id);

            CREATE TABLE IF NOT EXISTS incompatibilities (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                predicate TEXT NOT NULL DEFAULT '',
                object_a TEXT NOT NULL,
                object_b TEXT NOT NULL,
                UNIQUE(predicate, object_a, object_b)
            );

            CREATE TABLE IF NOT EXISTS functional_predicates (
                predicate TEXT PRIMARY KEY
            );
        SQL);
    }

    public function seedDefaultOntology(): void
    {
        // Predicati funzionali: un soggetto può avere un solo valore alla volta
        $this->registerFunctionalPredicate('posizione');

        // Coppie mutuamente esclusive (usate per il clipping automatico)
        $this->addIncompatibility('stanco', 'riposato');
        $this->addIncompatibility('felice', 'triste');
        $this->addIncompatibility('felice', 'infelice');
        $this->addIncompatibility('bello', 'brutto');
        $this->addIncompatibility('alto', 'basso');
        $this->addIncompatibility('buono', 'cattivo');
        $this->addIncompatibility('nuvoloso', 'soleggiato');
        $this->addIncompatibility('nuvoloso', 'sereno');
        $this->addIncompatibility('piovoso', 'sereno');
        $this->addIncompatibility('piovoso', 'soleggiato');
    }

    public function recordAction(
        string $subject,
        string $predicate,
        string $object,
        ?DateTimeImmutable $happenedAt = null,
        float $confidence = 1.0,
        string $source = 'user',
        ?string $rawText = null,
    ): int {
        return $this->insertEvent(
            EventType::Action,
            $subject,
            $predicate,
            $object,
            DecayProfile::Permanent,
            $happenedAt ?? new DateTimeImmutable(),
            $confidence,
            $source,
            $rawText,
        );
    }

    public function assertState(
        string $subject,
        string $predicate,
        string $object,
        DecayProfile $decayProfile = DecayProfile::Permanent,
        ?DateTimeImmutable $happenedAt = null,
        float $confidence = 1.0,
        string $source = 'user',
        ?string $rawText = null,
    ): int {
        return $this->insertEvent(
            EventType::StateStart,
            $subject,
            $predicate,
            $object,
            $decayProfile,
            $happenedAt ?? new DateTimeImmutable(),
            $confidence,
            $source,
            $rawText,
        );
    }

    public function terminateState(
        string $subject,
        string $predicate,
        string $object,
        ?DateTimeImmutable $happenedAt = null,
        string $source = 'user',
        ?string $rawText = null,
    ): int {
        return $this->insertEvent(
            EventType::StateEnd,
            $subject,
            $predicate,
            $object,
            DecayProfile::Permanent,
            $happenedAt ?? new DateTimeImmutable(),
            1.0,
            $source,
            $rawText,
        );
    }

    public function addIncompatibility(string $objectA, string $objectB, ?string $predicate = null): void
    {
        $a = mb_strtolower(trim($objectA));
        $b = mb_strtolower(trim($objectB));
        $pred = $predicate !== null ? mb_strtolower(trim($predicate)) : '';

        // Ordiniamo lessicograficamente per evitare duplicati simmetrici
        if ($a > $b) {
            [$a, $b] = [$b, $a];
        }

        $stmt = $this->pdo->prepare(
            'INSERT OR IGNORE INTO incompatibilities (predicate, object_a, object_b) VALUES (:pred, :a, :b)'
        );
        $stmt->execute([':pred' => $pred, ':a' => $a, ':b' => $b]);
    }

    public function registerFunctionalPredicate(string $predicate): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT OR IGNORE INTO functional_predicates (predicate) VALUES (:pred)'
        );
        $stmt->execute([':pred' => mb_strtolower(trim($predicate))]);
    }

    public function holdsAt(
        string $subject,
        string $predicate,
        ?DateTimeImmutable $at = null,
        bool $includeExpired = false,
    ): array {
        $evalTime = $at ?? new DateTimeImmutable();
        $evalTs = $evalTime->getTimestamp();

        $stmt = $this->pdo->prepare(<<<'SQL'
            SELECT * FROM timeline_events
            WHERE subject = :subject
              AND predicate = :predicate
              AND event_type IN ('state_start', 'state_end')
              AND happened_at <= :at
            ORDER BY happened_at ASC, id ASC
        SQL);
        $stmt->execute([
            ':subject' => $subject,
            ':predicate' => $predicate,
            ':at' => $evalTs,
        ]);

        $events = array_map($this->hydrateEvent(...), $stmt->fetchAll());
        if ($events === []) {
            return [];
        }

        $isFunctional = $this->isFunctionalPredicate($predicate);
        $incompatMap = $this->loadIncompatibilitiesFor($predicate);

        /** @var array<string, TimelineEvent> $activeByKey */
        $activeByKey = [];

        // Replay cronologico Event Calculus: applica inizi, terminazioni e clipping
        foreach ($events as $event) {
            $objKey = mb_strtolower($event->object);

            if ($event->type === EventType::StateStart) {
                if ($isFunctional) {
                    foreach (array_keys($activeByKey) as $existingKey) {
                        if ($existingKey !== $objKey) {
                            unset($activeByKey[$existingKey]);
                        }
                    }
                } elseif (isset($incompatMap[$objKey])) {
                    foreach ($incompatMap[$objKey] as $conflictingKey) {
                        unset($activeByKey[$conflictingKey]);
                    }
                }

                $activeByKey[$objKey] = $event;
            } elseif ($event->type === EventType::StateEnd) {
                if ($event->object === '*') {
                    $activeByKey = [];
                } else {
                    unset($activeByKey[$objKey]);
                }
            }
        }

        $states = [];
        foreach ($activeByKey as $event) {
            $decay = $event->decayProfile->calculateDecay($event->happenedAt, $evalTime);
            $validity = round($event->confidence * $decay, 4);
            $status = ValidityStatus::fromScore($validity);

            if (!$includeExpired && $status === ValidityStatus::Expired) {
                continue;
            }

            $states[] = new FluentState(
                eventId: $event->id,
                subject: $event->subject,
                predicate: $event->predicate,
                object: $event->object,
                startedAt: $event->happenedAt,
                evaluatedAt: $evalTime,
                decayProfile: $event->decayProfile,
                validity: $validity,
                status: $status,
                source: $event->source,
            );
        }

        return $states;
    }

    public function findUncertainStates(?DateTimeImmutable $at = null, ?string $subject = null): array
    {
        $evalTime = $at ?? new DateTimeImmutable();
        $sql = "SELECT DISTINCT subject, predicate FROM timeline_events WHERE event_type = 'state_start' AND happened_at <= :at";
        $params = [':at' => $evalTime->getTimestamp()];

        if ($subject !== null) {
            $sql .= ' AND subject = :subject';
            $params[':subject'] = $subject;
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $uncertain = [];
        foreach ($stmt->fetchAll() as $pair) {
            foreach ($this->holdsAt($pair['subject'], $pair['predicate'], $evalTime) as $state) {
                if ($state->status === ValidityStatus::Uncertain) {
                    $uncertain[] = $state;
                }
            }
        }

        return $uncertain;
    }

    public function findActions(
        ?string $subject = null,
        ?string $predicate = null,
        ?string $object = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
    ): array {
        $sql = "SELECT * FROM timeline_events WHERE event_type = 'action'";
        $params = [];

        if ($subject !== null) {
            $sql .= ' AND subject = :subject';
            $params[':subject'] = $subject;
        }
        if ($predicate !== null) {
            $sql .= ' AND predicate = :predicate';
            $params[':predicate'] = $predicate;
        }
        if ($object !== null) {
            $sql .= ' AND object = :object';
            $params[':object'] = $object;
        }
        if ($from !== null) {
            $sql .= ' AND happened_at >= :from';
            $params[':from'] = $from->getTimestamp();
        }
        if ($to !== null) {
            $sql .= ' AND happened_at <= :to';
            $params[':to'] = $to->getTimestamp();
        }

        $sql .= ' ORDER BY happened_at ASC, id ASC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return array_map($this->hydrateEvent(...), $stmt->fetchAll());
    }

    public function getAllEvents(): array
    {
        $stmt = $this->pdo->query('SELECT * FROM timeline_events ORDER BY happened_at ASC, id ASC');
        return array_map($this->hydrateEvent(...), $stmt->fetchAll());
    }

    public function clear(): void
    {
        $this->pdo->exec('DELETE FROM timeline_events');
    }

    private function insertEvent(
        EventType $type,
        string $subject,
        string $predicate,
        string $object,
        DecayProfile $decayProfile,
        DateTimeImmutable $happenedAt,
        float $confidence,
        string $source,
        ?string $rawText,
    ): int {
        $stmt = $this->pdo->prepare(<<<'SQL'
            INSERT INTO timeline_events
                (event_type, subject, predicate, object, happened_at, recorded_at, decay_profile, confidence, source, raw_text)
            VALUES
                (:type, :subject, :predicate, :object, :happened_at, :recorded_at, :decay_profile, :confidence, :source, :raw_text)
        SQL);

        $stmt->execute([
            ':type' => $type->value,
            ':subject' => $subject,
            ':predicate' => $predicate,
            ':object' => $object,
            ':happened_at' => $happenedAt->getTimestamp(),
            ':recorded_at' => (new DateTimeImmutable())->getTimestamp(),
            ':decay_profile' => $decayProfile->value,
            ':confidence' => max(0.0, min(1.0, $confidence)),
            ':source' => $source,
            ':raw_text' => $rawText,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    private function isFunctionalPredicate(string $predicate): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM functional_predicates WHERE predicate = :pred LIMIT 1');
        $stmt->execute([':pred' => mb_strtolower($predicate)]);
        return $stmt->fetchColumn() !== false;
    }

    /**
     * @return array<string, string[]>
     */
    private function loadIncompatibilitiesFor(string $predicate): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT object_a, object_b FROM incompatibilities WHERE predicate = '' OR predicate = :pred"
        );
        $stmt->execute([':pred' => mb_strtolower($predicate)]);

        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $a = $row['object_a'];
            $b = $row['object_b'];
            $map[$a][] = $b;
            $map[$b][] = $a;
        }
        return $map;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrateEvent(array $row): TimelineEvent
    {
        return new TimelineEvent(
            id: (int) $row['id'],
            type: EventType::from((string) $row['event_type']),
            subject: (string) $row['subject'],
            predicate: (string) $row['predicate'],
            object: (string) $row['object'],
            happenedAt: (new DateTimeImmutable())->setTimestamp((int) $row['happened_at']),
            recordedAt: (new DateTimeImmutable())->setTimestamp((int) $row['recorded_at']),
            decayProfile: DecayProfile::from((string) $row['decay_profile']),
            confidence: (float) $row['confidence'],
            source: (string) $row['source'],
            rawText: $row['raw_text'] !== null ? (string) $row['raw_text'] : null,
        );
    }
}
