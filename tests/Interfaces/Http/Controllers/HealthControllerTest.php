<?php

declare(strict_types=1);

namespace TiendaTurismo\GestionDatos\Tests\Interfaces\Http\Controllers;

use PHPUnit\Framework\TestCase;
use TiendaTurismo\GestionDatos\Interfaces\Http\Controllers\HealthController;

final class HealthControllerTest extends TestCase
{
    private HealthController $controller;

    protected function setUp(): void
    {
        $this->setEnv('APP_ENV', 'test');
        $this->setEnv('DB_DATABASE', 'tienda_de_turismo_admin');
        $this->setEnv('DB_USERNAME', 'root');
        $this->setEnv('DB_PASSWORD', 'secret');
        $this->setEnv('DB_HOST', '127.0.0.1');
        $this->setEnv('DB_PORT', '3306');
        $this->controller = new HealthController();
    }

    public function test_check_retorna_status_ok(): void
    {
        $response = $this->controller->check();

        $this->assertSame(200, $response->getStatusCode());

        $content = json_decode($response->getContent(), true);

        $this->assertSame('ok', $content['status']);
        $this->assertArrayHasKey('timestamp', $content);
        $this->assertArrayHasKey('php_version', $content);
        $this->assertArrayHasKey('app_env', $content);
        $this->assertSame('test', $content['app_env']);
    }

    public function test_check_retorna_timestamp_valido(): void
    {
        $response = $this->controller->check();

        $content = json_decode($response->getContent(), true);

        $this->assertNotFalse(strtotime($content['timestamp']));
    }

    public function test_check_retorna_php_version(): void
    {
        $response = $this->controller->check();

        $content = json_decode($response->getContent(), true);

        $this->assertSame(PHP_VERSION, $content['php_version']);
    }

    public function test_checkDb_retorna_ok_y_usa_dependencias_inyectadas(): void
    {
        $envPath = null;
        $connectionParams = null;

        $controller = new HealthController(
            function (string $path) use (&$envPath): void {
                $envPath = $path;
            },
            function (array $params) use (&$connectionParams): object {
                $connectionParams = $params;

                return new class {
                    public function getNativeConnection(): void
                    {
                    }
                };
            },
        );

        $response = $controller->checkDb();

        $this->assertSame(200, $response->getStatusCode());
        $content = json_decode((string) $response->getContent(), true);
        $this->assertSame('ok', $content['status']);
        $this->assertTrue($content['db_connected']);
        $this->assertSame('tienda_de_turismo_admin', $content['database']);
        $this->assertNotNull($envPath);
        $this->assertStringEndsWith('/.env', $envPath);
        $this->assertSame('tienda_de_turismo_admin', $connectionParams['dbname']);
        $this->assertSame('root', $connectionParams['user']);
        $this->assertSame('secret', $connectionParams['password']);
        $this->assertSame('127.0.0.1', $connectionParams['host']);
        $this->assertSame(3306, $connectionParams['port']);
    }

    public function test_checkDb_retorna_error_si_falla_la_conexion(): void
    {
        $controller = new HealthController(
            static function (string $path): void {
            },
            static function (array $params): object {
                throw new \RuntimeException('No se pudo conectar a la base de datos.');
            },
        );

        $response = $controller->checkDb();

        $this->assertSame(200, $response->getStatusCode());
        $content = json_decode((string) $response->getContent(), true);
        $this->assertSame('error', $content['status']);
        $this->assertSame('No se pudo conectar a la base de datos.', $content['error']);
    }

    public function test_rutas_definen_endpoint_db(): void
    {
        $routes = HealthController::rutas();
        $route = $routes->get('health.db');

        $this->assertNotNull($route);
        $this->assertSame('/api/health/db', $route->getPath());
        $this->assertSame(['GET'], $route->getMethods());
        $this->assertSame('checkDb', $route->getDefault('_action'));
    }

    private function setEnv(string $key, string $value): void
    {
        $_ENV[$key] = $value;
        putenv($key . '=' . $value);
    }
}
