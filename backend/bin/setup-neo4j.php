<?php
declare(strict_types=1);

/**
 * One-time (safe to re-run) Neo4j setup:
 *   1. Upgrades older Topic nodes that miss id / nameKey / status.
 *   2. Creates the uniqueness constraints.
 *
 * Usage:  composer setup-neo4j
 *         php bin/setup-neo4j.php --aura="C:\path\to\Neo4j-credentials.txt"   (use a Neo4j Aura cloud database)
 */

use GraphMind\Config\Env;
use GraphMind\Config\Neo4jClient;
use GraphMind\Repositories\Neo4jGraphRepository;

require dirname(__DIR__) . '/vendor/autoload.php';
Env::loadAuraFromArgs($argv);
Env::load(dirname(__DIR__) . '/.env');
echo 'Database: ' . Env::get('NEO4J_URL', 'http://localhost:7474') . "\n";

$db = Neo4jClient::fromEnv();

// 1. Give older nodes the properties the app expects (existing values are kept).
$upgraded = $db->run(
    'MATCH (t:Topic)
     WHERE t.id IS NULL OR t.nameKey IS NULL OR t.status IS NULL
     SET t.id        = coalesce(t.id, randomUUID()),
         t.nameKey   = coalesce(t.nameKey, toLower(trim(t.name))),
         t.status    = coalesce(t.status, "not_started"),
         t.createdAt = coalesce(t.createdAt, datetime()),
         t.updatedAt = datetime()
     RETURN count(t) AS n'
)[0]['n'];
echo "Upgraded $upgraded older topic(s).\n";

// Constraints cannot be created while duplicates exist, so report them clearly.
$duplicates = $db->run(
    'MATCH (t:Topic) WITH t.nameKey AS key, collect(t.name) AS names WHERE size(names) > 1 RETURN key, names'
);
if ($duplicates) {
    echo "\nThese topics exist more than once (names differ only by upper/lower case):\n";
    foreach ($duplicates as $d) {
        echo '  - ' . implode(' / ', $d['names']) . "\n";
    }
    echo "Please delete or rename the extra ones in Neo4j Browser, then run this again.\n";
    exit(1);
}

// 2. Constraints
(new Neo4jGraphRepository($db))->ensureSchema();
echo "Constraints are in place.\n";

$count = $db->run('MATCH (t:Topic) RETURN count(t) AS n')[0]['n'];
echo "Neo4j now has $count topic(s).\n";
