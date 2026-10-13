<?php
namespace App\Tests;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

final class PreproductionConfigurationTest extends TestCase
{
    private function root(): string
    {
        return dirname(__DIR__);
    }

    public function testPreproductionUsesFrankenPhpDirectlyOnPublicHttpAndHttpsPorts(): void
    {
        $base = Yaml::parseFile($this->root().'/compose.yaml');
        $stage = Yaml::parseFile($this->root().'/compose.preprod.yaml');

        self::assertSame('velay-consentement-preprod', $stage['name']);
        self::assertSame('prod', $stage['services']['app']['environment']['APP_ENV']);
        self::assertSame('0', $stage['services']['app']['environment']['APP_DEBUG']);
        self::assertSame(
            ['disable_dotenv' => true],
            json_decode($stage['services']['app']['environment']['APP_RUNTIME_OPTIONS'], true, 512, JSON_THROW_ON_ERROR)
        );
        self::assertSame('consentement.matblock.com', $stage['services']['app']['environment']['SERVER_NAME']);
        self::assertSame('null://null', $stage['services']['app']['environment']['MAILER_DSN']);
        self::assertSame('0', $stage['services']['app']['environment']['VELAY_RETENTION_PURGE_ENABLED']);
        self::assertSame(
            'https://consentement.matblock.com',
            $stage['services']['app']['environment']['PUBLIC_BASE_URL']
        );
        self::assertSame(['80:80', '443:443', '443:443/udp'], $stage['services']['app']['ports']);
        self::assertContains(
            './deploy/caddy/Caddyfile.preprod:/etc/frankenphp/Caddyfile:ro',
            $stage['services']['app']['volumes']
        );
        self::assertArrayHasKey('PREPROD_BASIC_AUTH_USER', $stage['services']['app']['environment']);
        self::assertArrayHasKey('PREPROD_BASIC_AUTH_HASH', $stage['services']['app']['environment']);
        self::assertArrayNotHasKey('SYMFONY_TRUSTED_PROXIES', $stage['services']['app']['environment']);
        self::assertEmpty($stage['services']['database']['ports']);
        self::assertArrayNotHasKey('ports', $base['services']['database']);
        self::assertSame('prod', $stage['services']['app']['build']['args']['APP_BUILD_ENV']);
    }

    public function testCaddySecuresPreproductionWithoutNginxOrRequestUriLogging(): void
    {
        $caddyfile = file_get_contents($this->root().'/deploy/caddy/Caddyfile.preprod');
        self::assertIsString($caddyfile);
        self::assertStringContainsString('{$SERVER_NAME}', $caddyfile);
        self::assertStringContainsString('basic_auth {', $caddyfile);
        self::assertStringContainsString('{$PREPROD_BASIC_AUTH_USER} {$PREPROD_BASIC_AUTH_HASH}', $caddyfile);
        self::assertStringContainsString('Referrer-Policy "no-referrer"', $caddyfile);
        self::assertStringContainsString('php_server', $caddyfile);
        self::assertStringNotContainsString('access_log', $caddyfile);
        self::assertStringNotContainsString('log {', $caddyfile);
        self::assertFileDoesNotExist($this->root().'/deploy/nginx/consentement.matblock.com.conf.example');
    }

    public function testProductionAlsoRunsFrankenPhpWithCaddyTlsDirectly(): void
    {
        $prod = Yaml::parseFile($this->root().'/compose.prod.yaml');
        self::assertSame(['80:80', '443:443', '443:443/udp'], $prod['services']['app']['ports']);
        self::assertSame('prod', $prod['services']['app']['environment']['APP_ENV']);
        self::assertSame('0', $prod['services']['app']['environment']['APP_DEBUG']);
        self::assertSame(
            ['disable_dotenv' => true],
            json_decode($prod['services']['app']['environment']['APP_RUNTIME_OPTIONS'], true, 512, JSON_THROW_ON_ERROR)
        );

        $caddyfile = file_get_contents($this->root().'/docker/frankenphp/Caddyfile');
        self::assertIsString($caddyfile);
        self::assertStringContainsString('{$SERVER_NAME:localhost}', $caddyfile);
        self::assertStringContainsString('Referrer-Policy "no-referrer"', $caddyfile);
        self::assertStringContainsString('php_server', $caddyfile);
    }
}
