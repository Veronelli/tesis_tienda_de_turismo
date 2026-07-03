<?php

declare(strict_types=1);

namespace TiendaTurismo\GestionDatos\Tests\Application\Services;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\MockObject\MockObject;
use TiendaTurismo\GestionDatos\Application\Services\HotelService;
use TiendaTurismo\GestionDatos\Domain\Models\Destino;
use TiendaTurismo\GestionDatos\Domain\Models\Hotel;
use TiendaTurismo\GestionDatos\Domain\Repositories\DestinoRepositoryInterface;
use TiendaTurismo\GestionDatos\Domain\Repositories\HotelRepositoryInterface;

final class HotelServiceTest extends TestCase
{
    /** @var HotelRepositoryInterface&MockObject */
    private HotelRepositoryInterface $hotelRepository;

    /** @var DestinoRepositoryInterface&MockObject */
    private DestinoRepositoryInterface $destinoRepository;

    private HotelService $service;

    protected function setUp(): void
    {
        $this->hotelRepository = $this->createMock(HotelRepositoryInterface::class);
        $this->destinoRepository = $this->createMock(DestinoRepositoryInterface::class);
        $this->service = new HotelService($this->hotelRepository, $this->destinoRepository);
    }

    public function test_crear_retorna_hotel_serializado(): void
    {
        $destino = $this->crearDestino(2, 'Madrid');

        $this->destinoRepository
            ->expects($this->once())
            ->method('findById')
            ->with(2)
            ->willReturn($destino);

        $this->hotelRepository
            ->expects($this->once())
            ->method('save')
            ->with($this->callback(function (Hotel $hotel): bool {
                $this->assertSame('Hotel Central', $hotel->nombre());
                $this->assertSame('Av. Central 123', $hotel->ubicacion());
                $this->assertSame('Cerca del centro', $hotel->descripcion());
                $this->assertSame(2, $hotel->destino()->id());

                return true;
            }));

        $hotel = $this->service->crear([
            'nombre' => 'Hotel Central',
            'ubicacion' => 'Av. Central 123',
            'descripcion' => 'Cerca del centro',
            'destino_id' => 2,
        ]);

        $this->assertSame('Hotel Central', $hotel['nombre']);
        $this->assertSame('Cerca del centro', $hotel['descripcion']);
        $this->assertSame(2, $hotel['destino_id']);
        $this->assertSame('Madrid', $hotel['destino']['ciudad']);
        $this->assertArrayHasKey('fecha_creacion', $hotel);
        $this->assertArrayHasKey('fecha_actualizacion', $hotel);
    }

    public function test_crear_sin_descripcion_lanza_excepcion(): void
    {
        $this->destinoRepository
            ->method('findById')
            ->willReturn($this->crearDestino(2, 'Madrid'));

        $this->expectException(\InvalidArgumentException::class);

        $this->service->crear([
            'nombre' => 'Hotel Central',
            'ubicacion' => 'Av. Central 123',
            'destino_id' => 2,
        ]);
    }

    public function test_obtenerPorId_retorna_hotel_serializado(): void
    {
        $this->hotelRepository
            ->expects($this->once())
            ->method('findById')
            ->with(1)
            ->willReturn($this->crearHotel(1, $this->crearDestino(2, 'Madrid')));

        $hotel = $this->service->obtenerPorId(1);

        $this->assertNotNull($hotel);
        $this->assertSame('Hotel Central', $hotel['nombre']);
        $this->assertSame(2, $hotel['destino_id']);
    }

    public function test_obtenerPorId_retorna_null_si_no_existe(): void
    {
        $this->hotelRepository
            ->expects($this->once())
            ->method('findById')
            ->with(999)
            ->willReturn(null);

        $this->assertNull($this->service->obtenerPorId(999));
    }

    public function test_actualizar_retorna_hotel_actualizado(): void
    {
        $hotel = $this->crearHotel(1, $this->crearDestino(2, 'Madrid'));
        $destino = $this->crearDestino(3, 'Barcelona');

        $this->hotelRepository
            ->expects($this->once())
            ->method('findById')
            ->with(1)
            ->willReturn($hotel);

        $this->destinoRepository
            ->expects($this->once())
            ->method('findById')
            ->with(3)
            ->willReturn($destino);

        $this->hotelRepository
            ->expects($this->once())
            ->method('update')
            ->with($this->callback(function (Hotel $actualizado): bool {
                $this->assertSame('Hotel Renovado', $actualizado->nombre());
                $this->assertSame('Av. Nueva 456', $actualizado->ubicacion());
                $this->assertSame('Vista al mar', $actualizado->descripcion());
                $this->assertSame(3, $actualizado->destino()->id());

                return true;
            }));

        $actualizado = $this->service->actualizar([
            'id' => 1,
            'nombre' => 'Hotel Renovado',
            'ubicacion' => 'Av. Nueva 456',
            'descripcion' => 'Vista al mar',
            'destino_id' => 3,
        ]);

        $this->assertSame('Hotel Renovado', $actualizado['nombre']);
        $this->assertSame('Barcelona', $actualizado['destino']['ciudad']);
    }

    public function test_actualizar_sin_descripcion_lanza_excepcion(): void
    {
        $this->hotelRepository
            ->method('findById')
            ->willReturn($this->crearHotel(1, $this->crearDestino(2, 'Madrid')));

        $this->destinoRepository
            ->method('findById')
            ->willReturn($this->crearDestino(3, 'Barcelona'));

        $this->expectException(\InvalidArgumentException::class);

        $this->service->actualizar([
            'id' => 1,
            'nombre' => 'Hotel Renovado',
            'ubicacion' => 'Av. Nueva 456',
            'destino_id' => 3,
        ]);
    }

    public function test_listar_retorna_lista_serializada(): void
    {
        $this->hotelRepository
            ->expects($this->once())
            ->method('findAll')
            ->willReturn([
                $this->crearHotel(1, $this->crearDestino(2, 'Madrid')),
                $this->crearHotel(2, $this->crearDestino(3, 'Barcelona'), 'Hotel Playa'),
            ]);

        $hoteles = $this->service->listar();

        $this->assertCount(2, $hoteles);
        $this->assertSame('Hotel Central', $hoteles[0]['nombre']);
        $this->assertSame('Hotel Playa', $hoteles[1]['nombre']);
    }

    private function crearDestino(int $id, string $ciudad): Destino
    {
        return new Destino(
            $ciudad,
            'Provincia',
            'Argentina',
            $id,
            new \DateTimeImmutable('2026-01-01 10:00:00'),
            new \DateTimeImmutable('2026-01-02 11:00:00'),
        );
    }

    private function crearHotel(int $id, Destino $destino, string $nombre = 'Hotel Central'): Hotel
    {
        return new Hotel(
            $nombre,
            'Av. Central 123',
            'Cerca del centro',
            $destino,
            $id,
            new \DateTimeImmutable('2026-01-03 12:00:00'),
            new \DateTimeImmutable('2026-01-04 13:00:00'),
        );
    }
}
