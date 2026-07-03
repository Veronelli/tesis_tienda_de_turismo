<?php

declare(strict_types=1);

namespace TiendaTurismo\GestionDatos\Tests\Application\Services;

use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use TiendaTurismo\GestionDatos\Application\Services\DestinoService;
use TiendaTurismo\GestionDatos\Domain\Models\Destino;
use TiendaTurismo\GestionDatos\Domain\Repositories\DestinoRepositoryInterface;

final class DestinoServiceTest extends TestCase
{
    /** @var DestinoRepositoryInterface&MockObject */
    private DestinoRepositoryInterface $destinoRepository;

    private DestinoService $service;

    protected function setUp(): void
    {
        $this->destinoRepository = $this->createMock(DestinoRepositoryInterface::class);
        $this->service = new DestinoService($this->destinoRepository);
    }

    public function test_crear_retorna_destino_serializado_con_estado_provincia_alternativo(): void
    {
        $this->destinoRepository
            ->expects($this->once())
            ->method('save')
            ->with($this->callback(function (Destino $destino): bool {
                $this->assertSame('Córdoba', $destino->ciudad());
                $this->assertSame('Córdoba', $destino->estadoProvincia());
                $this->assertSame('Argentina', $destino->pais());

                return true;
            }));

        $destino = $this->service->crear([
            'ciudad' => 'Córdoba',
            'estadoProvincia' => 'Córdoba',
            'pais' => 'Argentina',
        ]);

        $this->assertSame('Córdoba', $destino['ciudad']);
        $this->assertSame('Córdoba', $destino['estado_provincia']);
        $this->assertSame('Argentina', $destino['pais']);
    }

    public function test_obtenerPorId_retorna_destino_serializado(): void
    {
        $this->destinoRepository
            ->expects($this->once())
            ->method('findById')
            ->with(1)
            ->willReturn($this->crearDestino(1, 'Buenos Aires'));

        $destino = $this->service->obtenerPorId(1);

        $this->assertNotNull($destino);
        $this->assertSame('Buenos Aires', $destino['ciudad']);
        $this->assertSame('Buenos Aires', $destino['estado_provincia']);
    }

    public function test_obtenerPorId_retorna_null_si_no_existe(): void
    {
        $this->destinoRepository
            ->expects($this->once())
            ->method('findById')
            ->with(99)
            ->willReturn(null);

        $this->assertNull($this->service->obtenerPorId(99));
    }

    public function test_actualizar_retorna_destino_actualizado(): void
    {
        $destino = $this->crearDestino(1, 'Buenos Aires');

        $this->destinoRepository
            ->expects($this->once())
            ->method('findById')
            ->with(1)
            ->willReturn($destino);

        $this->destinoRepository
            ->expects($this->once())
            ->method('update')
            ->with($this->callback(function (Destino $actualizado): bool {
                $this->assertSame('Mendoza', $actualizado->ciudad());
                $this->assertSame('Mendoza', $actualizado->estadoProvincia());
                $this->assertSame('Argentina', $actualizado->pais());

                return true;
            }));

        $actualizado = $this->service->actualizar([
            'id' => 1,
            'ciudad' => 'Mendoza',
            'estadoProvincia' => 'Mendoza',
            'pais' => 'Argentina',
        ]);

        $this->assertSame('Mendoza', $actualizado['ciudad']);
        $this->assertSame('Mendoza', $actualizado['estado_provincia']);
    }

    public function test_listar_retorna_lista_serializada(): void
    {
        $this->destinoRepository
            ->expects($this->once())
            ->method('findAll')
            ->willReturn([
                $this->crearDestino(1, 'Buenos Aires'),
                $this->crearDestino(2, 'Mendoza'),
            ]);

        $destinos = $this->service->listar();

        $this->assertCount(2, $destinos);
        $this->assertSame('Buenos Aires', $destinos[0]['ciudad']);
        $this->assertSame('Mendoza', $destinos[1]['ciudad']);
    }

    private function crearDestino(int $id, string $ciudad): Destino
    {
        return new Destino(
            $ciudad,
            $ciudad,
            'Argentina',
            $id,
            new \DateTimeImmutable('2026-02-01 10:00:00'),
            new \DateTimeImmutable('2026-02-02 11:00:00'),
        );
    }
}
