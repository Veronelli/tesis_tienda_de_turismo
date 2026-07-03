<?php

declare(strict_types=1);

namespace TiendaTurismo\GestionDatos\Interfaces\Http\Controllers;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use TiendaTurismo\GestionDatos\Infrastructure\Config\EnvLoader;
use TiendaTurismo\GestionDatos\Infrastructure\Config\MariaDbConfig;
use Doctrine\DBAL\DriverManager;

final class HealthController
{
    /** @var callable(string):void */
    private $envLoader;

    /** @var callable(array<string, mixed>):object */
    private $connectionFactory;

    public function __construct(?callable $envLoader = null, ?callable $connectionFactory = null)
    {
        $this->envLoader = $envLoader ?? static function (string $path): void {
            EnvLoader::load($path);
        };

        $this->connectionFactory = $connectionFactory ?? static function (array $params): object {
            return DriverManager::getConnection($params);
        };
    }

    public function check(): JsonResponse
    {
        $data = [
            'status' => 'ok',
            'timestamp' => date('c'),
            'php_version' => PHP_VERSION,
            'app_env' => $_ENV['APP_ENV'] ?? 'unknown',
        ];

        return new JsonResponse($data);
    }

    public function checkDb(): JsonResponse
    {
        try {
            ($this->envLoader)(dirname(__DIR__, 4) . '/.env');
            $conn = ($this->connectionFactory)(MariaDbConfig::connectionParams());
            $conn->getNativeConnection();

            $data = [
                'status' => 'ok',
                'timestamp' => date('c'),
                'database' => $_ENV['DB_DATABASE'] ?? 'unknown',
                'db_connected' => true,
            ];
        } catch (\Throwable $e) {
            $data = [
                'status' => 'error',
                'timestamp' => date('c'),
                'error' => $e->getMessage(),
            ];
        }

        return new JsonResponse($data);
    }

    public static function rutas(): RouteCollection
    {
        $routes = new RouteCollection();

        $routes->add('health.check', new Route('/api/health', [
            '_controller' => self::class,
            '_action' => 'check',
        ], methods: ['GET']));

        $routes->add('health.db', new Route('/api/health/db', [
            '_controller' => self::class,
            '_action' => 'checkDb',
        ], methods: ['GET']));

        return $routes;
    }
}
