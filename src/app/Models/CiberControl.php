<?php

namespace App\Models;

use App\Core\Model;
use App\Core\Validator;
use App\Models\Cliente;
use PDO;

class CiberControl extends Model
{
    private const MAX_CEDULA     = 20;
    private const MAX_NOMBRE     = 100;
    private const MAX_APELLIDO   = 100;
    private const MAX_DIRECCION  = 500;
    private const MAX_TELEFONO   = 20;
    private const MAX_TIEMPO_USO = 50;

    /**
     * Lista las estaciones (activos de cybercafé) activas con su estado actual.
     * Una estación está "ocupada" si tiene una sesión sin finalizar.
     *
     * @return array Lista de estaciones con su estado, cliente y tarifa asociados.
     */
    public function listarEstaciones(): array
    {
        $stmt = $this->getDb()->query("
            SELECT a.id, a.marca, a.descripcion, a.fk_tipo_activo,
                   ta.nombre_tipo,
                   sc.id AS sesion_id, sc.tiempo_uso, sc.fk_tarifa,
                   cli.cedula, CONCAT(cli.nombre, ' ', cli.apellido) AS cliente,
                   tr.tarifa_hora, tr.precio_tiempo,
                   CASE WHEN sc.id IS NOT NULL THEN 'ocupada' ELSE 'disponible' END AS estado
            FROM activos a
            LEFT JOIN tipo_activo ta ON a.fk_tipo_activo = ta.id
            LEFT JOIN (
                SELECT s1.*
                FROM sesion_ciber s1
                JOIN (
                    SELECT fk_activo, MAX(id) AS max_id
                    FROM sesion_ciber
                    WHERE finalizada = 0
                    GROUP BY fk_activo
                ) s2 ON s1.id = s2.max_id
            ) sc ON sc.fk_activo = a.id
            LEFT JOIN clientes cli ON sc.fk_cliente = cli.id
            LEFT JOIN tarifas tr ON sc.fk_tarifa = tr.id
            WHERE a.is_ciber = 1 AND a.activa = 1 AND a.activo = 1
            ORDER BY a.id
        ");
        return $stmt->fetchAll();
    }

    /**
     * Total de estaciones activas, sin cargar el detalle de cada una.
     */
    public function totalEstaciones(): int
    {
        $stmt = $this->getDb()->query("
            SELECT COUNT(*) AS total
            FROM activos
            WHERE is_ciber = 1 AND activa = 1 AND activo = 1
        ");
        return (int)$stmt->fetch()['total'];
    }

    /**
     * Totales de estaciones y sesiones ocupadas en una sola consulta.
     *
     * @return array{total:int,ocupadas:int}
     */
    public function conteoEstaciones(): array
    {
        $stmt = $this->getDb()->query("
            SELECT COUNT(*) AS total,
                   SUM(CASE WHEN sc.id IS NOT NULL THEN 1 ELSE 0 END) AS ocupadas
            FROM activos a
            LEFT JOIN (
                SELECT s1.*
                FROM sesion_ciber s1
                JOIN (
                    SELECT fk_activo, MAX(id) AS max_id
                    FROM sesion_ciber
                    WHERE finalizada = 0
                    GROUP BY fk_activo
                ) s2 ON s1.id = s2.max_id
            ) sc ON sc.fk_activo = a.id
            WHERE a.is_ciber = 1 AND a.activa = 1 AND a.activo = 1
        ");
        $fila = $stmt->fetch();

        return [
            'total'    => (int)$fila['total'],
            'ocupadas' => (int)$fila['ocupadas'],
        ];
    }

    /**
     * Lista las tarifas disponibles para las sesiones de cybercafé.
     *
     * @return array Lista de tarifas.
     */
    public function listarTarifas(): array
    {
        $stmt = $this->getDb()->query("
            SELECT id, tarifa_hora, precio_tiempo
            FROM tarifas
            ORDER BY tarifa_hora
        ");
        return $stmt->fetchAll();
    }

    /**
     * Busca un cliente por su cédula (reutiliza el modelo Cliente).
     *
     * @param string $cedula Cédula del cliente.
     * @return array|false   Datos del cliente o false si no existe.
     */
    public function buscarCliente(string $cedula): array|false
    {
        return (new Cliente())->obtenerClientePorCedula($cedula);
    }

    /**
     * Inicia una sesión de cybercafé de forma transaccional:
     * cliente (get-or-create) + registro en sesion_ciber.
     * Valida que la estación exista, esté activa, sea de cybercafé
     * y no tenga una sesión sin finalizar.
     *
     * @param string $ciudadano  Nombre completo del cliente.
     * @param string $cedula     Cédula del cliente.
     * @param string $direccion  Dirección del cliente (opcional).
     * @param string $telefono   Teléfono del cliente (opcional).
     * @param int    $activoId   ID de la estación (activo) a ocupar.
     * @param int    $tarifaId   ID de la tarifa aplicada.
     * @param string $tiempoUso  Tiempo de uso en formato HH:MM:SS.
     * @return int|false         ID de la sesión creada, o false si falla.
     */
    public function iniciarSesion(string $ciudadano, string $cedula, string $direccion = '', string $telefono = '', int $activoId = 0, int $tarifaId = 0, string $tiempoUso = ''): int|false
    {
        $ciudadano = $this->sanitizeString($ciudadano);
        $cedula    = $this->sanitizeString($cedula);
        $direccion = $this->sanitizeString($direccion);
        $telefono  = $this->sanitizeString($telefono);
        $tiempoUso = $this->sanitizeString($tiempoUso);

        $this->validateNotEmpty($ciudadano, 'nombre del cliente');
        $this->validateNotEmpty($cedula, 'cédula');
        $this->validateLength($cedula, 'cédula', self::MAX_CEDULA);
        $this->validateMinLength($cedula, 'cédula', 5);
        $this->validatePattern($cedula, Validator::patron('identificacion_venezuela.cedula_venezolana'), 'La cédula no tiene un formato válido');
        $this->validateLength($ciudadano, 'nombre del cliente', self::MAX_NOMBRE);
        $this->validateLength($direccion, 'dirección', self::MAX_DIRECCION);
        if ($direccion !== '') {
            $this->validatePattern($direccion, Validator::patron('aplicacion.direccion'), 'La dirección contiene caracteres no permitidos');
        }
        $this->validateLength($telefono, 'teléfono', self::MAX_TELEFONO);
        $this->validateTelefono($telefono, 'teléfono');
        $this->validateLength($tiempoUso, 'tiempo de uso', self::MAX_TIEMPO_USO);

        if ($activoId <= 0 || $tarifaId <= 0) {
            throw new \InvalidArgumentException('La estación y la tarifa son obligatorias.');
        }
        if ($tiempoUso === '' || !preg_match(Validator::patron('aplicacion.tiempo_uso_hms'), $tiempoUso)) {
            throw new \InvalidArgumentException('El tiempo de uso debe tener el formato HH:MM:SS.');
        }
        [$h, $m, $s] = array_map('intval', explode(':', $tiempoUso));
        if ($m > 59 || $s > 59) {
            throw new \InvalidArgumentException('El tiempo de uso debe tener minutos y segundos entre 00 y 59.');
        }

        $nombre_partes = explode(' ', $ciudadano, 2);
        $nombre        = $nombre_partes[0];
        $apellido      = $nombre_partes[1] ?? '';

        if (mb_strlen($nombre) < 2 || mb_strlen($nombre) > self::MAX_NOMBRE) {
            throw new \InvalidArgumentException('El nombre del cliente debe tener entre 2 y ' . self::MAX_NOMBRE . ' caracteres.');
        }
        if ($apellido !== '' && mb_strlen($apellido) > self::MAX_APELLIDO) {
            throw new \InvalidArgumentException('El apellido no puede superar los ' . self::MAX_APELLIDO . ' caracteres.');
        }

        try {
            $this->getDb()->beginTransaction();

            // 1. Verifica que la estación exista, esté activa y sea de cybercafé
            $stmt = $this->getDb()->prepare("SELECT id FROM activos WHERE id = ? AND is_ciber = 1 AND activa = 1 AND activo = 1");
            $stmt->bindParam(1, $activoId, PDO::PARAM_INT);
            $stmt->execute();
            if (!$stmt->fetch()) {
                throw new \InvalidArgumentException('La estación no existe o no está disponible.');
            }

            // 2. Verifica que la estación no tenga una sesión sin finalizar
            $stmt = $this->getDb()->prepare("SELECT id FROM sesion_ciber WHERE fk_activo = ? AND finalizada = 0 LIMIT 1");
            $stmt->bindParam(1, $activoId, PDO::PARAM_INT);
            $stmt->execute();
            if ($stmt->fetch()) {
                throw new \InvalidArgumentException('La estación ya está ocupada.');
            }

            // 3. Verifica que la tarifa exista
            $stmt = $this->getDb()->prepare("SELECT id FROM tarifas WHERE id = ?");
            $stmt->bindParam(1, $tarifaId, PDO::PARAM_INT);
            $stmt->execute();
            if (!$stmt->fetch()) {
                throw new \InvalidArgumentException('La tarifa seleccionada no existe.');
            }

            // 4. Obtener o crear el cliente (reutiliza el modelo centralizado)
            $cliente = new Cliente();
            $fk_cliente = $cliente->obtenerOCrearPorCedula($cedula, $nombre, $apellido, $direccion, $telefono);

            // 5. Registrar la sesión de cybercafé
            $sql = "INSERT INTO sesion_ciber (tiempo_uso, fk_cliente, fk_tarifa, fk_activo) VALUES (?, ?, ?, ?)";
            $stmt = $this->getDb()->prepare($sql);
            $stmt->bindParam(1, $tiempoUso, PDO::PARAM_STR);
            $stmt->bindParam(2, $fk_cliente, PDO::PARAM_INT);
            $stmt->bindParam(3, $tarifaId, PDO::PARAM_INT);
            $stmt->bindParam(4, $activoId, PDO::PARAM_INT);
            $stmt->execute();

            $sesion_id = (int)$this->getDb()->lastInsertId();

            $this->getDb()->commit();
            return $sesion_id;
        } catch (\Throwable $e) {
            if ($this->getDb()->inTransaction()) {
                $this->getDb()->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Tipos de activo disponibles para las PCs del cybercafé.
     *
     * @return array
     */
    public function listarTiposActivo(): array
    {
        $stmt = $this->getDb()->query("
            SELECT id, nombre_tipo
            FROM tipo_activo
            ORDER BY nombre_tipo
        ");
        return $stmt->fetchAll();
    }

    /**
     * Obtiene una PC (activo de cybercafé) por su ID.
     *
     * @param int $id
     * @return array|false
     */
    public function obtenerPC(int $id): array|false
    {
        $id = $this->sanitizeInt($id);
        $stmt = $this->getDb()->prepare("
            SELECT a.id, a.marca, a.descripcion, a.activa, a.is_ciber,
                   a.fk_tipo_activo AS tipo_activo_id, ta.nombre_tipo
            FROM activos a
            LEFT JOIN tipo_activo ta ON a.fk_tipo_activo = ta.id
            WHERE a.id = ? AND a.is_ciber = 1 AND a.activo = 1
        ");
        $stmt->bindParam(1, $id, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetch();
    }

    /**
     * Crea una PC (activo de cybercafé).
     *
     * @param string $marca
     * @param string $descripcion
     * @param int    $tipoActivoId
     * @param int    $activa
     * @return int|false ID del activo creado o false si falla.
     */
    public function crearPC(string $marca, string $descripcion, int $tipoActivoId, int $activa = 1): int|false
    {
        $marca       = $this->sanitizeString($marca);
        $descripcion = $this->sanitizeString($descripcion);
        $activa      = $activa ? 1 : 0;

        $this->validateNotEmpty($marca, 'marca');
        $this->validateLength($marca, 'marca', 100);
        $this->validarLibre($marca, 'marca', 2, 100);
        if ($descripcion !== '') {
            $this->validateLength($descripcion, 'descripción', 1000);
            $this->validarSinControl($descripcion, 'descripción');
            $this->validatePattern($descripcion, Validator::patron('aplicacion.descripcion'), 'La descripción contiene caracteres no permitidos');
        }

        if ($tipoActivoId <= 0 || !$this->existeTipoActivo($tipoActivoId)) {
            throw new \InvalidArgumentException('Debes seleccionar un tipo de PC válido.');
        }

        $stmt = $this->getDb()->prepare("
            SELECT COUNT(*) FROM activos
            WHERE marca = ? AND descripcion = ? AND is_ciber = 1
        ");
        $stmt->bindParam(1, $marca, PDO::PARAM_STR);
        $stmt->bindParam(2, $descripcion, PDO::PARAM_STR);
        $stmt->execute();
        if ((int)$stmt->fetchColumn() > 0) {
            throw new \InvalidArgumentException('Ya existe una PC registrada con esa marca y descripción.');
        }

        $stmt = $this->getDb()->prepare("
            INSERT INTO activos (marca, descripcion, is_ciber, activa, fk_tipo_activo)
            VALUES (?, ?, 1, ?, ?)
        ");
        $stmt->bindParam(1, $marca, PDO::PARAM_STR);
        $stmt->bindParam(2, $descripcion, PDO::PARAM_STR);
        $stmt->bindParam(3, $activa, PDO::PARAM_INT);
        $stmt->bindParam(4, $tipoActivoId, PDO::PARAM_INT);
        $stmt->execute();
        return (int)$this->getDb()->lastInsertId();
    }

    /**
     * Actualiza una PC (activo de cybercafé).
     *
     * @param int    $id
     * @param string $marca
     * @param string $descripcion
     * @param int    $tipoActivoId
     * @param int    $activa
     * @return bool
     */
    public function actualizarPC(int $id, string $marca, string $descripcion, int $tipoActivoId, int $activa = 1): bool
    {
        $id          = $this->sanitizeInt($id);
        $marca       = $this->sanitizeString($marca);
        $descripcion = $this->sanitizeString($descripcion);
        $activa      = $activa ? 1 : 0;

        $this->validateNotEmpty($marca, 'marca');
        $this->validateLength($marca, 'marca', 100);
        $this->validarLibre($marca, 'marca', 2, 100);
        if ($descripcion !== '') {
            $this->validateLength($descripcion, 'descripción', 1000);
            $this->validarSinControl($descripcion, 'descripción');
            $this->validatePattern($descripcion, Validator::patron('aplicacion.descripcion'), 'La descripción contiene caracteres no permitidos');
        }

        if ($id <= 0) {
            throw new \InvalidArgumentException('El identificador no es válido.');
        }
        if ($tipoActivoId <= 0 || !$this->existeTipoActivo($tipoActivoId)) {
            throw new \InvalidArgumentException('Debes seleccionar un tipo de PC válido.');
        }

        $stmt = $this->getDb()->prepare("
            SELECT COUNT(*) FROM activos
            WHERE marca = ? AND descripcion = ? AND is_ciber = 1 AND id != ?
        ");
        $stmt->bindParam(1, $marca, PDO::PARAM_STR);
        $stmt->bindParam(2, $descripcion, PDO::PARAM_STR);
        $stmt->bindParam(3, $id, PDO::PARAM_INT);
        $stmt->execute();
        if ((int)$stmt->fetchColumn() > 0) {
            throw new \InvalidArgumentException('Ya existe otra PC registrada con esa marca y descripción.');
        }

        $stmt = $this->getDb()->prepare("
            UPDATE activos SET marca = ?, descripcion = ?, activa = ?, fk_tipo_activo = ?
            WHERE id = ? AND is_ciber = 1
        ");
        $stmt->bindParam(1, $marca, PDO::PARAM_STR);
        $stmt->bindParam(2, $descripcion, PDO::PARAM_STR);
        $stmt->bindParam(3, $activa, PDO::PARAM_INT);
        $stmt->bindParam(4, $tipoActivoId, PDO::PARAM_INT);
        $stmt->bindParam(5, $id, PDO::PARAM_INT);
        return $stmt->execute() && $stmt->rowCount() >= 0;
    }

    /**
     * Cambia el estado activa/inactiva de una PC.
     *
     * @param int $id
     * @param int $activa
     * @return bool
     */
    public function cambiarEstadoPC(int $id, int $activa): bool
    {
        $id     = $this->sanitizeInt($id);
        $activa = $activa ? 1 : 0;
        $stmt   = $this->getDb()->prepare("UPDATE activos SET activa = ? WHERE id = ? AND is_ciber = 1");
        $stmt->bindParam(1, $activa, PDO::PARAM_INT);
        $stmt->bindParam(2, $id, PDO::PARAM_INT);
        return $stmt->execute();
    }

    /**
     * Verifica si una PC tiene sesiones registradas (activas o históricas).
     *
     * @param int $id
     * @return bool
     */
    public function tieneSesiones(int $id): bool
    {
        $id   = $this->sanitizeInt($id);
        $stmt = $this->getDb()->prepare("SELECT COUNT(*) FROM sesion_ciber WHERE fk_activo = ?");
        $stmt->bindParam(1, $id, PDO::PARAM_INT);
        $stmt->execute();
        return (int)$stmt->fetchColumn() > 0;
    }

    /**
     * Elimina una PC (activo de cybercafé) solo si no tiene sesiones.
     *
     * @param int $id
     * @return bool
     */
    public function eliminarPC(int $id): bool
    {
        $id = $this->sanitizeInt($id);
        if ($this->tieneSesiones($id)) {
            throw new \InvalidArgumentException('No se puede eliminar una PC con sesiones registradas. Desactívala en su lugar.');
        }
        $stmt = $this->getDb()->prepare("UPDATE activos SET activo = 0 WHERE id = ? AND is_ciber = 1");
        $stmt->bindParam(1, $id, PDO::PARAM_INT);
        return $stmt->execute();
    }

    /**
     * Historial de sesiones de una estación (finalizadas y activas).
     *
     * @param int $activoId ID de la estación (activo).
     * @param int $limit    Máximo de registros a devolver.
     * @return array Lista de sesiones con datos del cliente y tarifa.
     */
    public function historialEstacion(int $activoId, int $limit = 20): array
    {
        $activoId = $this->sanitizeInt($activoId);
        $limit    = $this->sanitizeInt($limit);
        if ($limit <= 0) {
            $limit = 20;
        }

        $stmt = $this->getDb()->prepare("
            SELECT sc.id AS sesion_id, sc.tiempo_uso,
                   CASE WHEN sc.finalizada = 1 THEN 'cerrada' ELSE 'activa' END AS estado,
                   CONCAT(cli.nombre, ' ', cli.apellido) AS cliente_nombre,
                   tr.tarifa_hora, tr.precio_tiempo
            FROM sesion_ciber sc
            LEFT JOIN clientes cli ON sc.fk_cliente = cli.id
            LEFT JOIN tarifas tr ON sc.fk_tarifa = tr.id
            WHERE sc.fk_activo = ?
            ORDER BY sc.id DESC
            LIMIT ?
        ");
        $stmt->bindParam(1, $activoId, PDO::PARAM_INT);
        $stmt->bindParam(2, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Finaliza una sesión de cybercafé marcándola como finalizada.
     *
     * @param int $sesionId ID de la sesión a finalizar.
     * @return bool         True si se finalizó exitosamente.
     */
    public function finalizarSesion(int $sesionId): bool
    {
        $sesionId = $this->sanitizeInt($sesionId);
        if ($sesionId <= 0) {
            throw new \InvalidArgumentException('El identificador de la sesión no es válido.');
        }

        $stmt = $this->getDb()->prepare("UPDATE sesion_ciber SET finalizada = 1 WHERE id = ? AND finalizada = 0");
        $stmt->bindParam(1, $sesionId, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->rowCount() > 0;
    }

    private function existeTipoActivo(int $id): bool
    {
        $id = $this->sanitizeInt($id);
        $stmt = $this->getDb()->prepare("SELECT COUNT(*) FROM tipo_activo WHERE id = ?");
        $stmt->bindParam(1, $id, PDO::PARAM_INT);
        $stmt->execute();
        return (int)$stmt->fetchColumn() > 0;
    }
}
