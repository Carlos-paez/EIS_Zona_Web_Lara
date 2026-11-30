<?php

namespace App\Models;

use App\Core\Logger;
use App\Core\Model;
use App\Core\Permisos;
use PDO;

class Rol extends Model
{
    private int $id = 0;
    private string $nombreRol = '';
    private string $descripcion = '';

    public function getId(): int
    {
        return $this->id;
    }

    public function setId(int $id): void
    {
        $this->id = $this->sanitizeInt($id);
    }

    public function getNombreRol(): string
    {
        return $this->nombreRol;
    }

    public function getDescripcion(): string
    {
        return $this->descripcion;
    }

    public function setDescripcion(string $descripcion): void
    {
        $this->descripcion = $this->sanitizeString($descripcion);
    }

    public function setNombreRol(string $nombreRol): void
    {
        $this->nombreRol = $this->sanitizeString($nombreRol);
    }

    public function toArray(): array
    {
        return [
            'id'          => $this->getId(),
            'nombre_rol'  => $this->getNombreRol(),
            'descripcion' => $this->getDescripcion(),
        ];
    }

    public static function fromArray(array $data): self
    {
        $rol = new self();
        $rol->setId((int)($data['id'] ?? 0));
        $rol->setNombreRol($data['nombre_rol'] ?? $data['nombre'] ?? '');
        $rol->setDescripcion($data['descripcion'] ?? '');
        return $rol;
    }

    public function listarRoles(): array
    {
        $stmt = $this->getDb()->query("
            SELECT r.id, r.nombre_rol AS nombre, r.descripcion, r.created_at,
                   (SELECT COUNT(*) FROM rol_usuarios ru WHERE ru.fk_rol = r.id) AS total_usuarios
            FROM roles r WHERE r.activo = 1 ORDER BY r.nombre_rol
        ");
        return $stmt->fetchAll();
    }

    public function obtenerRolPorId(int $id): array|false
    {
        $id = $this->sanitizeInt($id);
        $stmt = $this->getDb()->prepare("SELECT id, nombre_rol AS nombre, descripcion FROM roles WHERE id = ? AND activo = 1");
        $stmt->bindParam(1, $id, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetch();
    }

    public function crearRol(string $nombre_rol, string $descripcion = ''): bool
    {
        $this->setNombreRol($nombre_rol);
        $this->setDescripcion($descripcion);
        $sql = "INSERT INTO roles (nombre_rol, descripcion) VALUES (?, ?)";
        $stmt = $this->getDb()->prepare($sql);
        $stmt->bindValue(1, $this->getNombreRol(), PDO::PARAM_STR);
        $stmt->bindValue(2, $this->getDescripcion(), PDO::PARAM_STR);
        return $stmt->execute();
    }

    public function actualizarRol(int $id, string $nombre_rol, string $descripcion = ''): bool
    {
        $this->setId($id);
        $this->setNombreRol($nombre_rol);
        $this->setDescripcion($descripcion);
        $sql = "UPDATE roles SET nombre_rol = ?, descripcion = ? WHERE id = ?";
        $stmt = $this->getDb()->prepare($sql);
        $stmt->bindValue(1, $this->getNombreRol(), PDO::PARAM_STR);
        $stmt->bindValue(2, $this->getDescripcion(), PDO::PARAM_STR);
        $stmt->bindValue(3, $this->getId(), PDO::PARAM_INT);
        return $stmt->execute();
    }

    public function eliminarRol(int $id): bool
    {
        $id = $this->sanitizeInt($id);
        $sql = "SELECT COUNT(*) AS total FROM rol_usuarios WHERE fk_rol = ?";
        $stmt = $this->getDb()->prepare($sql);
        $stmt->bindParam(1, $id, PDO::PARAM_INT);
        $stmt->execute();
        $fila = $stmt->fetch();
        if ((int)$fila['total'] > 0) return false;

        $stmt = $this->getDb()->prepare("UPDATE roles SET activo = 0 WHERE id = ?");
        $stmt->bindParam(1, $id, PDO::PARAM_INT);
        return $stmt->execute();
    }

    /**
     * Todos los permisos del sistema, con los metadatos del catálogo.
     *
     * Cada fila incluye el módulo al que pertenece, la etiqueta legible y el
     * verbo de acción (null en los permisos base de módulo), de modo que la
     * interfaz de roles y permisos pueda agruparlos sin duplicar el catálogo.
     *
     * @return array<int,array{id:int,nombre:string,modulo:string,etiquetaModulo:string,etiqueta:string,icono:string,verbo:?string,esBase:bool}>
     */
    public function obtenerPermisos(): array
    {
        $stmt = $this->getDb()->query("SELECT id, permisos AS nombre FROM permisos ORDER BY permisos");
        $filas = $stmt->fetchAll();

        $salida = [];
        foreach ($filas as $fila) {
            $descripcion = Permisos::describirPermiso((string)$fila['nombre']);
            $salida[] = array_merge(
                ['id' => (int)$fila['id']],
                $descripcion
            );
        }

        return $salida;
    }

    public function obtenerPermisosPorRol(int $rol_id): array
    {
        $rol_id = $this->sanitizeInt($rol_id);
        $sql = "SELECT fk_permiso AS permiso_id FROM permisos_rol WHERE fk_rol = ?";
        $stmt = $this->getDb()->prepare($sql);
        $stmt->bindParam(1, $rol_id, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();
        return array_column($rows, 'permiso_id');
    }

    public function guardarPermisosRol(int $rol_id, array $permiso_ids): bool
    {
        $rol_id = $this->sanitizeInt($rol_id);
        if (!$this->existeEnTabla('roles', $rol_id)) {
            throw new \InvalidArgumentException('El rol seleccionado no existe.');
        }
        if (count($permiso_ids) > 200) {
            throw new \InvalidArgumentException('Se superó el máximo de permisos permitidos.');
        }

        // Lista blanca de permisos existentes: los IDs se filtran contra la BD.
        $permiso_ids = array_values(array_filter($permiso_ids, fn($v) => is_int($v) || (is_string($v) && preg_match('/^\d+$/', trim($v)))));
        $permiso_ids = array_map('intval', $permiso_ids);
        $permiso_ids = array_values(array_unique($permiso_ids));

        $stmtIds = $this->getDb()->query("SELECT id, permisos FROM permisos");
        $filasPermisos = $stmtIds->fetchAll();

        // Mapas auxiliares para resolver nombres e identificar los permisos base.
        $nombresPorId = [];
        $idsPorNombre = [];
        foreach ($filasPermisos as $fila) {
            $id     = (int)$fila['id'];
            $nombre = (string)$fila['permisos'];
            $nombresPorId[$id]  = $nombre;
            $idsPorNombre[$nombre] = $id;
        }

        $permitidos = array_keys($nombresPorId);

        $permiso_ids = array_values(array_filter($permiso_ids, function (int $pid) use ($permitidos) {
            return $pid > 0 && in_array($pid, $permitidos, true);
        }));

        // Un permiso de acción ("modulo:verbo") no sirve de nada sin su
        // permiso base: el menú no muestra el módulo y las acciones se
        // deniegan. Se completa automáticamente para que la matriz guardada
        // sea siempre coherente, aunque el cliente no haya enviado la base.
        foreach ($permiso_ids as $pid) {
            $nombre = $nombresPorId[$pid] ?? '';
            $base   = Permisos::permisoBaseDe($nombre);
            if ($base === '' || $base === $nombre) {
                continue;
            }

            $baseId = $idsPorNombre[$base] ?? null;
            if ($baseId !== null) {
                $permiso_ids[] = $baseId;
            }
        }

        $permiso_ids = array_values(array_unique($permiso_ids));
        if (count($permiso_ids) > 200) {
            throw new \InvalidArgumentException('Se superó el máximo de permisos permitidos.');
        }

        $this->getDb()->beginTransaction();
        try {
            $stmt = $this->getDb()->prepare("DELETE FROM permisos_rol WHERE fk_rol = ?");
            $stmt->bindParam(1, $rol_id, PDO::PARAM_INT);
            $stmt->execute();
            if (!empty($permiso_ids)) {
                $sql = "INSERT INTO permisos_rol (fk_rol, fk_permiso) VALUES (?, ?)";
                $stmt = $this->getDb()->prepare($sql);
                $stmt->bindParam(1, $rol_id, PDO::PARAM_INT);
                foreach ($permiso_ids as $pid) {
                    $stmt->bindParam(2, $pid, PDO::PARAM_INT);
                    $stmt->execute();
                }
            }
            $this->getDb()->commit();
            return true;
        } catch (\Exception $e) {
            $this->getDb()->rollBack();
            Logger::error($e, 'Rol - actualizar permisos');
            return false;
        }
    }

    public function obtenerRoles(): array
    {
        $stmt = $this->getDb()->query("SELECT id, nombre_rol AS nombre FROM roles WHERE activo = 1 ORDER BY nombre_rol");
        return $stmt->fetchAll();
    }

    public function obtenerUsuarios(): array
    {
        $stmt = $this->getDb()->query("
            SELECT u.id, u.user_name AS username, u.nombre, u.apellido, u.email, u.estatus AS activo,
                   r.nombre_rol AS rol
            FROM usuarios u
            LEFT JOIN rol_usuarios ru ON u.fk_rol_usuario = ru.id
            LEFT JOIN roles r ON ru.fk_rol = r.id
            WHERE u.activo = 1
            ORDER BY u.nombre
        ");
        return $stmt->fetchAll();
    }

    public function asignarRolAUsuario(int $usuario_id, int $rol_id): bool
    {
        $usuario_id = $this->sanitizeInt($usuario_id);
        $rol_id = $this->sanitizeInt($rol_id);

        if (!$this->existeEnTabla('usuarios', $usuario_id)) {
            throw new \InvalidArgumentException('El usuario seleccionado no existe.');
        }
        if (!$this->existeEnTabla('roles', $rol_id)) {
            throw new \InvalidArgumentException('El rol seleccionado no existe.');
        }

        // usuarios.fk_rol_usuario referencia rol_usuarios.id (no roles.id).
        // Buscamos el rol_usuarios.id correspondiente al rol seleccionado.
        $stmt = $this->getDb()->prepare("SELECT ru.id, r.nombre_rol AS rol FROM rol_usuarios ru JOIN roles r ON r.id = ru.fk_rol WHERE ru.fk_rol = ? LIMIT 1");
        $stmt->bindParam(1, $rol_id, PDO::PARAM_INT);
        $stmt->execute();
        $rolUsuarios = $stmt->fetch();

        if (!$rolUsuarios) {
            throw new \InvalidArgumentException('El rol seleccionado no tiene una asignación válida.');
        }

        $rolUsuariosId = (int)$rolUsuarios['id'];

        $stmt = $this->getDb()->prepare("UPDATE usuarios SET fk_rol_usuario = ? WHERE id = ?");
        $stmt->bindParam(1, $rolUsuariosId, PDO::PARAM_INT);
        $stmt->bindParam(2, $usuario_id, PDO::PARAM_INT);
        return $stmt->execute();
    }

    public function existeNombreRol(string $nombre, int $excludeId = 0): bool
    {
        $nombre = $this->sanitizeString($nombre);
        if ($excludeId > 0) {
            $stmt = $this->getDb()->prepare("SELECT COUNT(*) AS total FROM roles WHERE nombre_rol = ? AND id != ?");
            $stmt->bindParam(1, $nombre, PDO::PARAM_STR);
            $stmt->bindParam(2, $excludeId, PDO::PARAM_INT);
            $stmt->execute();
        } else {
            $stmt = $this->getDb()->prepare("SELECT COUNT(*) AS total FROM roles WHERE nombre_rol = ?");
            $stmt->bindParam(1, $nombre, PDO::PARAM_STR);
            $stmt->execute();
        }
        return (int)$stmt->fetch()['total'] > 0;
    }

    public function totalRoles(): int
    {
        $stmt = $this->getDb()->query("SELECT COUNT(*) AS total FROM roles WHERE activo = 1");
        return (int)$stmt->fetch()['total'];
    }

    public function totalPermisos(): int
    {
        $stmt = $this->getDb()->query("SELECT COUNT(*) AS total FROM permisos");
        return (int)$stmt->fetch()['total'];
    }
}
