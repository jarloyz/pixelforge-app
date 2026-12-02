<?php

declare(strict_types=1);

namespace Tests\Feature\Pixelforge;

use Tests\TestCase;

class PixelforgeConfigTest extends TestCase
{
    private const NAMES = [
        'PIXELFORGE_API_KEY',
        'PIXELFORGE_WEBHOOK_SECRET',
        'PIXELFORGE_BASE_URL',
    ];

    /** @var array<string, array{env: mixed, server: mixed, putenv: string|false}> */
    private array $original = [];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (self::NAMES as $name) {
            $this->original[$name] = [
                'env' => $_ENV[$name] ?? null,
                'server' => $_SERVER[$name] ?? null,
                'putenv' => getenv($name),
            ];
        }
    }

    protected function tearDown(): void
    {
        foreach (self::NAMES as $name) {
            $saved = $this->original[$name];

            if ($saved['env'] === null) {
                unset($_ENV[$name]);
            } else {
                $_ENV[$name] = $saved['env'];
            }

            if ($saved['server'] === null) {
                unset($_SERVER[$name]);
            } else {
                $_SERVER[$name] = $saved['server'];
            }

            if ($saved['putenv'] === false) {
                putenv($name);
            } else {
                putenv($name.'='.$saved['putenv']);
            }
        }

        parent::tearDown();
    }

    public function test_config_reads_the_three_env_variables(): void
    {
        $this->setEnv('PIXELFORGE_API_KEY', 'test-pixelforge-key');
        $this->setEnv('PIXELFORGE_WEBHOOK_SECRET', 'test-webhook-secret');
        $this->setEnv('PIXELFORGE_BASE_URL', 'https://pixelforge.test/v1');

        $services = require config_path('services.php');
        $pixelforge = $services['pixelforge'];

        $this->assertTrue($pixelforge['key'] === 'test-pixelforge-key', 'services.pixelforge.key does not match PIXELFORGE_API_KEY');
        $this->assertTrue($pixelforge['webhook_secret'] === 'test-webhook-secret', 'services.pixelforge.webhook_secret does not match PIXELFORGE_WEBHOOK_SECRET');
        $this->assertTrue($pixelforge['base_url'] === 'https://pixelforge.test/v1', 'services.pixelforge.base_url does not match PIXELFORGE_BASE_URL');
    }

    public function test_base_url_defaults_to_the_public_url_when_unset(): void
    {
        $this->unsetEnv('PIXELFORGE_BASE_URL');

        $services = require config_path('services.php');

        $this->assertTrue(
            $services['pixelforge']['base_url'] === 'https://pixelforge.promptedit.dev/v1',
            'services.pixelforge.base_url is not the public default URL when PIXELFORGE_BASE_URL is unset'
        );
    }

    public function test_env_example_lists_the_three_names_without_secrets(): void
    {
        $template = file_get_contents(base_path('.env.example'));

        $this->assertMatchesRegularExpression('/^PIXELFORGE_API_KEY=$/m', $template);
        $this->assertMatchesRegularExpression('/^PIXELFORGE_WEBHOOK_SECRET=$/m', $template);
        $this->assertMatchesRegularExpression('/^PIXELFORGE_BASE_URL=https:\/\/pixelforge\.promptedit\.dev\/v1$/m', $template);
    }

    private function setEnv(string $name, string $value): void
    {
        $_ENV[$name] = $value;
        $_SERVER[$name] = $value;
        putenv($name.'='.$value);
    }

    private function unsetEnv(string $name): void
    {
        unset($_ENV[$name], $_SERVER[$name]);
        putenv($name);
    }
}
