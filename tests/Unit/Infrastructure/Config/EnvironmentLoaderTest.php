<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Config;

use App\Infrastructure\Config\EnvironmentLoader;
use PHPUnit\Framework\TestCase;

final class EnvironmentLoaderTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        $this->file = tempnam(sys_get_temp_dir(), 'env-test-') ?: throw new \RuntimeException('Fichier temporaire indisponible.');
    }

    protected function tearDown(): void
    {
        putenv('TEST_ENV_VALUE');
        unset($_ENV['TEST_ENV_VALUE']);
        unlink($this->file);
    }

    public function testItLoadsVariablesAndRemovesQuotes(): void
    {
        file_put_contents($this->file, "# commentaire\nTEST_ENV_VALUE=\"bonjour\"\n");

        EnvironmentLoader::load($this->file);

        self::assertSame('bonjour', getenv('TEST_ENV_VALUE'));
        self::assertSame('bonjour', $_ENV['TEST_ENV_VALUE']);
    }
}
