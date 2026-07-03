<?php

declare(strict_types=1);

use Doctrine\DBAL\Schema\AbstractSchemaManager;
use TiendaTurismo\GestionDatos\Infrastructure\Config\EnvLoader;
use TiendaTurismo\GestionDatos\Infrastructure\Config\MariaDbConfig;
use TiendaTurismo\GestionDatos\Infrastructure\Persistence\Doctrine\EntityManagerFactory;

require_once __DIR__ . '/../vendor/autoload.php';

$envPath = $argv[1] ?? __DIR__ . '/../.env';
$outputFile = $argv[2] ?? __DIR__ . '/../tienda_de_turismo_admin_data.sql';

if (!is_file($envPath)) {
    fwrite(STDERR, "Error: No existe el archivo de configuración: {$envPath}\n");
    fwrite(STDERR, "Uso: php bin/export_mariadb_data_sql.php [ruta/.env] [archivo.sql]\n");
    exit(1);
}

EnvLoader::load($envPath);
$connectionParams = MariaDbConfig::connectionParams();

$tablas = [
    'usuarios',
    'destinos',
    'clientes',
    'hoteles',
    'paquetes',
    'consultas',
];

if (extension_loaded('pdo_mysql')) {
    exportarConDoctrine($connectionParams, $tablas, $outputFile);
    exit(0);
}

if (mysqldumpDisponible()) {
    exportarConMysqldump($connectionParams, $tablas, $outputFile);
    exit(0);
}

fwrite(STDERR, "No se pudo exportar: faltan `pdo_mysql` y `mysqldump` en el entorno actual.\n");
exit(1);

/**
 * @param array<string, mixed> $connectionParams
 * @param list<string> $tablas
 */
function exportarConDoctrine(array $connectionParams, array $tablas, string $outputFile): void
{
    $entityManager = EntityManagerFactory::create($connectionParams, false);
    $connection = $entityManager->getConnection();
    $schemaManager = $connection->createSchemaManager();

    $exportables = [];
    foreach ($tablas as $tabla) {
        if ($schemaManager->tablesExist([$tabla])) {
            $exportables[] = $tabla;
        }
    }

    if ($exportables === []) {
        fwrite(STDERR, "No se encontraron tablas para exportar.\n");
        exit(1);
    }

    $sql = [
        '-- Exportado desde MariaDB',
        'SET NAMES utf8mb4;',
        'SET FOREIGN_KEY_CHECKS=0;',
    ];

    foreach ($exportables as $tabla) {
        $sql = array_merge($sql, exportarTabla($connection, $schemaManager, $tabla));
    }

    $sql[] = 'SET FOREIGN_KEY_CHECKS=1;';

    file_put_contents($outputFile, implode("\n", $sql) . "\n");
    echo "Exportación completada: {$outputFile}\n";
}

/**
 * @param array<string, mixed> $connectionParams
 * @param list<string> $tablas
 */
function exportarConMysqldump(array $connectionParams, array $tablas, string $outputFile): void
{
    $parts = [
        'mysqldump',
        '--no-create-info',
        '--skip-triggers',
        '--single-transaction',
        '--skip-lock-tables',
        '--skip-comments',
        '--compact',
        '--complete-insert',
        '--skip-extended-insert',
        '--default-character-set=utf8mb4',
    ];

    if (!empty($connectionParams['unix_socket'])) {
        $parts[] = '--socket=' . escapeshellarg((string) $connectionParams['unix_socket']);
    } else {
        $parts[] = '--host=' . escapeshellarg((string) ($connectionParams['host'] ?? '127.0.0.1'));
        $parts[] = '--port=' . escapeshellarg((string) ($connectionParams['port'] ?? 3306));
    }

    $parts[] = '--user=' . escapeshellarg((string) ($connectionParams['user'] ?? 'root'));
    $parts[] = '--password=' . escapeshellarg((string) ($connectionParams['password'] ?? ''));
    $parts[] = escapeshellarg((string) ($connectionParams['dbname'] ?? ''));

    foreach ($tablas as $tabla) {
        $parts[] = escapeshellarg($tabla);
    }

    $command = implode(' ', $parts) . ' 2>&1';
    $output = [];
    $exitCode = 0;
    exec($command, $output, $exitCode);

    if ($exitCode !== 0) {
        fwrite(STDERR, "mysqldump falló:\n" . implode("\n", $output) . "\n");
        exit(1);
    }

    $contenido = implode("\n", $output);
    $prefijo = "-- Exportado desde MariaDB\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n";
    $sufijo = "\nSET FOREIGN_KEY_CHECKS=1;\n";

    file_put_contents($outputFile, $prefijo . $contenido . $sufijo);
    echo "Exportación completada: {$outputFile}\n";
}

function mysqldumpDisponible(): bool
{
    $command = trim((string) shell_exec('command -v mysqldump 2>/dev/null'));

    return $command !== '';
}

/**
 * @param object $connection
 * @return list<string>
 */
function exportarTabla(object $connection, AbstractSchemaManager $schemaManager, string $tabla): array
{
    $detalle = method_exists($schemaManager, 'introspectTable')
        ? $schemaManager->introspectTable($tabla)
        : $schemaManager->listTableDetails($tabla);

    $columnas = $schemaManager->listTableColumns($tabla);
    $nombresColumnas = array_keys($columnas);
    $tiposColumnas = [];

    foreach ($columnas as $nombre => $columna) {
        $tiposColumnas[$nombre] = obtenerNombreTipoColumna($columna);
    }

    $primaryKey = $detalle->getPrimaryKey();
    $orderBy = $primaryKey !== null ? implode(', ', array_map(static fn (string $columna): string => "`{$columna}`", $primaryKey->getColumns())) : '';
    $consulta = sprintf('SELECT * FROM `%s`%s', $tabla, $orderBy !== '' ? " ORDER BY {$orderBy}" : '');
    $filas = $connection->fetchAllAssociative($consulta);

    $sql = [];
    foreach ($filas as $fila) {
        $valores = [];
        foreach ($nombresColumnas as $nombreColumna) {
            $valores[] = formatearValorSql($fila[$nombreColumna] ?? null, $tiposColumnas[$nombreColumna] ?? null);
        }

        $sql[] = sprintf(
            'INSERT INTO `%s` (`%s`) VALUES (%s);',
            $tabla,
            implode('`, `', $nombresColumnas),
            implode(', ', $valores)
        );
    }

    return $sql;
}

function obtenerNombreTipoColumna(object $columna): string
{
    $tipo = $columna->getType();

    if (method_exists($tipo, 'getName')) {
        return (string) $tipo->getName();
    }

    $reflexion = new ReflectionClass($tipo);
    $nombre = $reflexion->getShortName();
    $nombre = preg_replace('/Type$/', '', $nombre) ?? $nombre;
    $nombre = preg_replace('/(?<!^)[A-Z]/', '_$0', $nombre) ?? $nombre;

    return strtolower($nombre);
}

function formatearValorSql(mixed $valor, ?string $tipo): string
{
    if ($valor === null) {
        return 'NULL';
    }

    $tipo = $tipo ?? '';

    return match ($tipo) {
        'integer', 'smallint', 'bigint' => (string) (int) $valor,
        'float', 'double', 'real' => (string) (float) $valor,
        'boolean' => (string) (((string) $valor !== '0' && (string) $valor !== '') ? 1 : 0),
        'decimal' => escaparSqlString((string) $valor),
        'date', 'date_immutable' => escaparSqlString(formatearFecha((string) $valor, 'date')),
        'datetime', 'datetime_immutable', 'datetimetz', 'datetimetz_immutable' => escaparSqlString(formatearFecha((string) $valor, 'datetime')),
        'time', 'time_immutable' => escaparSqlString(formatearFecha((string) $valor, 'time')),
        default => escaparSqlString((string) $valor),
    };
}

function formatearFecha(string $valor, string $tipo): string
{
    return match ($tipo) {
        'date' => (new DateTimeImmutable($valor))->format('Y-m-d'),
        'time' => (new DateTimeImmutable($valor))->format('H:i:s'),
        default => (new DateTimeImmutable($valor))->format('Y-m-d H:i:s'),
    };
}

function escaparSqlString(string $valor): string
{
    return "'" . str_replace(
        ["\\", "'", "\r", "\n", "\x1a"],
        ["\\\\", "\\'", "\\r", "\\n", "\\Z"],
        $valor
    ) . "'";
}
