<?php
require_once __DIR__ . '/../config/db.php';

function neo4j_run(string $cypher, array $params = []): array {
    // params must be JSON object {}, not array [] — cast empty array to stdClass
    $payload = json_encode([
        'statements' => [['statement' => $cypher, 'parameters' => empty($params) ? new stdClass() : $params]]
    ]);

    $ch = curl_init(NEO4J_URL);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Accept: application/json',
            'Authorization: Basic ' . base64_encode(NEO4J_USER . ':' . NEO4J_PASS),
        ],
    ]);
    $raw   = curl_exec($ch);
    $errno = curl_errno($ch);
    // curl_close() removed — deprecated and no-op since PHP 8.0

    if ($errno) throw new RuntimeException("Neo4j connection failed: " . curl_strerror($errno));

    $result = json_decode($raw, true);
    if (!empty($result['errors'])) {
        throw new RuntimeException($result['errors'][0]['message']);
    }

    $columns = $result['results'][0]['columns'] ?? [];
    $rows    = [];
    foreach ($result['results'][0]['data'] ?? [] as $item) {
        $row = [];
        foreach ($columns as $i => $col) {
            $row[$col] = $item['row'][$i];
        }
        $rows[] = $row;
    }
    return $rows;
}

function getAllTopics(): array {
    $rows = neo4j_run(
        'MATCH (t:Topic)
         OPTIONAL MATCH (t)-[:RELATED_TO]->(r:Topic)
         WITH t, collect(r) AS related
         RETURN elementId(t) AS id, t.name AS name,
                [x IN related | {id: elementId(x), name: x.name}] AS relatedTopics
         ORDER BY t.name'
    );
    return $rows;
}

function addTopic(string $name): array {
    $existing = neo4j_run(
        'MATCH (t:Topic {name: $name}) RETURN t',
        ['name' => $name]
    );
    if (!empty($existing)) {
        throw new RuntimeException('Topic already exists!');
    }
    $rows = neo4j_run(
        'CREATE (t:Topic {name: $name}) RETURN elementId(t) AS id, t.name AS name',
        ['name' => $name]
    );
    return array_merge($rows[0], ['relatedTopics' => []]);
}

function relateTopics(string $id1, string $id2): array {
    $rows = neo4j_run(
        'MATCH (t1:Topic) WHERE elementId(t1) = $id1
         MATCH (t2:Topic) WHERE elementId(t2) = $id2
         MERGE (t1)-[:RELATED_TO]->(t2)
         RETURN elementId(t1) AS id, t1.name AS name',
        ['id1' => $id1, 'id2' => $id2]
    );
    if (empty($rows)) throw new RuntimeException('One or both topics not found');
    return $rows[0];
}

function getLearningPath(string $name): array {
    $rows = neo4j_run(
        'MATCH path = (start:Topic {name: $name})-[:RELATED_TO*1..6]->(end:Topic)
         UNWIND nodes(path) AS n
         RETURN DISTINCT n.name AS name',
        ['name' => $name]
    );
    $result = [$name];
    foreach ($rows as $r) {
        if (!in_array($r['name'], $result)) {
            $result[] = $r['name'];
        }
    }
    return $result;
}

function getRecommendations(string $name, array $learned): array {
    $rows = neo4j_run(
        'MATCH (t:Topic {name: $name})-[:RELATED_TO]->(r:Topic)
         RETURN DISTINCT r.name AS name',
        ['name' => $name]
    );
    return array_values(array_filter(
        array_map(fn($r) => $r['name'], $rows),
        fn($n) => !in_array($n, $learned)
    ));
}

function deleteTopic(string $id): void {
    $rows = neo4j_run(
        'MATCH (t:Topic) WHERE elementId(t) = $id RETURN t',
        ['id' => $id]
    );
    if (empty($rows)) throw new RuntimeException('Topic not found');
    neo4j_run(
        'MATCH (t:Topic) WHERE elementId(t) = $id DETACH DELETE t',
        ['id' => $id]
    );
}

function getGraphContextForAI(string $topicName): string {
    $related = getRecommendations($topicName, []);
    if (empty($related)) {
        return "From the graph: no RELATED_TO neighbors for \"$topicName\".";
    }
    return "From the graph, topics linked from \"$topicName\": " . implode(', ', $related) . '.';
}
