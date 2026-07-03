<?php

declare(strict_types=1);

namespace TiendaTurismo\GestionDatos\Tests\Interfaces\Http\Controllers;

use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use TiendaTurismo\GestionDatos\Application\UseCases\Usuario\ObtenerUsuarioPorIdUseCase;
use TiendaTurismo\GestionDatos\Application\Services\PaqueteService;
use TiendaTurismo\GestionDatos\Domain\Models\Usuario;
use TiendaTurismo\GestionDatos\Domain\Repositories\UsuarioRepositoryInterface;
use TiendaTurismo\GestionDatos\Infrastructure\Security\JwtService;
use TiendaTurismo\GestionDatos\Interfaces\Http\Controllers\PaqueteController;
use TiendaTurismo\GestionDatos\Tests\Shared\Mocks\PaqueteServiceMockTrait;

final class PaqueteControllerTest extends TestCase
{
    use PaqueteServiceMockTrait;

    private PaqueteService $paqueteService;
    private PaqueteController $controller;
    private string $tokenValido;
    private string $tokenLector;

    protected function setUp(): void
    {
        $_ENV['JWT_SECRET'] = 'test_secret';
        $_ENV['JWT_TTL'] = '3600';

        $this->paqueteService = $this->createPaqueteServiceMock();

        $usuarioRepository = $this->createMock(UsuarioRepositoryInterface::class);
        $usuarioRepository->method('findById')->willReturnCallback(static function (int $id): ?Usuario {
            return match ($id) {
                1 => new Usuario('Juan', 'Vendedor', 'vendedor@test.com', 'secret123', 'vendedor', 1),
                2 => new Usuario('Ana', 'Lector', 'lector@test.com', 'secret123', 'lector', 2),
                default => null,
            };
        });

        $jwt = new JwtService();
        $this->tokenValido = $jwt->encode(['sub' => 1, 'email' => 'vendedor@test.com', 'rol' => 'vendedor']);
        $this->tokenLector = $jwt->encode(['sub' => 2, 'email' => 'lector@test.com', 'rol' => 'lector']);

        $this->controller = new PaqueteController(
            $this->paqueteService,
            new ObtenerUsuarioPorIdUseCase($usuarioRepository),
            $jwt,
        );
    }

    public function test_listar_retorna_paquetes(): void
    {
        $this->paqueteService
            ->method('listar')
            ->with([])
            ->willReturn([['id' => 1, 'nombre' => 'Paquete Test', 'imagen_secundaria' => null]]);

        $request = new Request();
        $response = $this->controller->listar($request);

        $this->assertSame(200, $response->getStatusCode());
        $content = json_decode((string) $response->getContent(), true);
        $this->assertCount(1, $content);
        $this->assertSame('Paquete Test', $content[0]['nombre']);
        $this->assertArrayHasKey('imagen_secundaria', $content[0]);
    }

    public function test_listar_retorna_500_si_el_servicio_falla(): void
    {
        $this->paqueteService
            ->method('listar')
            ->willThrowException(new \RuntimeException('Fallo al listar paquetes.'));

        $response = $this->controller->listar(new Request());

        $this->assertSame(500, $response->getStatusCode());
        $content = json_decode((string) $response->getContent(), true);
        $this->assertSame('Fallo al listar paquetes.', $content['error']);
    }

    public function test_listar_con_filtro_nombre(): void
    {
        $this->paqueteService
            ->expects($this->once())
            ->method('listar')
            ->with(['nombre' => 'costa'])
            ->willReturn([['id' => 1, 'nombre' => 'Paquete Costa']]);

        $request = new Request(['nombre' => 'costa']);
        $response = $this->controller->listar($request);

        $this->assertSame(200, $response->getStatusCode());
    }

    public function test_listar_con_filtro_mes_partida(): void
    {
        $this->paqueteService
            ->expects($this->once())
            ->method('listar')
            ->with(['mes_partida' => '7'])
            ->willReturn([]);

        $request = new Request(['mes_partida' => '7']);
        $response = $this->controller->listar($request);

        $this->assertSame(200, $response->getStatusCode());
    }

    public function test_listar_con_filtro_destino(): void
    {
        $this->paqueteService
            ->expects($this->once())
            ->method('listar')
            ->with(['destino_id' => 1])
            ->willReturn([]);

        $request = new Request(['destino_id' => '1']);
        $response = $this->controller->listar($request);

        $this->assertSame(200, $response->getStatusCode());
    }

    public function test_listar_con_orden_precio_asc(): void
    {
        $this->paqueteService
            ->expects($this->once())
            ->method('listar')
            ->with(['orden_precio' => 'asc'])
            ->willReturn([]);

        $request = new Request(['orden_precio' => 'asc']);
        $response = $this->controller->listar($request);

        $this->assertSame(200, $response->getStatusCode());
    }

    public function test_listar_con_orden_precio_desc(): void
    {
        $this->paqueteService
            ->expects($this->once())
            ->method('listar')
            ->with(['orden_precio' => 'desc'])
            ->willReturn([]);

        $request = new Request(['orden_precio' => 'desc']);
        $response = $this->controller->listar($request);

        $this->assertSame(200, $response->getStatusCode());
    }

    public function test_obtenerPorId_retorna_paquete(): void
    {
        $this->paqueteService
            ->method('obtenerPorId')
            ->with(1)
            ->willReturn(['id' => 1, 'nombre' => 'Paquete Test', 'imagen_secundaria' => null]);

        $request = new Request();
        $response = $this->controller->obtenerPorId($request, ['id' => '1']);

        $this->assertSame(200, $response->getStatusCode());
        $content = json_decode((string) $response->getContent(), true);
        $this->assertSame('Paquete Test', $content['nombre']);
        $this->assertArrayHasKey('imagen_secundaria', $content);
    }

    public function test_obtenerPorId_retorna_500_si_el_servicio_falla(): void
    {
        $this->paqueteService
            ->method('obtenerPorId')
            ->willThrowException(new \RuntimeException('Fallo al obtener paquete.'));

        $response = $this->controller->obtenerPorId(new Request(), ['id' => '1']);

        $this->assertSame(500, $response->getStatusCode());
        $content = json_decode((string) $response->getContent(), true);
        $this->assertSame('Fallo al obtener paquete.', $content['error']);
    }

    public function test_obtenerPorId_retorna_404_si_no_existe(): void
    {
        $this->paqueteService
            ->method('obtenerPorId')
            ->with(999)
            ->willReturn(null);

        $request = new Request();
        $response = $this->controller->obtenerPorId($request, ['id' => '999']);

        $this->assertSame(404, $response->getStatusCode());
        $content = json_decode((string) $response->getContent(), true);
        $this->assertSame('Paquete no encontrado.', $content['error']);
    }

    public function test_crear_retorna_201(): void
    {
        $this->paqueteService
            ->method('crear')
            ->willReturn(['id' => 1, 'nombre' => 'Paquete Nuevo', 'imagen_secundaria' => null]);

        $request = new Request(
            [],
            [],
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_AUTHORIZATION' => 'Bearer ' . $this->tokenValido,
            ],
            json_encode([
                'nombre' => 'Paquete Nuevo',
                'descripcion' => 'Descripción',
                'fecha_partida' => '2026-07-15',
                'fecha_vuelta' => '2026-07-22',
                'precio' => 1500.00,
                'disponible' => true,
                'hoteles_ids' => [1],
            ]),
        );

        $response = $this->controller->crear($request);

        $this->assertSame(201, $response->getStatusCode());
        $content = json_decode((string) $response->getContent(), true);
        $this->assertSame('Paquete Nuevo', $content['nombre']);
        $this->assertArrayHasKey('imagen_secundaria', $content);
    }

    public function test_crear_envia_usuario_y_datos_multipart(): void
    {
        $archivo = tempnam(sys_get_temp_dir(), 'paq');
        file_put_contents($archivo, 'abc');

        $this->paqueteService
            ->expects($this->once())
            ->method('crear')
            ->with($this->callback(static function (array $data): bool {
                self::assertSame('Paquete Multipart', $data['nombre']);
                self::assertSame(true, $data['disponible']);
                self::assertSame([1, 2], $data['hoteles_ids']);
                self::assertSame(1, $data['usuario_responsable_id']);
                self::assertArrayHasKey('imagen_principal', $data);
                self::assertStringStartsWith('data:', (string) $data['imagen_principal']);
                self::assertStringEndsWith(',YWJj', (string) $data['imagen_principal']);

                return true;
            }))
            ->willReturn(['id' => 1, 'nombre' => 'Paquete Multipart']);

        $request = new Request(
            [],
            [
                'nombre' => 'Paquete Multipart',
                'descripcion' => 'Descripcion',
                'fecha_partida' => '2026-07-15',
                'fecha_vuelta' => '2026-07-22',
                'precio' => '1500.00',
                'disponible' => 'true',
                'hoteles_ids' => '[1,2]',
            ],
            [],
            [],
            [
                'imagen_principal' => new UploadedFile($archivo, 'principal.jpg', 'image/jpeg', null, true),
            ],
            [
                'CONTENT_TYPE' => 'multipart/form-data',
                'HTTP_AUTHORIZATION' => 'Bearer ' . $this->tokenValido,
            ]
        );

        $response = $this->controller->crear($request);

        $this->assertSame(201, $response->getStatusCode());
    }

    public function test_crear_retorna_500_si_el_servicio_falla(): void
    {
        $this->paqueteService
            ->method('crear')
            ->willThrowException(new \Exception('Fallo al crear paquete.'));

        $request = new Request(
            [],
            [],
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_AUTHORIZATION' => 'Bearer ' . $this->tokenValido,
            ],
            json_encode([
                'nombre' => 'Paquete Nuevo',
                'descripcion' => 'Descripción',
                'fecha_partida' => '2026-07-15',
                'fecha_vuelta' => '2026-07-22',
                'precio' => 1500.00,
                'disponible' => true,
                'hoteles_ids' => [1],
            ])
        );

        $response = $this->controller->crear($request);

        $this->assertSame(500, $response->getStatusCode());
        $content = json_decode((string) $response->getContent(), true);
        $this->assertSame('Fallo al crear paquete.', $content['error']);
    }

    public function test_crear_con_datos_invalidos_retorna_400(): void
    {
        $request = new Request(
            [],
            [],
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_AUTHORIZATION' => 'Bearer ' . $this->tokenValido,
            ],
            'invalid json',
        );

        $response = $this->controller->crear($request);

        $this->assertSame(400, $response->getStatusCode());
    }

    public function test_crear_como_lector_retorna_403(): void
    {
        $request = new Request(
            [],
            [],
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_AUTHORIZATION' => 'Bearer ' . $this->tokenLector,
            ],
            json_encode([
                'nombre' => 'Paquete Nuevo',
                'descripcion' => 'Descripción',
                'fecha_partida' => '2026-07-15',
                'fecha_vuelta' => '2026-07-22',
                'precio' => 1500.00,
                'disponible' => true,
                'hoteles_ids' => [1],
            ]),
        );

        $response = $this->controller->crear($request);

        $this->assertSame(403, $response->getStatusCode());
        $content = json_decode((string) $response->getContent(), true);
        $this->assertSame('Los usuarios de tipo lector no pueden modificar paquetes.', $content['error']);
    }

    public function test_crear_sin_nombre_retorna_422(): void
    {
        $request = new Request(
            [],
            [],
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_AUTHORIZATION' => 'Bearer ' . $this->tokenValido,
            ],
            json_encode([
                'fecha_partida' => '2026-07-15',
                'precio' => 100,
                'hoteles_ids' => [1],
            ]),
        );

        $response = $this->controller->crear($request);

        $this->assertSame(422, $response->getStatusCode());
        $content = json_decode((string) $response->getContent(), true);
        $this->assertSame('El nombre es requerido.', $content['error']);
    }

    public function test_crear_con_precio_no_numerico_retorna_422(): void
    {
        $request = new Request(
            [],
            [],
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_AUTHORIZATION' => 'Bearer ' . $this->tokenValido,
            ],
            json_encode([
                'nombre' => 'Test',
                'fecha_partida' => '2026-07-15',
                'precio' => 'abc',
                'hoteles_ids' => [1],
            ]),
        );

        $response = $this->controller->crear($request);

        $this->assertSame(422, $response->getStatusCode());
    }

    public function test_crear_sin_hoteles_retorna_422(): void
    {
        $request = new Request(
            [],
            [],
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_AUTHORIZATION' => 'Bearer ' . $this->tokenValido,
            ],
            json_encode([
                'nombre' => 'Test',
                'fecha_partida' => '2026-07-15',
                'precio' => 100,
                'hoteles_ids' => [],
            ]),
        );

        $response = $this->controller->crear($request);

        $this->assertSame(422, $response->getStatusCode());
    }

    public function test_crear_sin_token_retorna_401(): void
    {
        $request = new Request(
            [],
            [],
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode([
                'nombre' => 'Test',
                'fecha_partida' => '2026-07-15',
                'precio' => 100,
                'hoteles_ids' => [1],
            ]),
        );

        $response = $this->controller->crear($request);

        $this->assertSame(401, $response->getStatusCode());
        $content = json_decode((string) $response->getContent(), true);
        $this->assertSame('No autorizado.', $content['error']);
    }

    public function test_actualizar_retorna_200(): void
    {
        $this->paqueteService
            ->method('actualizar')
            ->willReturn(['id' => 1, 'nombre' => 'Paquete Actualizado']);

        $request = new Request(
            [],
            [],
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_AUTHORIZATION' => 'Bearer ' . $this->tokenValido,
            ],
            json_encode([
                'nombre' => 'Paquete Actualizado',
                'fecha_partida' => '2026-08-01',
                'precio' => 2000.00,
                'hoteles_ids' => [1],
            ]),
        );

        $response = $this->controller->actualizar($request, ['id' => '1']);

        $this->assertSame(200, $response->getStatusCode());
        $content = json_decode((string) $response->getContent(), true);
        $this->assertSame('Paquete Actualizado', $content['nombre']);
    }

    public function test_actualizar_envia_usuario_id_y_datos_multipart(): void
    {
        $archivo = tempnam(sys_get_temp_dir(), 'paq');
        file_put_contents($archivo, 'abc');

        $this->paqueteService
            ->expects($this->once())
            ->method('obtenerPorId')
            ->with(8)
            ->willReturn(['imagen_principal' => '/antigua.jpg']);

        $this->paqueteService
            ->expects($this->once())
            ->method('actualizar')
            ->with($this->callback(static function (array $data): bool {
                self::assertSame(8, $data['id']);
                self::assertSame(1, $data['usuario_responsable_id']);
                self::assertSame([3], $data['hoteles_ids']);
                self::assertArrayHasKey('imagen_principal', $data);

                return true;
            }))
            ->willReturn(['id' => 8, 'nombre' => 'Paquete Actualizado']);

        $request = new Request(
            [],
            [
                'id' => '8',
                'nombre' => 'Paquete Actualizado',
                'fecha_partida' => '2026-08-01',
                'fecha_vuelta' => '2026-08-10',
                'precio' => '2000.00',
                'hoteles_ids' => '[3]',
            ],
            [],
            [],
            [
                'imagen_principal' => new UploadedFile($archivo, 'principal.jpg', 'image/jpeg', null, true),
            ],
            [
                'CONTENT_TYPE' => 'multipart/form-data',
                'HTTP_AUTHORIZATION' => 'Bearer ' . $this->tokenValido,
            ]
        );

        $response = $this->controller->actualizar($request, ['id' => '8']);

        $this->assertSame(200, $response->getStatusCode());
    }

    public function test_actualizar_retorna_500_si_el_servicio_falla(): void
    {
        $this->paqueteService
            ->method('actualizar')
            ->willThrowException(new \Exception('Fallo al actualizar paquete.'));

        $request = new Request(
            [],
            [],
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_AUTHORIZATION' => 'Bearer ' . $this->tokenValido,
            ],
            json_encode([
                'nombre' => 'Paquete Actualizado',
                'fecha_partida' => '2026-08-01',
                'precio' => 2000.00,
                'hoteles_ids' => [1],
            ])
        );

        $response = $this->controller->actualizar($request, ['id' => '1']);

        $this->assertSame(500, $response->getStatusCode());
        $content = json_decode((string) $response->getContent(), true);
        $this->assertSame('Fallo al actualizar paquete.', $content['error']);
    }

    public function test_actualizar_como_lector_retorna_403(): void
    {
        $request = new Request(
            [],
            [],
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_AUTHORIZATION' => 'Bearer ' . $this->tokenLector,
            ],
            json_encode([
                'nombre' => 'Paquete Actualizado',
                'fecha_partida' => '2026-08-01',
                'precio' => 2000.00,
                'hoteles_ids' => [1],
            ]),
        );

        $response = $this->controller->actualizar($request, ['id' => '1']);

        $this->assertSame(403, $response->getStatusCode());
        $content = json_decode((string) $response->getContent(), true);
        $this->assertSame('Los usuarios de tipo lector no pueden modificar paquetes.', $content['error']);
    }

    public function test_actualizar_paquete_inexistente_retorna_404(): void
    {
        $this->paqueteService
            ->method('actualizar')
            ->willThrowException(new \RuntimeException('Paquete no encontrado.'));

        $request = new Request(
            [],
            [],
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_AUTHORIZATION' => 'Bearer ' . $this->tokenValido,
            ],
            json_encode([
                'nombre' => 'Test',
                'fecha_partida' => '2026-08-01',
                'precio' => 100,
                'hoteles_ids' => [1],
            ]),
        );

        $response = $this->controller->actualizar($request, ['id' => '999']);

        $this->assertSame(404, $response->getStatusCode());
        $content = json_decode((string) $response->getContent(), true);
        $this->assertSame('Paquete no encontrado.', $content['error']);
    }

    public function test_actualizar_con_datos_invalidos_retorna_400(): void
    {
        $request = new Request(
            [],
            [],
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_AUTHORIZATION' => 'Bearer ' . $this->tokenValido,
            ],
            'invalid',
        );

        $response = $this->controller->actualizar($request, ['id' => '1']);

        $this->assertSame(400, $response->getStatusCode());
    }

    public function test_rutas_definen_endpoints_de_paquetes(): void
    {
        $routes = PaqueteController::rutas();

        $this->assertSame('/api/paquetes', $routes->get('paquetes.listar')->getPath());
        $this->assertSame(['GET'], $routes->get('paquetes.obtener')->getMethods());
        $this->assertSame(['POST'], $routes->get('paquetes.crear')->getMethods());
        $this->assertSame(['PUT', 'POST'], $routes->get('paquetes.actualizar')->getMethods());
    }

}
