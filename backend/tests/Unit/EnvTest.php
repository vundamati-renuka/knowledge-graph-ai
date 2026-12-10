<?php
declare(strict_types=1);

namespace GraphMind\Tests\Unit;

use GraphMind\Config\Env;
use PHPUnit\Framework\TestCase;

final class EnvTest extends TestCase
{
    public function testLoadsValuesSkipsCommentsAndUnquotes(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'env');
        file_put_contents($file, "# comment\nGM_TEST_A=hello\nGM_TEST_B=\"quoted value\"\nnot a pair\nGM_TEST_C=a=b\n");

        Env::load($file);
        unlink($file);

        $this->assertSame('hello', Env::get('GM_TEST_A'));
        $this->assertSame('quoted value', Env::get('GM_TEST_B'));
        $this->assertSame('a=b', Env::get('GM_TEST_C'));
        $this->assertSame('fallback', Env::get('GM_TEST_MISSING', 'fallback'));
    }

    public function testRealEnvironmentVariablesWin(): void
    {
        putenv('GM_TEST_REAL=from-system');
        $file = tempnam(sys_get_temp_dir(), 'env');
        file_put_contents($file, "GM_TEST_REAL=from-file\n");

        Env::load($file);
        unlink($file);

        $this->assertSame('from-system', Env::get('GM_TEST_REAL'));
        putenv('GM_TEST_REAL');
    }
}
