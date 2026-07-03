<?php

declare(strict_types=1);

namespace TiendaTurismo\GestionDatos\Tests\Application\Services;

use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use TiendaTurismo\GestionDatos\Application\Services\PaqueteService;
use TiendaTurismo\GestionDatos\Domain\Models\Destino;
use TiendaTurismo\GestionDatos\Domain\Models\Hotel;
use TiendaTurismo\GestionDatos\Domain\Models\Paquete;
use TiendaTurismo\GestionDatos\Domain\Models\Usuario;
use TiendaTurismo\GestionDatos\Domain\Repositories\HotelRepositoryInterface;
use TiendaTurismo\GestionDatos\Domain\Repositories\PaqueteRepositoryInterface;
use TiendaTurismo\GestionDatos\Domain\Repositories\UsuarioRepositoryInterface;

final class PaqueteServiceTest extends TestCase
{
    /** @var PaqueteRepositoryInterface&MockObject */
    private PaqueteRepositoryInterface $paqueteRepository;

    /** @var HotelRepositoryInterface&MockObject */
    private HotelRepositoryInterface $hotelRepository;

    /** @var UsuarioRepositoryInterface&MockObject */
    private UsuarioRepositoryInterface $usuarioRepository;

    private PaqueteService $service;

    protected function setUp(): void
    {
        $this->paqueteRepository = $this->createMock(PaqueteRepositoryInterface::class);
        $this->hotelRepository = $this->createMock(HotelRepositoryInterface::class);
        $this->usuarioRepository = $this->createMock(UsuarioRepositoryInterface::class);
        $this->service = new PaqueteService($this->paqueteRepository, $this->hotelRepository, $this->usuarioRepository);
    }

    public function test_crear_retorna_paquete_serializado(): void
    {
        $this->configurarUsuarioYHoteles();

        $this->paqueteRepository
            ->expects($this->once())
            ->method('save')
            ->with($this->callback(function (Paquete $paquete): bool {
                $this->assertSame('Paquete Gold', $paquete->nombre());
                $this->assertSame('Un paquete completo', $paquete->descripcion());
                $this->assertCount(2, $paquete->hoteles());

                return true;
            }));

        $paquete = $this->service->crear([
            'nombre' => 'Paquete Gold',
            'descripcion' => 'Un paquete completo',
            'fecha_partida' => '2026-07-15',
            'fecha_vuelta' => '2026-07-20',
            'precio' => '1500.00',
            'disponible' => true,
            'usuario_responsable_id' => 5,
            'hoteles_ids' => [1, 2],
            'desayuno' => true,
            'all_inclusive' => false,
            'pileta' => true,
            'imagen_principal' => 'img-principal',
            'imagen_secundaria' => 'img-secundaria',
        ]);

        $this->assertSame('Paquete Gold', $paquete['nombre']);
        $this->assertSame('Un paquete completo', $paquete['descripcion']);
        $this->assertSame('2026-07-15', $paquete['fecha_partida']);
        $this->assertSame(2, count($paquete['hoteles']));
        $this->assertSame('Hotel Uno', $paquete['hoteles'][0]['nombre']);
    }

    public function test_crear_sin_descripcion_ni_fecha_vuelta_retorna_paquete(): void
    {
        $this->configurarUsuarioYHoteles();

        $this->paqueteRepository
            ->expects($this->once())
            ->method('save')
            ->with($this->isInstanceOf(Paquete::class));

        $paquete = $this->service->crear([
            'nombre' => 'Paquete Base',
            'fecha_partida' => '2026-07-15',
            'precio' => 1500.00,
            'disponible' => true,
            'usuario_responsable_id' => 5,
            'hoteles_ids' => [1],
        ]);

        $this->assertSame('Paquete Base', $paquete['nombre']);
        $this->assertNull($paquete['descripcion']);
        $this->assertNull($paquete['fecha_vuelta']);
    }

    public function test_crear_con_hoteles_ids_no_array_lanza_excepcion(): void
    {
        $this->usuarioRepository
            ->method('findById')
            ->willReturn($this->crearUsuario(5));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Debe seleccionar al menos un hotel.');

        $this->service->crear([
            'nombre' => 'Paquete Base',
            'fecha_partida' => '2026-07-15',
            'precio' => 1500.00,
            'disponible' => true,
            'usuario_responsable_id' => 5,
            'hoteles_ids' => '1,2',
        ]);
    }

    public function test_obtenerPorId_retorna_paquete_serializado(): void
    {
        $this->paqueteRepository
            ->expects($this->once())
            ->method('findById')
            ->with(1)
            ->willReturn($this->crearPaquete(1));

        $paquete = $this->service->obtenerPorId(1);

        $this->assertNotNull($paquete);
        $this->assertSame('Paquete Gold', $paquete['nombre']);
    }

    public function test_obtenerPorId_retorna_null_si_no_existe(): void
    {
        $this->paqueteRepository
            ->expects($this->once())
            ->method('findById')
            ->with(999)
            ->willReturn(null);

        $this->assertNull($this->service->obtenerPorId(999));
    }

    public function test_actualizar_retorna_paquete_actualizado(): void
    {
        $this->configurarUsuarioYHoteles();
        $this->paqueteRepository
            ->expects($this->once())
            ->method('findById')
            ->with(1)
            ->willReturn($this->crearPaquete(1));

        $this->paqueteRepository
            ->expects($this->once())
            ->method('update')
            ->with($this->callback(function (Paquete $paquete): bool {
                $this->assertSame('Paquete Renovado', $paquete->nombre());
                $this->assertSame('Actualizado', $paquete->descripcion());
                $this->assertSame('1600.00', $paquete->precio());

                return true;
            }));

        $paquete = $this->service->actualizar([
            'id' => 1,
            'nombre' => 'Paquete Renovado',
            'descripcion' => 'Actualizado',
            'fecha_partida' => '2026-08-01',
            'fecha_vuelta' => '2026-08-10',
            'precio' => '1600.00',
            'disponible' => false,
            'usuario_responsable_id' => 5,
            'hoteles_ids' => [1, 2],
            'desayuno' => false,
            'all_inclusive' => true,
            'pileta' => false,
            'imagen_principal' => 'imagen-nueva',
            'imagen_secundaria' => 'imagen-secundaria',
        ]);

        $this->assertSame('Paquete Renovado', $paquete['nombre']);
        $this->assertSame('1600.00', $paquete['precio']);
        $this->assertSame(2, count($paquete['hoteles']));
    }

    public function test_actualizar_sin_descripcion_ni_fecha_vuelta_retorna_paquete(): void
    {
        $this->configurarUsuarioYHoteles();
        $this->paqueteRepository
            ->method('findById')
            ->willReturn($this->crearPaquete(1));

        $this->paqueteRepository
            ->expects($this->once())
            ->method('update')
            ->with($this->isInstanceOf(Paquete::class));

        $paquete = $this->service->actualizar([
            'id' => 1,
            'nombre' => 'Paquete Renovado',
            'fecha_partida' => '2026-08-01',
            'precio' => '1600.00',
            'disponible' => true,
            'usuario_responsable_id' => 5,
            'hoteles_ids' => [1],
        ]);

        $this->assertSame('Paquete Renovado', $paquete['nombre']);
        $this->assertNull($paquete['descripcion']);
    }

    public function test_listar_retorna_lista_serializada(): void
    {
        $this->paqueteRepository
            ->expects($this->once())
            ->method('findAll')
            ->with(['nombre' => 'Paquete'])
            ->willReturn([
                $this->crearPaquete(1),
                $this->crearPaquete(2, 'Paquete Silver'),
            ]);

        $paquetes = $this->service->listar(['nombre' => 'Paquete']);

        $this->assertCount(2, $paquetes);
        $this->assertSame('Paquete Gold', $paquetes[0]['nombre']);
        $this->assertSame('Paquete Silver', $paquetes[1]['nombre']);
    }

    private function configurarUsuarioYHoteles(): void
    {
        $this->usuarioRepository
            ->method('findById')
            ->with(5)
            ->willReturn($this->crearUsuario(5));

        $this->hotelRepository
            ->method('findById')
            ->willReturnCallback(static function (int $id): ?Hotel {
                return match ($id) {
                    1 => new Hotel(
                        'Hotel Uno',
                        'Av. Hotel 1',
                        'Descripcion hotel uno',
                        new Destino('Buenos Aires', 'Buenos Aires', 'Argentina', 1),
                        1,
                    ),
                    2 => new Hotel(
                        'Hotel Dos',
                        'Av. Hotel 2',
                        'Descripcion hotel dos',
                        new Destino('Mendoza', 'Mendoza', 'Argentina', 2),
                        2,
                    ),
                    default => null,
                };
            });
    }

    private function crearUsuario(int $id): Usuario
    {
        return new Usuario('Juan', 'Responsable', 'juan@example.com', 'secret123', 'vendedor', $id);
    }

    private function crearPaquete(int $id, string $nombre = 'Paquete Gold'): Paquete
    {
        $usuario = $this->crearUsuario(5);
        $paquete = new Paquete(
            $nombre,
            'Paquete base',
            new \DateTimeImmutable('2026-07-01'),
            new \DateTimeImmutable('2026-07-10'),
            '1500.00',
            true,
            $usuario,
            true,
            false,
            true,
            'principal',
            'secundaria',
            $id,
        );

        $paquete->syncHoteles([
            new Hotel('Hotel Uno', 'Av. Hotel 1', 'Descripcion hotel uno', new Destino('Buenos Aires', 'Buenos Aires', 'Argentina', 1), 1),
            new Hotel('Hotel Dos', 'Av. Hotel 2', 'Descripcion hotel dos', new Destino('Mendoza', 'Mendoza', 'Argentina', 2), 2),
        ]);

        return $paquete;
    }
}
