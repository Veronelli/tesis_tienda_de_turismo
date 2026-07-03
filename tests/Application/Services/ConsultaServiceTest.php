<?php

declare(strict_types=1);

namespace TiendaTurismo\GestionDatos\Tests\Application\Services;

use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use TiendaTurismo\GestionDatos\Application\AI\Contracts\GenerativeTextProviderInterface;
use TiendaTurismo\GestionDatos\Application\AI\Contracts\PromptBuilderInterface;
use TiendaTurismo\GestionDatos\Application\AI\Contracts\ResponseValidatorInterface;
use TiendaTurismo\GestionDatos\Application\AI\DTO\AiPrompt;
use TiendaTurismo\GestionDatos\Application\AI\DTO\AiResponse;
use TiendaTurismo\GestionDatos\Application\Services\ConsultaService;
use TiendaTurismo\GestionDatos\Application\UseCases\AI\EnviarProspectoUseCase;
use TiendaTurismo\GestionDatos\Domain\Models\Cliente;
use TiendaTurismo\GestionDatos\Domain\Models\Consulta;
use TiendaTurismo\GestionDatos\Domain\Models\Destino;
use TiendaTurismo\GestionDatos\Domain\Models\Hotel;
use TiendaTurismo\GestionDatos\Domain\Models\Paquete;
use TiendaTurismo\GestionDatos\Domain\Models\Usuario;
use TiendaTurismo\GestionDatos\Domain\Repositories\ClienteRepositoryInterface;
use TiendaTurismo\GestionDatos\Domain\Repositories\ConsultaRepositoryInterface;
use TiendaTurismo\GestionDatos\Domain\Repositories\PaqueteRepositoryInterface;
use TiendaTurismo\GestionDatos\Domain\Repositories\UsuarioRepositoryInterface;

final class ConsultaServiceTest extends TestCase
{
    /** @var ConsultaRepositoryInterface&MockObject */
    private ConsultaRepositoryInterface $consultaRepository;

    /** @var ClienteRepositoryInterface&MockObject */
    private ClienteRepositoryInterface $clienteRepository;

    /** @var PaqueteRepositoryInterface&MockObject */
    private PaqueteRepositoryInterface $paqueteRepository;

    /** @var UsuarioRepositoryInterface&MockObject */
    private UsuarioRepositoryInterface $usuarioRepository;

    private PromptBuilderInterface $promptBuilder;

    /** @var GenerativeTextProviderInterface&MockObject */
    private GenerativeTextProviderInterface $provider;

    /** @var ResponseValidatorInterface&MockObject */
    private ResponseValidatorInterface $validator;

    private ConsultaService $service;

    protected function setUp(): void
    {
        $this->consultaRepository = $this->createMock(ConsultaRepositoryInterface::class);
        $this->clienteRepository = $this->createMock(ClienteRepositoryInterface::class);
        $this->paqueteRepository = $this->createMock(PaqueteRepositoryInterface::class);
        $this->usuarioRepository = $this->createMock(UsuarioRepositoryInterface::class);
        $this->promptBuilder = $this->createMock(PromptBuilderInterface::class);
        $this->provider = $this->createMock(GenerativeTextProviderInterface::class);
        $this->validator = $this->createMock(ResponseValidatorInterface::class);

        $enviarProspecto = new EnviarProspectoUseCase(
            $this->promptBuilder,
            $this->provider,
            $this->validator,
        );

        $this->service = new ConsultaService(
            $this->consultaRepository,
            $this->clienteRepository,
            $this->paqueteRepository,
            $this->usuarioRepository,
            $enviarProspecto,
        );
    }

    public function test_crear_con_cliente_existente_retorna_consulta_serializada(): void
    {
        $cliente = $this->crearCliente(1, 'Juan');
        $paquete = $this->crearPaquete(10);

        $this->paqueteRepository
            ->expects($this->once())
            ->method('findById')
            ->with(10)
            ->willReturn($paquete);

        $this->clienteRepository
            ->expects($this->once())
            ->method('findById')
            ->with(1)
            ->willReturn($cliente);

        $this->promptBuilder
            ->expects($this->once())
            ->method('build')
            ->with(
                'Quiero información',
                $this->callback(static function (string $context): bool {
                    return str_contains($context, 'Nombre: Paquete Gold')
                        && str_contains($context, 'Hotel Uno')
                        && str_contains($context, 'Buenos Aires, Buenos Aires, Argentina');
                }),
            )
            ->willReturn(new AiPrompt('instr', 'Quiero información'));

        $this->provider
            ->expects($this->once())
            ->method('generate')
            ->with($this->isInstanceOf(AiPrompt::class))
            ->willReturn(new AiResponse('{"calificacion":"Caliente"}', 'mock', 'model'));

        $this->validator
            ->expects($this->once())
            ->method('validate')
            ->with('{"calificacion":"Caliente"}')
            ->willReturn(['calificacion' => 'Caliente']);

        $this->consultaRepository
            ->expects($this->once())
            ->method('save')
            ->with($this->callback(function (Consulta $consulta): bool {
                $this->assertSame('Quiero información', $consulta->mensaje());
                $this->assertSame('Caliente', $consulta->calificacion());
                $this->assertSame(1, $consulta->cliente()->id());

                return true;
            }));

        $consulta = $this->service->crear([
            'paquete_id' => 10,
            'mensaje' => 'Quiero información',
            'cliente_id' => 1,
        ]);

        $this->assertSame('Quiero información', $consulta['mensaje']);
        $this->assertSame('Caliente', $consulta['calificacion']);
        $this->assertSame('Juan', $consulta['cliente']['nombre']);
        $this->assertSame('Paquete Gold', $consulta['paquete']['nombre']);
    }

    public function test_crear_sin_cliente_id_crea_cliente_nuevo_y_retorna_consulta(): void
    {
        $paquete = $this->crearPaquete(10);

        $this->paqueteRepository
            ->expects($this->once())
            ->method('findById')
            ->with(10)
            ->willReturn($paquete);

        $this->clienteRepository
            ->expects($this->once())
            ->method('findByEmail')
            ->with('ana@example.com')
            ->willReturn(null);

        $this->clienteRepository
            ->expects($this->once())
            ->method('findByDni')
            ->with('98765432')
            ->willReturn(null);

        $this->clienteRepository
            ->expects($this->once())
            ->method('save')
            ->with($this->callback(function (Cliente $cliente): bool {
                $this->assertSame('Ana', $cliente->nombre());
                $this->assertSame('ana@example.com', $cliente->email());
                $this->assertSame('98765432', $cliente->dni());

                return true;
            }));

        $this->promptBuilder
            ->expects($this->once())
            ->method('build')
            ->willReturn(new AiPrompt('instr', 'Hola'));

        $this->provider
            ->expects($this->once())
            ->method('generate')
            ->willReturn(new AiResponse('{"calificacion":"Frio"}', 'mock', 'model'));

        $this->validator
            ->expects($this->once())
            ->method('validate')
            ->willReturn(['calificacion' => 'Frio']);

        $this->consultaRepository
            ->expects($this->once())
            ->method('save')
            ->with($this->callback(function (Consulta $consulta): bool {
                $this->assertSame('Frio', $consulta->calificacion());

                return true;
            }));

        $consulta = $this->service->crear([
            'paquete_id' => 10,
            'mensaje' => 'Hola',
            'nombre' => 'Ana',
            'apellido' => 'López',
            'email' => ' Ana@Example.com ',
            'telefono' => '555',
            'dni' => '98-765-432',
            'ubicacion' => 'Córdoba',
        ]);

        $this->assertSame('Frio', $consulta['calificacion']);
        $this->assertSame('Ana', $consulta['cliente']['nombre']);
        $this->assertSame('ana@example.com', $consulta['cliente']['email']);
    }

    public function test_obtenerPorId_retorna_consulta_serializada(): void
    {
        $this->consultaRepository
            ->expects($this->once())
            ->method('findById')
            ->with(1)
            ->willReturn($this->crearConsulta(1));

        $consulta = $this->service->obtenerPorId(1);

        $this->assertNotNull($consulta);
        $this->assertSame('pendiente', $consulta['estado']);
    }

    public function test_obtenerPorId_retorna_null_si_no_existe(): void
    {
        $this->consultaRepository
            ->expects($this->once())
            ->method('findById')
            ->with(99)
            ->willReturn(null);

        $this->assertNull($this->service->obtenerPorId(99));
    }

    public function test_actualizar_retorna_consulta_actualizada_con_ids(): void
    {
        $consulta = $this->crearConsulta(1);
        $cliente = $this->crearCliente(2, 'Ana');
        $paquete = $this->crearPaquete(20, 'Paquete Silver');
        $usuario = $this->crearUsuario(5, 'Juan');

        $this->consultaRepository
            ->expects($this->once())
            ->method('findById')
            ->with(1)
            ->willReturn($consulta);

        $this->clienteRepository
            ->expects($this->once())
            ->method('findById')
            ->with(2)
            ->willReturn($cliente);

        $this->paqueteRepository
            ->expects($this->once())
            ->method('findById')
            ->with(20)
            ->willReturn($paquete);

        $this->usuarioRepository
            ->expects($this->once())
            ->method('findById')
            ->with(5)
            ->willReturn($usuario);

        $this->consultaRepository
            ->expects($this->once())
            ->method('update')
            ->with($this->callback(function (Consulta $actualizada): bool {
                $this->assertSame('procesando', $actualizada->estado());
                $this->assertSame('mensaje actualizado', $actualizada->mensaje());
                $this->assertSame(2, $actualizada->cliente()->id());
                $this->assertSame(20, $actualizada->paquete()->id());
                $this->assertSame(5, $actualizada->actualizadoPor()?->id());

                return true;
            }));

        $actualizada = $this->service->actualizar([
            'id' => 1,
            'cliente_id' => 2,
            'paquete_id' => 20,
            'mensaje' => 'mensaje actualizado',
            'estado' => 'procesando',
            'usuario_responsable_id' => 5,
        ]);

        $this->assertSame('procesando', $actualizada['estado']);
        $this->assertSame('mensaje actualizado', $actualizada['mensaje']);
        $this->assertSame(2, $actualizada['cliente']['id']);
        $this->assertSame(20, $actualizada['paquete']['id']);
        $this->assertSame(5, $actualizada['actualizado_por']['id']);
    }

    public function test_actualizar_sin_ids_mantiene_relaciones_actuales(): void
    {
        $consulta = $this->crearConsulta(1);
        $usuario = $this->crearUsuario(5, 'Juan');

        $this->consultaRepository
            ->expects($this->once())
            ->method('findById')
            ->with(1)
            ->willReturn($consulta);

        $this->usuarioRepository
            ->expects($this->once())
            ->method('findById')
            ->with(5)
            ->willReturn($usuario);

        $this->consultaRepository
            ->expects($this->once())
            ->method('update')
            ->with($this->callback(function (Consulta $actualizada): bool {
                $this->assertSame('completada', $actualizada->estado());
                $this->assertSame(1, $actualizada->cliente()->id());
                $this->assertSame(10, $actualizada->paquete()->id());

                return true;
            }));

        $actualizada = $this->service->actualizar([
            'id' => 1,
            'mensaje' => 'mensaje actualizado',
            'estado' => 'completada',
            'usuario_responsable_id' => 5,
        ]);

        $this->assertSame('completada', $actualizada['estado']);
        $this->assertSame(1, $actualizada['cliente']['id']);
        $this->assertSame(10, $actualizada['paquete']['id']);
    }

    public function test_listar_retorna_consultas_serializadas(): void
    {
        $this->consultaRepository
            ->expects($this->once())
            ->method('findAll')
            ->with(['estado' => 'pendiente'])
            ->willReturn([
                $this->crearConsulta(1),
                $this->crearConsulta(2, 'Juan', 'Paquete Silver'),
            ]);

        $consultas = $this->service->listar(['estado' => 'pendiente']);

        $this->assertCount(2, $consultas);
        $this->assertSame('pendiente', $consultas[0]['estado']);
        $this->assertSame('Paquete Silver', $consultas[1]['paquete']['nombre']);
    }

    private function crearCliente(int $id, string $nombre): Cliente
    {
        return new Cliente(
            $nombre,
            'Gomez',
            strtolower($nombre) . '@example.com',
            '123456789',
            '12345678',
            'Buenos Aires',
            $id,
            new \DateTimeImmutable('2026-04-01 10:00:00'),
            new \DateTimeImmutable('2026-04-02 11:00:00'),
        );
    }

    private function crearUsuario(int $id, string $nombre): Usuario
    {
        return new Usuario(
            $nombre,
            'Responsable',
            strtolower($nombre) . '@example.com',
            'secret123',
            'vendedor',
            $id,
            new \DateTimeImmutable('2026-04-03 12:00:00'),
            new \DateTimeImmutable('2026-04-04 13:00:00'),
        );
    }

    private function crearPaquete(int $id, string $nombre = 'Paquete Gold'): Paquete
    {
        $usuario = $this->crearUsuario(5, 'Juan');
        $hotel = new Hotel(
            'Hotel Uno',
            'Av. Hotel 123',
            'Descripcion hotel',
            new Destino(
                'Buenos Aires',
                'Buenos Aires',
                'Argentina',
                1,
                new \DateTimeImmutable('2026-04-05 10:00:00'),
                new \DateTimeImmutable('2026-04-06 11:00:00'),
            ),
            11,
            new \DateTimeImmutable('2026-04-07 12:00:00'),
            new \DateTimeImmutable('2026-04-08 13:00:00'),
        );

        $paquete = new Paquete(
            $nombre,
            'Paquete para test',
            new \DateTimeImmutable('2026-05-01'),
            new \DateTimeImmutable('2026-05-10'),
            '1500.00',
            true,
            $usuario,
            true,
            false,
            true,
            null,
            null,
            $id,
            new \DateTimeImmutable('2026-05-02 10:00:00'),
            new \DateTimeImmutable('2026-05-03 11:00:00'),
        );

        $paquete->syncHoteles([$hotel]);

        return $paquete;
    }

    private function crearConsulta(int $id, string $clienteNombre = 'Juan', string $paqueteNombre = 'Paquete Gold'): Consulta
    {
        $cliente = $this->crearCliente(1, $clienteNombre);
        $paquete = $this->crearPaquete(10, $paqueteNombre);

        return new Consulta(
            $cliente,
            $paquete,
            'Mensaje de prueba',
            'Frio',
            new \DateTimeImmutable('2026-06-01 10:00:00'),
            null,
            null,
            $id,
            new \DateTimeImmutable('2026-06-02 11:00:00'),
            new \DateTimeImmutable('2026-06-03 12:00:00'),
        );
    }
}
