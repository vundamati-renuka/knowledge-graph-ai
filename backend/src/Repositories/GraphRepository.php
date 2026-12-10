<?php
declare(strict_types=1);

namespace GraphMind\Repositories;

use GraphMind\Domain\RelationType;

/**
 * Storage for the knowledge graph. Topics are nodes; relations are typed, directed edges.
 *
 * Implementations: Neo4jGraphRepository (the app) and InMemoryGraphRepository (tests).
 * Controllers and services depend only on this interface.
 *
 * A "topic" array has the keys:
 *   id (string), name, category (?string), difficulty (?int 1-5),
 *   status ('not_started'|'learning'|'mastered'), description (?string), notes (?string)
 */
interface GraphRepository
{
    /**
     * The whole graph.
     *
     * @return array{topics: list<array>, relations: list<array{from: string, to: string, type: string}>}
     */
    public function graph(): array;

    public function findById(string $id): ?array;

    /** Case-insensitive lookup by name. */
    public function findByName(string $name): ?array;

    /**
     * @param array<string, mixed> $props  Optional: category, difficulty, description
     * @throws \GraphMind\Exceptions\HttpException 409 if the name already exists
     */
    public function addTopic(string $name, array $props = []): array;

    /**
     * Update some fields of a topic (only the keys given are changed).
     *
     * @param array<string, mixed> $props  name, category, difficulty, status, description, notes
     */
    public function updateTopic(string $id, array $props): array;

    /** Delete a topic and all its relations. */
    public function deleteTopic(string $id): void;

    /** Create (from)-[type]->(to). Does nothing if it already exists. */
    public function relate(string $fromId, string $toId, RelationType $type): void;

    /** Remove (from)-[type]->(to). Returns false if it did not exist. */
    public function unrelate(string $fromId, string $toId, RelationType $type): bool;

    /** True if any relation of this type exists between the two topics, in either direction. */
    public function relationExists(string $aId, string $bId, RelationType $type): bool;

    /** True if "from" is already (directly or indirectly) a prerequisite of "to". */
    public function isPrerequisiteChain(string $fromId, string $toId): bool;

    /**
     * Every relation touching a topic.
     *
     * @return list<array{topic: array, type: string, direction: 'out'|'in'}>
     */
    public function connections(string $id): array;

    /**
     * The target topic plus every topic that must be learned before it (following
     * PREREQUISITE_OF backwards, any depth). For each topic, "requires" lists the ids
     * of its direct prerequisites inside this set.
     *
     * @return list<array{topic: array, requires: list<string>}>
     */
    public function prerequisiteTree(string $id): array;
}
