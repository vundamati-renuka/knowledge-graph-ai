<?php
declare(strict_types=1);

/**
 * Adds a demo "full-stack + AI" learning graph.
 *  - Existing topics are matched by name or alias (e.g. "ReactJS" = "React"), never duplicated.
 *  - Existing values (status, notes, name, ...) are never overwritten; only empty fields are filled.
 *  - Safe to run more than once.
 *
 * Usage:  composer seed-demo
 *         php bin/seed-demo.php --reset   (DELETES every topic first, e.g. to clean up the public demo)
 *         php bin/seed-demo.php --aura="C:\path\to\Neo4j-credentials.txt"   (use a Neo4j Aura cloud database)
 */

use GraphMind\Config\Env;
use GraphMind\Config\Neo4jClient;
use GraphMind\Domain\RelationType;

require dirname(__DIR__) . '/vendor/autoload.php';
Env::loadAuraFromArgs($argv);
Env::load(dirname(__DIR__) . '/.env');
echo 'Database: ' . Env::get('NEO4J_URL', 'http://localhost:7474') . "\n";

// [name, aliases, category, difficulty 1-5, description]
$topics = [
    ['HTML', [], 'Web Basics', 1, 'The structure and content of web pages.'],
    ['CSS', [], 'Web Basics', 1, 'Styling and layout of web pages.'],
    ['JavaScript', ['js'], 'Web Basics', 2, 'The programming language of the browser.'],
    ['Git', [], 'Tools', 1, 'Version control for code.'],
    ['Linux Command Line', ['linux'], 'Tools', 2, 'Working with files, processes and servers from a shell.'],
    ['HTTP & REST APIs', ['rest api', 'rest apis', 'apis', 'http'], 'Backend', 2, 'How clients and servers talk over the web.'],
    ['TypeScript', ['ts'], 'Frontend', 3, 'JavaScript with static types.'],
    ['Tailwind CSS', ['tailwind'], 'Frontend', 2, 'Utility-first CSS framework.'],
    ['Vite', [], 'Tools', 2, 'Fast frontend build tool and dev server.'],
    ['Vue', ['vuejs', 'vue.js', 'vue js'], 'Frontend', 3, 'Progressive framework for building user interfaces.'],
    ['Vue Router', [], 'Frontend', 2, 'Official router for Vue apps.'],
    ['Pinia', [], 'Frontend', 3, 'Official state management for Vue.'],
    ['React', ['reactjs', 'react.js', 'react js'], 'Frontend', 3, 'Component-based UI library.'],
    ['Redux', [], 'Frontend', 4, 'Predictable state container, often used with React.'],
    ['Next.js', ['nextjs'], 'Frontend', 4, 'React framework with server rendering and routing.'],
    ['Node.js', ['nodejs', 'node', 'node js'], 'Backend', 3, 'JavaScript runtime for servers.'],
    ['Express', ['express.js', 'expressjs'], 'Backend', 3, 'Minimal web framework for Node.js.'],
    ['PHP', [], 'Backend', 2, 'Server-side scripting language for the web.'],
    ['Composer', [], 'Tools', 2, 'Dependency manager for PHP.'],
    ['Laravel', [], 'Backend', 3, 'Full-featured PHP web framework.'],
    ['Java', [], 'Backend', 3, 'General-purpose, strongly typed language.'],
    ['Spring Boot', [], 'Backend', 4, 'Java framework for production-ready services.'],
    ['Authentication & JWT', ['jwt', 'authentication'], 'Backend', 3, 'Logging users in and securing APIs with tokens.'],
    ['SQL', [], 'Database', 2, 'Language for querying relational databases.'],
    ['MySQL', [], 'Database', 2, 'Popular open-source relational database.'],
    ['PostgreSQL', ['postgres'], 'Database', 3, 'Advanced open-source relational database.'],
    ['Graph Databases', [], 'Database', 3, 'Storing data as nodes and relationships.'],
    ['Neo4j', [], 'Database', 3, 'The most widely used graph database.'],
    ['Cypher', [], 'Database', 3, 'Query language for graph databases like Neo4j.'],
    ['Docker', [], 'DevOps', 3, 'Packaging apps into portable containers.'],
    ['Docker Compose', [], 'DevOps', 3, 'Running multi-container apps with one file.'],
    ['Kubernetes', ['k8s'], 'DevOps', 5, 'Orchestrating containers at scale.'],
    ['CI/CD', [], 'DevOps', 3, 'Automatically testing and deploying code.'],
    ['GitHub Actions', [], 'DevOps', 3, 'CI/CD workflows built into GitHub.'],
    ['Prompt Engineering', [], 'AI', 2, 'Writing instructions that get reliable LLM output.'],
    ['LLM APIs', [], 'AI', 3, 'Calling large language models from your code.'],
    ['RAG', ['retrieval-augmented generation'], 'AI', 4, 'Giving an LLM relevant facts retrieved at question time.'],
    ['GraphRAG', [], 'AI', 5, 'RAG that retrieves context from a knowledge graph.'],
];

// [from, to] per relation type. Direction reads: from <type> to.
$relations = [
    'PREREQUISITE_OF' => [
        ['HTML', 'CSS'], ['HTML', 'JavaScript'], ['CSS', 'Tailwind CSS'],
        ['JavaScript', 'TypeScript'], ['JavaScript', 'Vue'], ['JavaScript', 'React'], ['JavaScript', 'Node.js'],
        ['Vue', 'Vue Router'], ['Vue', 'Pinia'], ['React', 'Redux'], ['React', 'Next.js'],
        ['Node.js', 'Express'], ['HTTP & REST APIs', 'Express'], ['HTTP & REST APIs', 'Laravel'],
        ['HTTP & REST APIs', 'Authentication & JWT'], ['PHP', 'Composer'], ['PHP', 'Laravel'],
        ['Java', 'Spring Boot'], ['SQL', 'MySQL'], ['SQL', 'PostgreSQL'],
        ['Graph Databases', 'Neo4j'], ['Neo4j', 'Cypher'],
        ['Linux Command Line', 'Docker'], ['Docker', 'Docker Compose'], ['Docker', 'Kubernetes'],
        ['Git', 'CI/CD'], ['CI/CD', 'GitHub Actions'],
        ['Prompt Engineering', 'RAG'], ['LLM APIs', 'RAG'], ['RAG', 'GraphRAG'], ['Graph Databases', 'GraphRAG'],
    ],
    'PART_OF' => [
        ['Cypher', 'Neo4j'], ['Docker Compose', 'Docker'],
    ],
    'USES' => [
        ['Laravel', 'Composer'], ['Laravel', 'MySQL'], ['Vue', 'Vite'], ['GitHub Actions', 'Docker'],
        ['GraphRAG', 'Neo4j'], ['RAG', 'LLM APIs'],
    ],
    'ALTERNATIVE_TO' => [
        ['Vue', 'React'], ['Pinia', 'Redux'], ['MySQL', 'PostgreSQL'], ['Express', 'Laravel'],
    ],
];

$keysOf = [];
$payload = [];
foreach ($topics as [$name, $aliases, $category, $difficulty, $description]) {
    $keys = array_values(array_unique(array_map('mb_strtolower', [$name, ...$aliases])));
    $keysOf[$name] = $keys;
    $payload[] = compact('name', 'keys', 'category', 'difficulty', 'description');
}

$statements = [[
    'UNWIND $topics AS s
     OPTIONAL MATCH (e:Topic) WHERE e.nameKey IN s.keys
     WITH s, head(collect(e)) AS e
     FOREACH (_ IN CASE WHEN e IS NULL THEN [1] ELSE [] END |
         CREATE (:Topic {id: randomUUID(), name: s.name, nameKey: toLower(s.name), status: "not_started",
                         category: s.category, difficulty: s.difficulty, description: s.description,
                         createdAt: datetime(), updatedAt: datetime()}))
     FOREACH (_ IN CASE WHEN e IS NULL THEN [] ELSE [1] END |
         SET e.category    = coalesce(e.category, s.category),
             e.difficulty  = coalesce(e.difficulty, s.difficulty),
             e.description = coalesce(e.description, s.description))
     RETURN sum(CASE WHEN e IS NULL THEN 1 ELSE 0 END) AS created, sum(CASE WHEN e IS NULL THEN 0 ELSE 1 END) AS matched',
    ['topics' => $payload],
]];

foreach ($relations as $type => $pairs) {
    $type = RelationType::from($type)->value; // whitelisted, safe to put in the query
    $statements[] = [
        "UNWIND \$pairs AS p
         MATCH (a:Topic) WHERE a.nameKey IN p.from
         MATCH (b:Topic) WHERE b.nameKey IN p.to
         WITH p, head(collect(DISTINCT a)) AS a, head(collect(DISTINCT b)) AS b
         MERGE (a)-[:$type]->(b)
         RETURN count(*) AS n",
        ['pairs' => array_map(fn ($p) => ['from' => $keysOf[$p[0]], 'to' => $keysOf[$p[1]]], $pairs)],
    ];
}

if (in_array('--reset', $argv, true)) {
    $target = Env::get('NEO4J_URL', 'http://localhost:7474');
    echo "This DELETES every topic and connection in the database at $target.\nType 'reset' to continue: ";
    if (trim((string) fgets(STDIN)) !== 'reset') {
        exit("Cancelled. Nothing was changed.\n");
    }
    $deleted = Neo4jClient::fromEnv()->run('MATCH (t:Topic) DETACH DELETE t RETURN count(t) AS n')[0]['n'];
    echo "Deleted $deleted topic(s).\n";
}

$results = Neo4jClient::fromEnv()->transaction($statements);

echo "Topics: {$results[0][0]['created']} created, {$results[0][0]['matched']} already existed (kept as they are).\n";
$i = 1;
foreach (array_keys($relations) as $type) {
    echo str_pad($type, 16) . ": {$results[$i++][0]['n']} connections in place\n";
}

// Warn when one demo topic matches several existing topics (e.g. both "React" and "ReactJS").
$dupes = Neo4jClient::fromEnv()->run(
    'UNWIND $topics AS s
     MATCH (e:Topic) WHERE e.nameKey IN s.keys
     WITH s.name AS demo, collect(e.name) AS names WHERE size(names) > 1
     RETURN demo, names',
    ['topics' => $payload],
);
if ($dupes) {
    echo "\nPossible duplicates (same topic, different names) — consider merging them:\n";
    foreach ($dupes as $d) {
        echo '  - ' . implode(' / ', $d['names']) . "\n";
    }
}
