<?php

namespace App\Core;

use PDO;

/**
 * Adaptador del protocolo server-side de DataTables 1.13 sobre PDO.
 *
 * El frontend envía los parámetros estándar (draw, start, length,
 * search[value], columns[i][...], order[0][column|dir]) y esta clase
 * devuelve el contrato que espera DataTables:
 *
 *     draw, recordsTotal, recordsFiltered, data
 *
 * Las expresiones SQL de columnas (ordenables y buscables) las declara
 * cada modelo: nunca se interpola texto enviado por el cliente en la
 * consulta. El término de búsqueda siempre se enlaza como parámetro.
 */
final class DataTable
{
    /** Tope de filas por página Para evitar consultas abusivas. */
    public const MAX_LENGTH = 100;

    public const DEFAULT_LENGTH = 10;

    private const MAX_BUSQUEDA = 100;

    private int $draw = 0;

    private int $start = 0;

    private int $length = self::DEFAULT_LENGTH;

    private string $busqueda = '';

    /** @var array<int,array<string,mixed>> */
    private array $columnas = [];

    private ?int $ordenColumna = null;

    private string $ordenDireccion = 'asc';

    private function __construct(array $peticion)
    {
        $this->draw = $this->entero($peticion['draw'] ?? 0, 0);
        $this->start = max(0, $this->entero($peticion['start'] ?? 0, 0));

        // DataTables envía length = -1 cuando el usuario elige "Todos".
        // Se limita para que una tabla grande nunca descargue la BD completa.
        $length = $this->entero($peticion['length'] ?? self::DEFAULT_LENGTH, self::DEFAULT_LENGTH);
        $this->length = $length > 0
            ? min($length, self::MAX_LENGTH)
            : self::MAX_LENGTH;

        $busqueda = $peticion['search']['value'] ?? '';
        if (is_string($busqueda)) {
            $busqueda = preg_replace('/[\x00-\x1F\x7F]/u', ' ', $busqueda) ?? '';
            $this->busqueda = mb_substr(trim($busqueda), 0, self::MAX_BUSQUEDA);
        }

        $columnas = $peticion['columns'] ?? [];
        $this->columnas = is_array($columnas) ? $columnas : [];

        $orden = $peticion['order'][0] ?? null;
        if (is_array($orden)) {
            $columna = $this->entero($orden['column'] ?? -1, -1);
            if ($columna >= 0) {
                $this->ordenColumna = $columna;
            }
            $direccion = strtolower((string)($orden['dir'] ?? 'asc'));
            $this->ordenDireccion = in_array($direccion, ['asc', 'desc'], true) ? $direccion : 'asc';
        }
    }

    public static function desdeRequest(array $peticion): self
    {
        return new self($peticion);
    }

    /**
     * Ejecuta el conteo total, el conteo filtrado y la página solicitada.
     *
     * @param string $desde      FROM con sus JOIN, sin WHERE.
     * @param string $where      Condiciones fijas (sin la palabra WHERE).
     * @param array  $campos     Columnas del SELECT, indexadas por índice de
     *                           columna de DataTables. Las columnas extra al
     *                           final se entregan al JS como datos ocultos.
     * @param array  $buscables  Índice de columna => expresión SQL buscable.
     * @param string $orden      ORDER BY por defecto.
     * @param array  $params     Parámetros adicionales de $where, con ':'.
     *
     * @return array{draw:int,recordsTotal:int,recordsFiltered:int,data:array}
     */
    public function responder(
        PDO $db,
        string $desde,
        string $where,
        array $campos,
        array $buscables = [],
        string $orden = '',
        array $params = []
    ): array {
        $campos = array_values($campos);
        if ($campos === []) {
            throw new \InvalidArgumentException('No se definieron columnas para la tabla.');
        }

        $condiciones = $where !== '' ? [$where] : [];
        $vinculos = $this->normalizarParametros($params);

        [$condicionesBusqueda, $vinculosBusqueda] = $this->condicionesBusqueda($buscables);

        $desdeTotal = $this->armarDesde($desde, $condiciones);
        $desdeFiltrado = $this->armarDesde(
            $desde,
            array_merge($condiciones, $condicionesBusqueda)
        );
        $vinculosFiltrados = array_merge($vinculos, $vinculosBusqueda);

        $recordsTotal = $this->contar($db, $desdeTotal, $vinculos);
        $recordsFiltered = $condicionesBusqueda === []
            ? $recordsTotal
            : $this->contar($db, $desdeFiltrado, $vinculosFiltrados);

        $sql = 'SELECT ' . implode(', ', $campos)
            . ' ' . $desdeFiltrado
            . ' ORDER BY ' . $this->ordenSql($campos, $orden)
            . ' LIMIT :dt_length OFFSET :dt_start';

        $stmt = $db->prepare($sql);
        foreach ($vinculosFiltrados as $nombre => $valor) {
            $stmt->bindValue($nombre, $valor[0], $valor[1]);
        }
        $stmt->bindValue(':dt_length', $this->length, PDO::PARAM_INT);
        $stmt->bindValue(':dt_start', $this->start, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'draw'            => $this->draw,
            'recordsTotal'    => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data'            => $stmt->fetchAll(),
        ];
    }

    private function armarDesde(string $desde, array $condiciones): string
    {
        if ($condiciones === []) {
            return $desde;
        }

        return $desde . ' WHERE ' . implode(' AND ', $condiciones);
    }

    private function contar(PDO $db, string $desde, array $vinculos): int
    {
        $stmt = $db->prepare('SELECT COUNT(*) AS total ' . $desde);
        foreach ($vinculos as $nombre => $valor) {
            $stmt->bindValue($nombre, $valor[0], $valor[1]);
        }
        $stmt->execute();
        $fila = $stmt->fetch();

        return (int)($fila['total'] ?? 0);
    }

    /**
     * Construye las condiciones LIKE de búsqueda global y por columna.
     *
     * @return array{array<int,string>,array<string,array{0:mixed,1:int}>}
     */
    private function condicionesBusqueda(array $buscables): array
    {
        $condiciones = [];
        $vinculos = [];

        $partes = [];
        $indiceBuscar = 0;
        foreach ($buscables as $expresion) {
            if (is_string($expresion) && $expresion !== '') {
                $nombreBuscar = ':dt_buscar_' . $indiceBuscar++;
                $partes[] = '(' . $expresion . ' LIKE ' . $nombreBuscar . ')';
            }
        }
        if ($partes !== [] && $this->busqueda !== '') {
            $condiciones[] = '(' . implode(' OR ', $partes) . ')';
            $valorBuscar = '%' . $this->escaparLike($this->busqueda) . '%';
            for ($i = 0; $i < $indiceBuscar; $i++) {
                $vinculos[':dt_buscar_' . $i] = [$valorBuscar, PDO::PARAM_STR];
            }
        }

        foreach ($this->columnas as $indice => $columna) {
            if (!is_array($columna) || !isset($buscables[$indice])) {
                continue;
            }
            $expresion = $buscables[$indice];
            if (!is_string($expresion) || $expresion === '') {
                continue;
            }

            $valor = $columna['search']['value'] ?? '';
            if (!is_string($valor) || trim($valor) === '') {
                continue;
            }
            $valor = trim($valor);

            $nombre = ':dt_col_' . (int)$indice;
            $regex = strtolower((string)($columna['search']['regex'] ?? '')) === 'true';
            if ($regex) {
                // Los filtros <select> del sistema envían coincidencia exacta.
                $condiciones[] = '(' . $expresion . ' = ' . $nombre . ')';
                $vinculos[$nombre] = [$valor, PDO::PARAM_STR];
            } else {
                $condiciones[] = '(' . $expresion . ' LIKE ' . $nombre . ')';
                $vinculos[$nombre] = ['%' . $this->escaparLike($valor) . '%', PDO::PARAM_STR];
            }
        }

        return [$condiciones, $vinculos];
    }

    /**
     * Solo se usa una columna declarada por el modelo; cualquier índice
     * inválido cae al ORDER BY por defecto.
     */
    private function ordenSql(array $campos, string $ordenPorDefecto): string
    {
        if ($this->ordenColumna !== null && isset($campos[$this->ordenColumna])) {
            $expresion = preg_replace(
                '/\s+AS\s+[a-zA-Z_][a-zA-Z0-9_]*\s*$/i',
                '',
                (string)$campos[$this->ordenColumna]
            );

            return $expresion . ' ' . strtoupper($this->ordenDireccion);
        }

        return $ordenPorDefecto !== '' ? $ordenPorDefecto : '1';
    }

    /** @return array<string,array{0:mixed,1:int}> */
    private function normalizarParametros(array $params): array
    {
        $resultado = [];
        foreach ($params as $nombre => $valor) {
            $nombre = str_starts_with((string)$nombre, ':') ? (string)$nombre : ':' . $nombre;
            $resultado[$nombre] = match (true) {
                $valor === null => [null, PDO::PARAM_NULL],
                is_int($valor)  => [$valor, PDO::PARAM_INT],
                is_bool($valor) => [$valor, PDO::PARAM_BOOL],
                default         => [(string)$valor, PDO::PARAM_STR],
            };
        }

        return $resultado;
    }

    private function escaparLike(string $texto): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $texto);
    }

    private function entero(mixed $valor, int $porDefecto): int
    {
        if (is_int($valor)) {
            return $valor;
        }
        $filtrado = filter_var($valor, FILTER_VALIDATE_INT);

        return $filtrado === false ? $porDefecto : $filtrado;
    }
}
