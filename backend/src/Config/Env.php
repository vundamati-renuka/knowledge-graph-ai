<?php
declare(strict_types=1);

namespace GraphMind\Config;

/**
 * Minimal .env loader: reads KEY=VALUE lines into the environment.
 * Real environment variables always win over values in the file.
 */
final class Env
{
    public static function load(string $file): void
    {
        if (!is_file($file)) {
            return;
        }

        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                continue;
            }

            [$key, $value] = array_map('trim', explode('=', $line, 2));
            $value = self::unquote($value);

            if (getenv($key) === false) {
                putenv("$key=$value");
                $_ENV[$key] = $value;
            }
        }
    }

    /**
     * Loads the credentials file Neo4j Aura lets you download
     * (NEO4J_URI=neo4j+s://xxxx.databases.neo4j.io, NEO4J_USERNAME, NEO4J_PASSWORD)
     * and maps it to GraphMind's own setting names. Call it before load().
     */
    public static function loadAura(string $file): void
    {
        if (!is_file($file)) {
            throw new \RuntimeException("Aura credentials file not found: $file");
        }

        $aura = [];
        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            if (str_contains($line, '=') && !str_starts_with(trim($line), '#')) {
                [$key, $value] = array_map('trim', explode('=', $line, 2));
                $aura[$key] = self::unquote($value);
            }
        }

        $host = parse_url($aura['NEO4J_URI'] ?? '', PHP_URL_HOST);
        if (!$host || !isset($aura['NEO4J_USERNAME'], $aura['NEO4J_PASSWORD'])) {
            throw new \RuntimeException('This does not look like an Aura credentials file (it needs NEO4J_URI, NEO4J_USERNAME and NEO4J_PASSWORD).');
        }

        $values = [
            'NEO4J_URL'  => "https://$host",
            'NEO4J_USER' => $aura['NEO4J_USERNAME'],
            'NEO4J_PASS' => $aura['NEO4J_PASSWORD'],
        ];
        if (!empty($aura['NEO4J_DATABASE'])) {
            $values['NEO4J_DATABASE'] = $aura['NEO4J_DATABASE'];
        }
        foreach ($values as $key => $value) {
            if (getenv($key) === false) {
                putenv("$key=$value");
                $_ENV[$key] = $value;
            }
        }
    }

    /** Reads --aura=FILE from the command line, if given. */
    public static function loadAuraFromArgs(array $argv): void
    {
        foreach ($argv as $arg) {
            if (str_starts_with($arg, '--aura=')) {
                self::loadAura(trim(substr($arg, 7), "\"'"));
            }
        }
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        $value = $_ENV[$key] ?? getenv($key);
        return ($value === false || $value === null) ? $default : (string) $value;
    }

    private static function unquote(string $value): string
    {
        $len = strlen($value);
        if ($len >= 2 && ($value[0] === '"' || $value[0] === "'") && $value[$len - 1] === $value[0]) {
            return substr($value, 1, -1);
        }
        return $value;
    }
}
