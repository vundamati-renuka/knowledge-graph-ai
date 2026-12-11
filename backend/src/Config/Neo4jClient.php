<?php
declare(strict_types=1);

namespace GraphMind\Config;

use GraphMind\Exceptions\HttpException;
use stdClass;

/**
 * Runs Cypher through Neo4j's HTTP Query API (/db/{db}/query/v2), so no PHP driver or
 * extension is needed. Works the same on Neo4j Desktop/Server (5.19+) and Neo4j AuraDB.
 *
 * One statement runs as a single request. Several statements run in ONE explicit
 * transaction: all succeed or none do.
 */
final class Neo4jClient
{
    /** Aura routes every request of a transaction to the same server via this header. */
    private const AFFINITY_HEADER = 'neo4j-cluster-affinity';

    public function __construct(
        private readonly string $baseUrl,
        private readonly string $database,
        private readonly string $user,
        private readonly string $pass,
        private readonly int $timeoutSeconds = 15,
        private readonly ?string $caBundle = null,
    ) {
    }

    public static function fromEnv(): self
    {
        return new self(
            rtrim(Env::get('NEO4J_URL', 'http://localhost:7474'), '/'),
            Env::get('NEO4J_DATABASE', 'neo4j'),
            Env::get('NEO4J_USER', 'neo4j'),
            Env::get('NEO4J_PASS', ''),
            caBundle: self::localCaBundle(),
        );
    }

    /**
     * On a laptop whose network inspects HTTPS traffic (e.g. an office network), PHP needs the
     * project's cacert.pem to trust cloud databases such as Neo4j Aura. Servers (Docker) don't
     * have this file and simply use the system certificates.
     */
    private static function localCaBundle(): ?string
    {
        $file = dirname(__DIR__, 3) . '/cacert.pem';
        return is_file($file) ? $file : null;
    }

    /**
     * Run one statement.
     *
     * @param array<string, mixed> $params
     * @return list<array<string, mixed>>  One associative array per row.
     */
    public function run(string $cypher, array $params = []): array
    {
        [, $body] = $this->request('POST', '', self::statement($cypher, $params));
        return self::rows($body);
    }

    /**
     * Run several statements in a single transaction.
     *
     * @param list<array{0: string, 1?: array<string, mixed>}> $statements
     * @return list<list<array<string, mixed>>>  Rows for each statement, in order.
     */
    public function transaction(array $statements): array
    {
        if (count($statements) === 1) {
            return [$this->run($statements[0][0], $statements[0][1] ?? [])];
        }

        [$headers, $body] = $this->request('POST', '/tx', new stdClass());
        $txId = $body['transaction']['id'] ?? throw new \RuntimeException('Neo4j did not open a transaction');
        $affinity = isset($headers[self::AFFINITY_HEADER]) ? [self::AFFINITY_HEADER . ': ' . $headers[self::AFFINITY_HEADER]] : [];

        try {
            $out = [];
            foreach ($statements as $s) {
                [, $result] = $this->request('POST', "/tx/$txId", self::statement($s[0], $s[1] ?? []), $affinity);
                $out[] = self::rows($result);
            }
            $this->request('POST', "/tx/$txId/commit", new stdClass(), $affinity);
            return $out;
        } catch (\Throwable $e) {
            try {
                $this->request('DELETE', "/tx/$txId", null, $affinity);
            } catch (\Throwable) {
                // The transaction may already be closed; Neo4j rolls it back on timeout anyway.
            }
            throw $e;
        }
    }

    /** @param array<string, mixed> $params */
    private static function statement(string $cypher, array $params): array
    {
        // An empty PHP array would encode as [], but Neo4j needs an object {}.
        return ['statement' => $cypher, 'parameters' => $params === [] ? new stdClass() : $params];
    }

    /** Turn {"data": {"fields": [...], "values": [[...]]}} into associative rows. */
    private static function rows(array $body): array
    {
        $fields = $body['data']['fields'] ?? [];
        return array_map(fn (array $values) => array_combine($fields, $values), $body['data']['values'] ?? []);
    }

    /**
     * Send one request to the Query API.
     *
     * @param list<string> $extraHeaders
     * @return array{0: array<string, string>, 1: array}  Response headers (lower-case names) and JSON body.
     */
    private function request(string $method, string $path, mixed $payload, array $extraHeaders = []): array
    {
        $headers = [];
        $ch = curl_init("{$this->baseUrl}/db/{$this->database}/query/v2$path");
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_TIMEOUT        => $this->timeoutSeconds,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Accept: application/json',
                'Authorization: Basic ' . base64_encode("{$this->user}:{$this->pass}"),
                ...$extraHeaders,
            ],
            CURLOPT_HEADERFUNCTION => function ($ch, string $line) use (&$headers): int {
                if (str_contains($line, ':')) {
                    [$name, $value] = explode(':', $line, 2);
                    $headers[strtolower(trim($name))] = trim($value);
                }
                return strlen($line);
            },
        ]);
        if ($this->caBundle !== null) {
            curl_setopt($ch, CURLOPT_CAINFO, $this->caBundle);
        }
        if ($payload !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        }

        $raw    = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($raw === false) {
            error_log('[GraphMind] Neo4j connection failed: ' . curl_error($ch));
            throw new HttpException('Neo4j is not reachable. Check that your database is running.', 503);
        }
        if ($status === 401 || $status === 403) {
            throw new HttpException('Neo4j rejected the username/password in the backend settings', 503);
        }

        $body = $raw === '' ? [] : json_decode((string) $raw, true);
        if (!is_array($body)) {
            throw new HttpException("Unexpected response from Neo4j (HTTP $status)", 502);
        }
        // The Query API answers 202 even when a statement fails; failures are in "errors".
        if (!empty($body['errors'])) {
            $this->throwFor($body['errors'][0]);
        }
        if ($status >= 400) {
            throw new HttpException("Unexpected response from Neo4j (HTTP $status)", 502);
        }
        return [$headers, $body];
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
            throw new HttpException('Neo4j rejected the username/password in the backend settings', 503);
        }
        if (str_contains($code, 'DatabaseNotFound') || str_contains($code, 'DatabaseUnavailable')) {
            throw new HttpException('The Neo4j database is not available. Is it started?', 503);
        }

        error_log("[GraphMind] Neo4j error $code: $message");
        throw new \RuntimeException("Neo4j error $code: $message");
    }
}
