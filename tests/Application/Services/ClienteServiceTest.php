<?php

declare(strict_types=1);

namespace TiendaTurismo\GestionDatos\Tests\Application\Services;

use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use TiendaTurismo\GestionDatos\Application\Services\ClienteService;
use TiendaTurismo\GestionDatos\Domain\Models\Cliente;
use TiendaTurismo\GestionDatos\Domain\Repositories\ClienteRepositoryInterface;

final class ClienteServiceTest extends TestCase
{
    /** @var ClienteRepositoryInterface&MockObject */
    private ClienteRepositoryInterface $clienteRepository;

    private ClienteService $service;

    protected function setUp(): void
    {
        $this->clienteRepository = $this->createMock(ClienteRepositoryInterface::class);
        $this->service = new ClienteService($this->clienteRepository);
    }

    public function test_crear_retorna_cliente_serializado_y_normaliza_datos(): void
    {
        $this->clienteRepository
            ->expects($this->once())
            ->method('findByEmail')
            ->with('juan@example.com')
            ->willReturn(null);

        $this->clienteRepository
            ->expects($this->once())
            ->method('findByDni')
            ->with('12345678')
            ->willReturn(null);

        $this->clienteRepository
            ->expects($this->once())
            ->method('save')
            ->with($this->callback(function (Cliente $cliente): bool {
                $this->assertSame('Juan', $cliente->nombre());
                $this->assertSame('Perez', $cliente->apellido());
                $this->assertSame('juan@example.com', $cliente->email());
                $this->assertSame('12345678', $cliente->dni());

                return true;
            }));

        $cliente = $this->service->crear([
            'nombre' => 'Juan',
            'apellido' => 'Perez',
            'email' => ' Juan@Example.com ',
            'telefono' => '123456789',
            'dni' => '123.456-78',
            'ubicacion' => 'Buenos Aires',
        ]);

        $this->assertSame('Juan', $cliente['nombre']);
        $this->assertSame('juan@example.com', $cliente['email']);
        $this->assertSame('12345678', $cliente['dni']);
    }

    public function test_obtenerPorId_retorna_cliente_serializado(): void
    {
        $this->clienteRepository
            ->expects($this->once())
            ->method('findById')
            ->with(1)
            ->willReturn($this->crearCliente(1, 'Juan'));

        $cliente = $this->service->obtenerPorId(1);

        $this->assertNotNull($cliente);
        $this->assertSame('Juan', $cliente['nombre']);
    }

    public function test_obtenerPorId_retorna_null_si_no_existe(): void
    {
        $this->clienteRepository
            ->expects($this->once())
            ->method('findById')
            ->with(999)
            ->willReturn(null);

        $this->assertNull($this->service->obtenerPorId(999));
    }

    public function test_actualizar_retorna_cliente_actualizado(): void
    {
        $cliente = $this->crearCliente(1, 'Juan');

        $this->clienteRepository
            ->expects($this->once())
            ->method('findById')
            ->with(1)
            ->willReturn($cliente);

        $this->clienteRepository
            ->expects($this->once())
            ->method('findByEmail')
            ->with('ana@example.com')
            ->willReturn(null);

        $this->clienteRepository
            ->expects($this->once())
            ->method('findByDni')
            ->with('99988877')
            ->willReturn(null);

        $this->clienteRepository
            ->expects($this->once())
            ->method('update')
            ->with($this->callback(function (Cliente $actualizado): bool {
                $this->assertSame('Ana', $actualizado->nombre());
                $this->assertSame('López', $actualizado->apellido());
                $this->assertSame('ana@example.com', $actualizado->email());

                return true;
            }));

        $actualizado = $this->service->actualizar([
            'id' => 1,
            'nombre' => 'Ana',
            'apellido' => 'López',
            'email' => 'Ana@Example.com',
            'telefono' => '999',
            'dni' => '999-888-77',
            'ubicacion' => 'Córdoba',
        ]);

        $this->assertSame('Ana', $actualizado['nombre']);
        $this->assertSame('ana@example.com', $actualizado['email']);
        $this->assertSame('99988877', $actualizado['dni']);
    }

    public function test_listar_retorna_lista_serializada(): void
    {
        $this->clienteRepository
            ->expects($this->once())
            ->method('findAll')
            ->willReturn([
                $this->crearCliente(1, 'Juan'),
                $this->crearCliente(2, 'Ana'),
            ]);

        $clientes = $this->service->listar();

        $this->assertCount(2, $clientes);
        $this->assertSame('Juan', $clientes[0]['nombre']);
        $this->assertSame('Ana', $clientes[1]['nombre']);
    }

    private function crearCliente(int $id, string $nombre): Cliente
    {
        return new Cliente(
            $nombre,
            'Apellido',
            strtolower($nombre) . '@example.com',
            '123456789',
            '12345678',
            'Buenos Aires',
            $id,
            new \DateTimeImmutable('2026-03-01 10:00:00'),
            new \DateTimeImmutable('2026-03-02 11:00:00'),
        );
    }
}
