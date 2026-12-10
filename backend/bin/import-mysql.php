<?php
declare(strict_types=1);

/**
 * Copies topics and connections from the old MySQL database into Neo4j.
 * MySQL is only READ. Topics are matched by name (case-insensitive), so running
 * this twice does not create duplicates. Old connections become RELATED_TO.
 *
 * Usage:  composer import-mysql
 */

use GraphMind\Config\Env;
use GraphMind\Config\Neo4jClient;

require dirname(__DIR__) . '/vendor/autoload.php';
Env::load(dirname(__DIR__) . '/.env');

$dsn = sprintf(
    'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
    Env::get('DB_HOST', '127.0.0.1'),
    Env::get('DB_PORT', '3306'),
    Env::get('DB_NAME', 'graphmind'),
);
try {
    $pdo = new PDO($dsn, Env::get('DB_USER', 'root'), Env::get('DB_PASS', ''), [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $e) {
    fwrite(STDERR, "Could not connect to MySQL: {$e->getMessage()}\nStart MySQL in XAMPP and try again.\n");
    exit(1);
}

$topics    = $pdo->query('SELECT id, name FROM topics')->fetchAll();
$relations = $pdo->query(
    'SELECT f.name AS from_name, t.name AS to_name
       FROM topic_relations r
       JOIN topics f ON f.id = r.from_id
       JOIN topics t ON t.id = r.to_id'
)->fetchAll();

echo 'MySQL: ' . count($topics) . ' topics, ' . count($relations) . " connections.\n";

$db = Neo4jClient::fromEnv();
[$created, $linked] = $db->transaction([
    [
        'UNWIND $names AS name
         MERGE (t:Topic {nameKey: toLower(trim(name))})
         ON CREATE SET t.id = randomUUID(), t.name = trim(name), t.status = "not_started",
                       t.createdAt = datetime(), t.updatedAt = datetime()
         RETURN count(t) AS n',
        ['names' => array_column($topics, 'name')],
    ],
    [
        'UNWIND $pairs AS pair
         MATCH (a:Topic {nameKey: toLower(trim(pair.from_name))}),
               (b:Topic {nameKey: toLower(trim(pair.to_name))})
         MERGE (a)-[:RELATED_TO]->(b)
         RETURN count(*) AS n',
        ['pairs' => $relations],
    ],
]);

echo "Neo4j: {$created[0]['n']} topics and {$linked[0]['n']} connections are now in place.\n";
echo "Tip: open the app and change RELATED_TO links to more specific types (e.g. \"must be learned before\").\n";
