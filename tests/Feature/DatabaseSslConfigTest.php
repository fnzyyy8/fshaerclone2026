<?php

namespace Tests\Feature;

use PDO;
use Symfony\Component\Yaml\Yaml;
use Tests\TestCase;

/**
 * Production reaches the host MySQL over TCP through mysql-docker-proxy
 * (scripts/deploy/mysql-docker-proxy/README.md). MySQL 8's first login after
 * a restart needs TLS there, so DB_SSL must turn TLS on.
 */
class DatabaseSslConfigTest extends TestCase
{
    private function mysqlOptions(bool $ssl): array
    {
        $previous = getenv('DB_SSL');
        putenv('DB_SSL='.($ssl ? 'true' : 'false'));
        $_ENV['DB_SSL'] = $_SERVER['DB_SSL'] = $ssl ? 'true' : 'false';

        try {
            return (require config_path('database.php'))['connections']['mysql']['options'];
        } finally {
            $previous === false ? putenv('DB_SSL') : putenv("DB_SSL={$previous}");
            unset($_ENV['DB_SSL'], $_SERVER['DB_SSL']);
        }
    }

    public function test_db_ssl_turns_on_tls_without_certificate_check(): void
    {
        $options = $this->mysqlOptions(true);

        $this->assertSame('DEFAULT', $options[PDO::MYSQL_ATTR_SSL_CIPHER] ?? null);
        $this->assertFalse($options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] ?? null);
    }

    public function test_no_tls_options_without_db_ssl(): void
    {
        $options = $this->mysqlOptions(false);

        $this->assertArrayNotHasKey(PDO::MYSQL_ATTR_SSL_CIPHER, $options);
        $this->assertArrayNotHasKey(PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT, $options);
    }

    public function test_production_containers_use_the_proxy_not_the_socket_mount(): void
    {
        $compose = Yaml::parseFile(base_path('docker-compose.prod.yml'));
        $base = $compose['x-app-base'];

        $this->assertSame('host.docker.internal', $base['environment']['DB_HOST']);
        $this->assertSame('', $base['environment']['DB_SOCKET']);
        $this->assertSame('true', $base['environment']['DB_SSL']);
        $this->assertEmpty(array_filter($base['volumes'], fn ($v) => str_contains($v, 'mysqld')));
    }
}
