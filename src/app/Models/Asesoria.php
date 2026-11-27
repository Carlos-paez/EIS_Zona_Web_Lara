<?php
// Namespace que organiza este modelo dentro de la carpeta App\Models
namespace App\Models;

// Se importa la clase Model del núcleo de la aplicación
use App\Core\DataTable;
use App\Core\Model;
use PDO;

/**
 * Clase Asesoria que extiende de Model.
 * Gestiona las asesorías legales/técnicas, incluyendo ciudadanos y tipos de asesoría.
 *
 * Encapsulación: todos los atributos son privados y se accede a ellos
 * únicamente mediante getters y setters.
 */
class Asesoria extends Model
{
    private int $id = 0;
    private string $cedula = '';
    private string $nombre = '';
    private string $apellido = '';
    private string $documento = '';
    private string $descripcion = '';
    private string $fecha = '';
    private ?int $fkClienteAsesoria = null;
    private ?int $fkTipoAsesoria = null;
    private int $permitido = 1;

    public function getId(): int
    {
        return $this->id;
    }

    public function setId(int $id): void
    {
        $this->id = $this->sanitizeInt($id);
    }

    public function getCedula(): string
    {
        return $this->cedula;
    }

    public function setCedula(string $cedula): void
    {
        $this->cedula = $this->sanitizeString($cedula);
    }

    public function getNombre(): string
    {
        return $this->nombre;
    }

    public function setNombre(string $nombre): void
    {
        $this->nombre = $this->sanitizeString($nombre);
    }

    public function getApellido(): string
    {
        return $this->apellido;
    }

    public function setApellido(string $apellido): void
    {
        $this->apellido = $this->sanitizeString($apellido);
    }

    public function getDocumento(): string
    {
        return $this->documento;
    }

    public function setDocumento(string $documento): void
    {
        $this->documento = $this->sanitizeString($documento);
    }

    public function getDescripcion(): string
    {
        return $this->descripcion;
    }

    public function setDescripcion(string $descripcion): void
    {
        $this->descripcion = $this->sanitizeString($descripcion);
    }

    public function getFecha(): string
    {
        return $this->fecha;
    }

    public function setFecha(string $fecha): void
    {
        $this->fecha = trim($fecha);
    }

    public function getFkClienteAsesoria(): ?int
    {
        return $this->fkClienteAsesoria;
    }

    public function setFkClienteAsesoria(?int $fkClienteAsesoria): void
    {
        $this->fkClienteAsesoria = $fkClienteAsesoria !== null ? $this->sanitizeInt($fkClienteAsesoria) : null;
    }

    public function getFkTipoAsesoria(): ?int
    {
        return $this->fkTipoAsesoria;
    }

    public function setFkTipoAsesoria(?int $fkTipoAsesoria): void
    {
        $this->fkTipoAsesoria = $fkTipoAsesoria !== null ? $this->sanitizeInt($fkTipoAsesoria) : null;
    }

    public function getPermitido(): int
    {
        return $this->permitido;
    }

    public function setPermitido(int $permitido): void
    {
        $this->permitido = $permitido === 1 ? 1 : 0;
    }

    public function toArray(): array
    {
        return [
            'id'                  => $this->getId(),
            'cedula'              => $this->getCedula(),
            'nombre'              => $this->getNombre(),
            'apellido'            => $this->getApellido(),
            'documento'           => $this->getDocumento(),
            'descripcion'         => $this->getDescripcion(),
            'fecha'               => $this->getFecha(),
            'fk_cliente_asesoria' => $this->getFkClienteAsesoria(),
            'fk_tipo_asesoria'    => $this->getFkTipoAsesoria(),
            'permitido'           => $this->getPermitido(),
        ];
    }

    public static function fromArray(array $data): self
    {
        $a = new self();
        $a->setId((int)($data['id'] ?? 0));
        $a->setCedula($data['cedula'] ?? '');
        $a->setNombre($data['nombre'] ?? '');
        $a->setApellido($data['apellido'] ?? '');
        $a->setDocumento($data['documento'] ?? '');
        $a->setDescripcion($data['descripcion'] ?? '');
        $a->setFecha($data['fecha'] ?? '');
        $a->setFkClienteAsesoria(isset($data['fk_cliente_asesoria']) ? (int)$data['fk_cliente_asesoria'] : null);
        $a->setFkTipoAsesoria(isset($data['fk_tipo_asesoria']) ? (int)$data['fk_tipo_asesoria'] : null);
        $a->setPermitido((int)($data['permitido'] ?? 1));
        return $a;
    }

    /**
     * Obtiene o crea un cliente de asesoría basado en su cédula.
     * Delega la creación/actualización del registro en la tabla clientes
     * al modelo Cliente (validación y encapsulación centralizadas).
     * Luego busca o crea el registro en cliente_asesoria vinculado al cliente.
     *
     * @param string $cedula   Cédula de identidad del cliente.
     * @param string $nombre   Nombre del cliente.
     * @param string $apellido Apellido del cliente (opcional).
     * @param string $direccion Dirección del cliente (opcional).
     * @param string $telefono  Teléfono del cliente (opcional).
     * @return int             ID del registro en cliente_asesoria.
     */
    private function obtenerOcrearCliente(string $cedula, string $nombre, string $apellido = '', string $direccion = '', string $telefono = ''): int
    {
        // 1. Obtener o crear en la tabla clientes mediante el modelo Cliente
        $cliente = new Cliente();
        $cliente_id = $cliente->obtenerOCrearPorCedula($cedula, $nombre, $apellido, $direccion, $telefono);

        // 2. Buscar o crear en cliente_asesoria vinculado al cliente
        $stmt = $this->getDb()->prepare("SELECT id FROM cliente_asesoria WHERE fk_cliente = ?");
        $stmt->bindParam(1, $cliente_id, PDO::PARAM_INT);
        $stmt->execute();
        $ca = $stmt->fetch();

        if ($ca) {
            return (int)$ca['id'];
        }

        $stmt = $this->getDb()->prepare("INSERT INTO cliente_asesoria (fk_cliente, email, rif, tipo) VALUES (?, 'N/A', 'N/A', 'civil')");
        $stmt->bindParam(1, $cliente_id, PDO::PARAM_INT);
        $stmt->execute();
        return (int)$this->getDb()->lastInsertId();
    }

    /**
     * Obtiene el ID del tipo de asesoria comparando el nombre (case-insensitive).
     * Si no existe, lo crea con el estado permitido/denegado correspondiente.
     *
     * @param string $documento Nombre del tipo de documento/asesoria.
     * @return int              ID del tipo de asesoria.
     */
    private function obtenerTipoAsesoria(string $documento): int
    {
        $stmt = $this->getDb()->prepare("SELECT id FROM tipo_asesoria WHERE LOWER(tipo) = LOWER(?) LIMIT 1");
        $stmt->bindParam(1, $documento, PDO::PARAM_STR);
        $stmt->execute();
        $tipo = $stmt->fetch();
        if ($tipo) {
            return (int)$tipo['id'];
        }

        $permitido = $this->documentoEsPermitido($documento) ? 1 : 0;
        $insert = $this->getDb()->prepare("INSERT INTO tipo_asesoria (tipo, permitido) VALUES (?, ?)");
        $insert->bindParam(1, $documento, PDO::PARAM_STR);
        $insert->bindParam(2, $permitido, PDO::PARAM_INT);
        $insert->execute();

        return (int)$this->getDb()->lastInsertId();
    }

    /**
     * Determina si un tipo de documento esta permitido para asesoria.
     */
    private function documentoEsPermitido(string $documento): bool
    {
        $normalizado = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $documento) ?? $documento));
        $normalizado = strtr($normalizado, [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u',
            'ñ' => 'n',
        ]);

        $permitidos = [
            'consulta laboral',
            'consulta civil',
            'consulta familiar',
            'orientacion legal general',
            'revision de contrato',
            'elaboracion de documento simple',
            'asesoria prevencional',
        ];

        return in_array($normalizado, $permitidos, true);
    }

    /**
     * Crea una nueva asesoría en la base de datos.
     * Divide el nombre completo en nombre y apellido, busca o crea el cliente,
     * busca el tipo de asesoría y registra la asesoría con la fecha actual.
     *
     * @param string $ciudadano   Nombre completo del ciudadano (nombre y apellido separados por espacio).
     * @param string $cedula      Cédula del ciudadano.
     * @param string $documento   Tipo de documento/asesoría.
     * @param string $descripcion Descripción detallada de la asesoría.
     * @return bool               True si la inserción fue exitosa.
     */
    public function crear(string $ciudadano, string $cedula, string $documento, string $descripcion, string $direccion = '', string $telefono = ''): bool
    {
        // Separa el nombre completo en nombre y apellido (máximo 2 partes)
        $nombre_partes = explode(' ', $ciudadano, 2);

        // Encapsulación: se cargan los valores mediante setters con validación
        $this->setNombre($nombre_partes[0]);
        $this->setApellido($nombre_partes[1] ?? '');
        $this->setCedula($cedula);
        $this->setDocumento($documento);
        $this->setDescripcion($descripcion);

        try {
            // Transacción: cliente + cliente_asesoria + asesoria se registran o revierten juntos
            $this->getDb()->beginTransaction();

            // Obtiene o crea el cliente (crea o actualiza su data según lo enviado) y obtiene su ID
            $fk_cliente = $this->obtenerOcrearCliente($this->getCedula(), $this->getNombre(), $this->getApellido(), $direccion, $telefono);
            // Obtiene el ID del tipo de asesoría
            $fk_tipo_asesoria = $this->obtenerTipoAsesoria($this->getDocumento());

            // Inserta la asesoría con la fecha actual (CURDATE) y las claves foráneas
            $sql = "INSERT INTO asesoria (documento, descripcion, fecha, fk_cliente_asesoria, fk_tipo_asesoria) VALUES (?, ?, CURDATE(), ?, ?)";
            $stmt = $this->getDb()->prepare($sql);
            $stmt->bindValue(1, $this->getDocumento(), PDO::PARAM_STR);
            $stmt->bindValue(2, $this->getDescripcion(), PDO::PARAM_STR);
            $stmt->bindParam(3, $fk_cliente, PDO::PARAM_INT);
            $stmt->bindParam(4, $fk_tipo_asesoria, PDO::PARAM_INT);
            $resultado = $stmt->execute();

            $this->getDb()->commit();
            return $resultado;
        } catch (\Throwable $e) {
            $this->getDb()->rollBack();
            throw $e;
        }
    }

    /**
     * Obtiene todas las asesorías registradas, ordenadas por fecha descendente.
     *
     * @return array Lista de asesorías con datos del cliente y tipo.
     */
    public function obtenerTodas(): array
    {
        // Consulta que une asesoria con cliente_asesoria, clientes y tipo_asesoria
        $stmt = $this->getDb()->query("
            SELECT a.id, a.documento, a.descripcion, a.fecha,
                   cli.cedula, cli.nombre AS ciudadano_nombre, cli.apellido AS ciudadano_apellido,
                   CONCAT(cli.nombre, ' ', cli.apellido) AS ciudadano,
                   ta.tipo AS tipo_documento, ta.permitido
            FROM asesoria a
            LEFT JOIN cliente_asesoria ca ON a.fk_cliente_asesoria = ca.id
            LEFT JOIN clientes cli ON ca.fk_cliente = cli.id
            LEFT JOIN tipo_asesoria ta ON a.fk_tipo_asesoria = ta.id
            WHERE a.activo = 1
            ORDER BY a.fecha DESC
        ");
        // Retorna todas las filas como arreglo asociativo
        return $stmt->fetchAll();
    }

    /**
     * Historial paginado para DataTables. Incluye el estado calculado para
     * que búsqueda y ordenación se hagan en base de datos.
     */
    public function listarDataTable(DataTable $tabla): array
    {
        $estado = "CASE WHEN ta.permitido = 1 THEN 'Permitido' ELSE 'Denegado' END";

        return $tabla->responder(
            $this->getDb(),
            'FROM asesoria a '
                . 'LEFT JOIN cliente_asesoria ca ON a.fk_cliente_asesoria = ca.id '
                . 'LEFT JOIN clientes cli ON ca.fk_cliente = cli.id '
                . 'LEFT JOIN tipo_asesoria ta ON a.fk_tipo_asesoria = ta.id',
            'a.activo = 1',
            [
                'a.id AS _numero',
                "CONCAT(COALESCE(cli.nombre, ''), ' ', COALESCE(cli.apellido, '')) AS ciudadano",
                'cli.cedula',
                'a.documento',
                $estado . ' AS estado',
                'a.fecha',
                'a.id AS id',
                'ta.permitido AS permitido',
            ],
            [
                1 => 'cli.nombre',
                2 => 'cli.cedula',
                3 => 'a.documento',
                4 => $estado,
                5 => 'a.fecha',
            ],
            'a.fecha DESC, a.id DESC'
        );
    }

    /**
     * Obtiene las asesorías filtradas por estado (Permitido/Denegado).
     *
     * @param string $estado 'Permitido' o 'Denegado'.
     * @return array  Lista de asesorías que coinciden con el estado.
     */
    public function obtenerPorEstado(string $estado): array
    {
        // Encapsulación: se normaliza el estado mediante el setter
        $this->setPermitido($estado === 'Permitido' ? 1 : 0);

        // Consulta parametrizada que filtra por el campo permitido de tipo_asesoria
        $stmt = $this->getDb()->prepare("
            SELECT a.id, a.documento, a.descripcion, a.fecha,
                   cli.cedula, cli.nombre AS ciudadano_nombre, cli.apellido AS ciudadano_apellido,
                   CONCAT(cli.nombre, ' ', cli.apellido) AS ciudadano,
                   ta.tipo AS tipo_documento, ta.permitido
            FROM asesoria a
            LEFT JOIN cliente_asesoria ca ON a.fk_cliente_asesoria = ca.id
            LEFT JOIN clientes cli ON ca.fk_cliente = cli.id
            LEFT JOIN tipo_asesoria ta ON a.fk_tipo_asesoria = ta.id
            WHERE a.activo = 1 AND ta.permitido = ?
            ORDER BY a.fecha DESC
        ");
        // Ejecuta con el valor permitido calculado
        $stmt->bindValue(1, $this->getPermitido(), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Obtiene una asesoría específica por su ID.
     *
     * @param int $id ID de la asesoría.
     * @return array|false Datos de la asesoría o false si no existe.
     */
    public function obtenerPorId(int $id): array|false
    {
        // Encapsulación: se carga el ID mediante el setter
        $this->setId($id);

        // Consulta parametrizada que obtiene una asesoría por su ID
        $stmt = $this->getDb()->prepare("
            SELECT a.*, cli.cedula, cli.nombre AS ciudadano_nombre, cli.apellido AS ciudadano_apellido,
                   CONCAT(cli.nombre, ' ', cli.apellido) AS ciudadano,
                   ta.tipo AS tipo_documento, ta.permitido
            FROM asesoria a
            LEFT JOIN cliente_asesoria ca ON a.fk_cliente_asesoria = ca.id
            LEFT JOIN clientes cli ON ca.fk_cliente = cli.id
            LEFT JOIN tipo_asesoria ta ON a.fk_tipo_asesoria = ta.id
            WHERE a.id = ? AND a.activo = 1
        ");
        $stmt->bindValue(1, $this->getId(), PDO::PARAM_INT);
        $stmt->execute();
        // Retorna una sola fila o false
        return $stmt->fetch();
    }

    /**
     * Busca asesorías por cédula del ciudadano (búsqueda parcial con LIKE).
     *
     * @param string $cedula Cédula o parte de ella a buscar.
     * @return array  Lista de asesorías que coinciden.
     */
    public function buscarPorCedula(string $cedula): array
    {
        // Sanitiza el término de búsqueda (sin validar longitud mínima, es búsqueda parcial)
        $cedula = $this->sanitizeString($cedula);

        // Consulta con INNER JOIN a cliente_asesoria para filtrar por cédula
        $stmt = $this->getDb()->prepare("
            SELECT a.id, a.documento, a.descripcion, a.fecha,
                   cli.cedula, cli.nombre AS ciudadano_nombre, cli.apellido AS ciudadano_apellido,
                   CONCAT(cli.nombre, ' ', cli.apellido) AS ciudadano,
                   ta.tipo AS tipo_documento, ta.permitido
            FROM asesoria a
            INNER JOIN cliente_asesoria ca ON a.fk_cliente_asesoria = ca.id
            INNER JOIN clientes cli ON ca.fk_cliente = cli.id
            LEFT JOIN tipo_asesoria ta ON a.fk_tipo_asesoria = ta.id
            WHERE cli.cedula LIKE ? AND a.activo = 1
            ORDER BY a.fecha DESC
        ");
        // Agrega comodines % para la búsqueda parcial
        $patron = "%$cedula%";
        $stmt->bindParam(1, $patron, PDO::PARAM_STR);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * KPIs de asesorías en una sola consulta.
     *
     * @return array{total:int,permitidas:int,derivadas:int}
     */
    public function kpis(): array
    {
        $stmt = $this->getDb()->query("
            SELECT COUNT(*) AS total,
                   SUM(CASE WHEN ta.permitido = 1 THEN 1 ELSE 0 END) AS permitidas
            FROM asesoria a
            LEFT JOIN tipo_asesoria ta ON a.fk_tipo_asesoria = ta.id
            WHERE a.activo = 1
        ");
        $fila = $stmt->fetch();

        $total      = (int)($fila['total'] ?? 0);
        $permitidas = (int)($fila['permitidas'] ?? 0);

        return [
            'total'      => $total,
            'permitidas' => $permitidas,
            'derivadas'  => $total - $permitidas,
        ];
    }

    /**
     * Cuenta las asesorías agrupadas por estado (Permitido / Denegado).
     *
     * @return array Arreglo con cada estado y su total.
     */
    public function contarPorEstado(): array
    {
        // Usa CASE para convertir el campo permitido a texto legible y cuenta registros
        $stmt = $this->getDb()->query("
            SELECT CASE WHEN ta.permitido = 1 THEN 'Permitido' ELSE 'Denegado' END AS estado, COUNT(*) AS total
            FROM asesoria a
            LEFT JOIN tipo_asesoria ta ON a.fk_tipo_asesoria = ta.id
            WHERE a.activo = 1
            GROUP BY ta.permitido
        ");
        return $stmt->fetchAll();
    }

}
