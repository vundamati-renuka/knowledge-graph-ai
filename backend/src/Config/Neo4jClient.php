<?php
declare(strict_types=1);

namespace GraphMind\Config;

use GraphMind\Exceptions\HttpException;
use stdClass;

/**
 * Runs Cypher through Neo4j's HTTP transaction endpoint (no extra PHP extensions needed).
 * Several statements sent together run in ONE transaction: all succeed or none do.
 */
final class Neo4jClient
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $database,
        private readonly string $user,
        private readonly string $pass,
        private readonly int $timeoutSeconds = 15,
    ) {
    }

    public static function fromEnv(): self
    {
        return new self(
            rtrim(Env::get('NEO4J_URL', 'http://localhost:7474'), '/'),
            Env::get('NEO4J_DATABASE', 'neo4j'),
            Env::get('NEO4J_USER', 'neo4j'),
            Env::get('NEO4J_PASS', ''),
        );
    }

    /**
     * Run one statement.
     *
     * @param array<string, mixed> $params
     * @return list<array<string, mixed>>  One associative array per row.
     */
    public function run(string $cypher, array $params = []): array
    {
        return $this->transaction([[$cypher, $params]])[0];
    }

    /**
     * Run several statements in a single transaction.
     *
     * @param list<array{0: string, 1?: array<string, mixed>}> $statements
     * @return list<list<array<string, mixed>>>  Rows for each statement, in order.
     */
    public function transaction(array $statements): array
    {
        $payload = ['statements' => array_map(
            fn (array $s) => [
                'statement'  => $s[0],
                // An empty PHP array would encode as [], but Neo4j needs an object {}.
                'parameters' => empty($s[1]) ? new stdClass() : $s[1],
            ],
            $statements,
        )];

        $ch = curl_init("{$this->baseUrl}/db/{$this->database}/tx/commit");
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload),
            CURLOPT_TIMEOUT        => $this->timeoutSeconds,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Accept: application/json',
                'Authorization: Basic ' . base64_encode("{$this->user}:{$this->pass}"),
            ],
        ]);
        $raw    = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($raw === false) {
            error_log('[GraphMind] Neo4j connection failed: ' . curl_error($ch));
            throw new HttpException('Neo4j is not reachable. Start your database in Neo4j Desktop.', 503);
        }
        if ($status === 401) {
            throw new HttpException('Neo4j rejected the username/password in backend/.env', 503);
        }

        $result = json_decode((string) $raw, true);
        if (!is_array($result)) {
            throw new HttpException("Unexpected response from Neo4j (HTTP $status)", 502);
        }
        if (!empty($result['errors'])) {
            $this->throwFor($result['errors'][0]);
        }

        $out = [];
        foreach ($result['results'] ?? [] as $statementResult) {
            $columns = $statementResult['columns'] ?? [];
            $rows    = [];
            foreach ($statementResult['data'] ?? [] as $item) {
                $rows[] = array_combine($columns, $item['row']);
            }
            $out[] = $rows;
        }
        return $out;
    }

    /** @param array{code?: string, message?: string} $error */
    private function throwFor(array $error): never
    {
        $code    = $error['code'] ?? '';
        $message = $error['message'] ?? 'Unknown Neo4j error';

        if (str_contains($code, 'ConstraintValidationFailed')) {
            throw HttpException::conflict('That topic already exists');
        }
        if (str_contains($code, 'Security.Unauthorized')) {
            throw new HttpException('Neo4j rejected the username/password in backend/.env', 503);
        }
        if (str_contains($code, 'DatabaseNotFound') || str_contains($code, 'DatabaseUnavailable')) {
            throw new HttpException('The Neo4j database is not available. Is it started?', 503);
        }

        error_log("[GraphMind] Neo4j error $code: $message");
        throw new \RuntimeException("Neo4j error $code: $message");
    }
}
