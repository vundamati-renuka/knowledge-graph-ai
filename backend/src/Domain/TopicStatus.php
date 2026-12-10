<?php
declare(strict_types=1);

namespace GraphMind\Domain;

/** How far the user has got with a topic. Saved in the database. */
enum TopicStatus: string
{
    case NOT_STARTED = 'not_started';
    case LEARNING    = 'learning';
    case MASTERED    = 'mastered';
}
