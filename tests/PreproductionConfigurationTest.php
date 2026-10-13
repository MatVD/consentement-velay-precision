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

    public function testPreproductionUsesIsolatedComposeProjectAndLoopbackOnly(): void
    {
        $base = Yaml::parseFile($this->root().'/compose.yaml');
        $stage = Yaml::parseFile($this->root().'/compose.preprod.yaml');

        self::assertSame('velay-consentement-preprod', $stage['name']);
        self::assertSame('prod', $stage['services']['app']['environment']['APP_ENV']);
        self::assertSame('0', $stage['services']['app']['environment']['APP_DEBUG']);
        self::assertSame(':80', $stage['services']['app']['environment']['SERVER_NAME']);
        self::assertSame('null://null', $stage['services']['app']['environment']['MAILER_DSN']);
        self::assertSame('0', $stage['services']['app']['environment']['VELAY_RETENTION_PURGE_ENABLED']);
        self::assertSame(
            'https://consentement.matblock.com',
            $stage['services']['app']['environment']['PUBLIC_BASE_URL']
        );
        self::assertCount(1, $stage['services']['app']['ports']);
        self::assertStringStartsWith('127.0.0.1:', $stage['services']['app']['ports'][0]);
        self::assertStringEndsWith(':80', $stage['services']['app']['ports'][0]);
        self::assertEmpty($stage['services']['database']['ports']);
        self::assertArrayNotHasKey('ports', $base['services']['database']);
        self::assertSame('prod', $stage['services']['app']['build']['args']['APP_BUILD_ENV']);
    }

    public function testReverseProxyRequiresPasswordAndDoesNotExposeTokensInAccessLogs(): void
    {
        $nginx = file_get_contents(
            $this->root().'/deploy/nginx/consentement.matblock.com.conf.example'
        );

        self::assertIsString($nginx);
        self::assertStringContainsString('server_name consentement.matblock.com;', $nginx);
        self::assertStringContainsString('auth_basic_user_file ', $nginx);
        self::assertStringContainsString('access_log off;', $nginx);
        self::assertStringContainsString('proxy_pass http://127.0.0.1:8091;', $nginx);
        self::assertStringContainsString('proxy_set_header X-Forwarded-For $remote_addr;', $nginx);
    }
}
