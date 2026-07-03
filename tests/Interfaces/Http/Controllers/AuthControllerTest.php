<?php

declare(strict_types=1);

namespace TiendaTurismo\GestionDatos\Tests\Interfaces\Http\Controllers;

use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use TiendaTurismo\GestionDatos\Infrastructure\Security\JwtService;
use TiendaTurismo\GestionDatos\Interfaces\Http\Controllers\AuthController;

final class AuthControllerTest extends TestCase
{
    private JwtService $jwt;
    private AuthController $controller;
    private string $tokenValido;

    protected function setUp(): void
    {
        $_ENV['JWT_SECRET'] = 'test_secret_key';
        $_ENV['JWT_TTL'] = '3600';

        $this->jwt = new JwtService();
        $this->tokenValido = $this->jwt->encode([
            'sub' => 7,
            'email' => 'user@test.com',
            'rol' => 'vendedor',
        ]);
        $this->controller = new AuthController($this->jwt);
    }

    public function test_verificar_retorna_401_sin_token(): void
    {
        $response = $this->controller->verificar(new Request());

        $this->assertSame(401, $response->getStatusCode());
        $content = json_decode((string) $response->getContent(), true);
        $this->assertSame(false, $content['valido']);
    }

    public function test_verificar_retorna_401_con_token_invalido(): void
    {
        $request = new Request([], [], [], [], [], ['HTTP_AUTHORIZATION' => 'Bearer token-invalido']);

        $response = $this->controller->verificar($request);

        $this->assertSame(401, $response->getStatusCode());
        $content = json_decode((string) $response->getContent(), true);
        $this->assertSame(false, $content['valido']);
    }

    public function test_verificar_retorna_usuario_valido(): void
    {
        $request = new Request([], [], [], [], [], ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->tokenValido]);

        $response = $this->controller->verificar($request);

        $this->assertSame(200, $response->getStatusCode());
        $content = json_decode((string) $response->getContent(), true);
        $this->assertSame(true, $content['valido']);
        $this->assertSame(7, $content['usuario']['id']);
        $this->assertSame('user@test.com', $content['usuario']['email']);
        $this->assertSame('vendedor', $content['usuario']['rol']);
    }

    public function test_rutas_definen_endpoint_de_verificacion(): void
    {
        $routes = AuthController::rutas();
        $route = $routes->get('auth.verificar');

        $this->assertNotNull($route);
        $this->assertSame('/api/auth/verificar', $route->getPath());
        $this->assertSame(['GET'], $route->getMethods());
        $this->assertSame('verificar', $route->getDefault('_action'));
    }
}
