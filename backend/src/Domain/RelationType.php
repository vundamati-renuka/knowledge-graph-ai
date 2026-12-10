<?php
declare(strict_types=1);

namespace GraphMind\Domain;

/**
 * The kinds of connection between two topics.
 * Direction always reads left to right: (from)-[TYPE]->(to).
 */
enum RelationType: string
{
    case PREREQUISITE_OF = 'PREREQUISITE_OF';
    case PART_OF         = 'PART_OF';
    case USES            = 'USES';
    case ALTERNATIVE_TO  = 'ALTERNATIVE_TO';
    case RELATED_TO      = 'RELATED_TO';

    /** Short human label, e.g. "JavaScript  must be learned before  React". */
    public function label(): string
    {
        return match ($this) {
            self::PREREQUISITE_OF => 'must be learned before',
            self::PART_OF         => 'is part of',
            self::USES            => 'uses',
            self::ALTERNATIVE_TO  => 'is an alternative to',
            self::RELATED_TO      => 'is related to',
        };
    }

    /** Relations that read the same in both directions. */
    public function isSymmetric(): bool
    {
        return $this === self::ALTERNATIVE_TO || $this === self::RELATED_TO;
    }

    /** @return list<array{type: string, label: string, symmetric: bool}> */
    public static function catalog(): array
    {
        return array_map(
            fn (self $t) => ['type' => $t->value, 'label' => $t->label(), 'symmetric' => $t->isSymmetric()],
            self::cases(),
        );
    }
}
