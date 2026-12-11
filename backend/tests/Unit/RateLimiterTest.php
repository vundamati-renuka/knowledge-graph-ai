<?php
declare(strict_types=1);

namespace GraphMind\Tests\Unit;

use GraphMind\App;
use GraphMind\Http\RateLimiter;
use GraphMind\Http\Request;
use GraphMind\Tests\Support\FakeLlmClient;
use GraphMind\Tests\Support\InMemoryGraphRepository;
use PHPUnit\Framework\TestCase;

final class RateLimiterTest extends TestCase
{
    private string $dir;
    private int $now = 1_000_000;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/graphmind-test-' . bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/{,*/}*', GLOB_BRACE) ?: [] as $f) {
            is_file($f) && unlink($f);
        }
        foreach ([$this->dir . '/ai', $this->dir . '/write', $this->dir] as $d) {
            is_dir($d) && @rmdir($d);
        }
    }

    private function limiter(int $limit, int $window, string $sub = ''): RateLimiter
    {
        return new RateLimiter($this->dir . $sub, $limit, $window, fn () => $this->now);
    }

    public function testAllowsUpToTheLimitThenAsksToWait(): void
    {
        $limiter = $this->limiter(3, 600);

        $this->assertSame([0, 0, 0], [$limiter->hit('1.2.3.4'), $limiter->hit('1.2.3.4'), $limiter->hit('1.2.3.4')]);
        $this->now += 100;
        $this->assertSame(500, $limiter->hit('1.2.3.4'), 'seconds until the window ends');
        $this->assertSame(0, $limiter->hit('5.6.7.8'), 'other visitors are not affected');
    }

    public function testWindowResets(): void
    {
        $limiter = $this->limiter(1, 60);
        $limiter->hit('ip');
        $this->assertGreaterThan(0, $limiter->hit('ip'));

        $this->now += 60;
        $this->assertSame(0, $limiter->hit('ip'));
    }

    public function testFromSetting(): void
    {
        $this->assertNull(RateLimiter::fromSetting('', $this->dir));
        $this->assertNull(RateLimiter::fromSetting('0/600', $this->dir));
        $this->assertNull(RateLimiter::fromSetting('lots', $this->dir));
        $this->assertInstanceOf(RateLimiter::class, RateLimiter::fromSetting(' 20 / 600 ', $this->dir));
    }

    public function testAppLimitsAiAndWritesSeparatelyAndLeavesReadsAlone(): void
    {
        $app = new App(
            (new InMemoryGraphRepository())->seed('Vue'),
            new FakeLlmClient('{"topics": ["Pinia"]}'),
            $this->limiter(1, 600, '/ai'),
            $this->limiter(1, 600, '/write'),
        );
        $call = fn (string $method, string $path, array $query = [], array $body = []) =>
            $app->handle(new Request($method, $path, $query, $body, [], '9.9.9.9'))->status;

        $this->assertSame(200, $call('GET', '/api/ai/related', ['topic' => 'Vue']));
        $this->assertSame(429, $call('GET', '/api/ai/related', ['topic' => 'Vue']));

        $this->assertSame(201, $call('POST', '/api/topics', [], ['name' => 'React']));
        $this->assertSame(429, $call('POST', '/api/topics', [], ['name' => 'Svelte']));

        for ($i = 0; $i < 5; $i++) {
            $this->assertSame(200, $call('GET', '/api/graph'), 'reading is never limited');
        }

        $res = $app->handle(new Request('POST', '/api/topics', [], ['name' => 'X'], [], '9.9.9.9'));
        $this->assertStringContainsString('public demo', $res->data['error']);
    }
}
