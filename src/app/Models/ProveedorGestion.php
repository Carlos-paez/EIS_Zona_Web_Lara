<?php

namespace App\Models;

use App\Core\DataTable;
use App\Core\Model;
use PDO;

class ProveedorGestion extends Model
{
    private int $id = 0;
    private string $rif = '';
    private string $nombre = '';
    private string $email = '';
    private string $telefono = '';

    public function getId(): int
    {
        return $this->id;
    }

    public function setId(int $id): void
    {
        $this->id = $this->sanitizeInt($id);
    }

    public function getRif(): string
    {
        return $this->rif;
    }

    public function setRif(string $rif): void
    {
        $this->rif = $this->sanitizeString($rif);
    }

    public function getNombre(): string
    {
        return $this->nombre;
    }

    public function setNombre(string $nombre): void
    {
        $this->nombre = $this->sanitizeString($nombre);
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function setEmail(string $email): void
    {
        $this->email = $this->sanitizeString($email);
    }

    public function getTelefono(): string
    {
        return $this->telefono;
    }

    public function setTelefono(string $telefono): void
    {
        $this->telefono = $this->sanitizeString($telefono);
    }

    public function toArray(): array
    {
        return [
            'id'       => $this->getId(),
            'rif'      => $this->getRif(),
            'nombre'   => $this->getNombre(),
            'email'    => $this->getEmail(),
            'telefono' => $this->getTelefono(),
        ];
    }

    public static function fromArray(array $data): self
    {
        $prov = new self();
        $prov->setId((int)($data['id'] ?? 0));
        $prov->setRif($data['rif'] ?? '');
        $prov->setNombre($data['nombre'] ?? '');
        $prov->setEmail($data['email'] ?? '');
        $prov->setTelefono($data['telefono'] ?? '');
        return $prov;
    }

    public function obtenerProveedores(): array
    {
        $stmt = $this->getDb()->query("SELECT id, rif, nombre, email, telefono FROM proveedores WHERE activo = 1 ORDER BY nombre");
        return $stmt->fetchAll();
    }

    /** Listado paginado de proveedores para DataTables (server-side). */
    public function listarDataTable(DataTable $tabla): array
    {
        return $tabla->responder(
            $this->getDb(),
            'FROM proveedores pr',
            'pr.activo = 1',
            [
                'pr.nombre',
                'pr.rif',
                'pr.email',
                'pr.telefono',
                'pr.id AS id',
            ],
            [
                0 => 'pr.nombre',
                1 => 'pr.rif',
                2 => 'pr.email',
                3 => 'pr.telefono',
            ],
            'pr.nombre ASC'
        );
    }

    public function obtenerProveedorPorId(int $id): array|false
    {
        $id = $this->sanitizeInt($id);
        $stmt = $this->getDb()->prepare("SELECT * FROM proveedores WHERE id = ? AND activo = 1");
        $stmt->bindParam(1, $id, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetch();
    }

    public function crearProveedor(string $rif, string $nombre, string $email, string $telefono): bool
    {
        $this->setRif($rif);
        $this->setNombre($nombre);
        $this->setEmail($email);
        $this->setTelefono($telefono);

        $sql = "INSERT INTO proveedores (rif, nombre, email, telefono) VALUES (?, ?, ?, ?)";
        $stmt = $this->getDb()->prepare($sql);
        $stmt->bindValue(1, $this->getRif(), PDO::PARAM_STR);
        $stmt->bindValue(2, $this->getNombre(), PDO::PARAM_STR);
        $stmt->bindValue(3, $this->getEmail(), PDO::PARAM_STR);
        $stmt->bindValue(4, $this->getTelefono(), PDO::PARAM_STR);
        return $stmt->execute();
    }

    public function actualizarProveedor(int $id, string $rif, string $nombre, string $email, string $telefono): bool
    {
        $this->setId($id);
        $this->setRif($rif);
        $this->setNombre($nombre);
        $this->setEmail($email);
        $this->setTelefono($telefono);

        $sql = "UPDATE proveedores SET rif = ?, nombre = ?, email = ?, telefono = ? WHERE id = ?";
        $stmt = $this->getDb()->prepare($sql);
        $stmt->bindValue(1, $this->getRif(), PDO::PARAM_STR);
        $stmt->bindValue(2, $this->getNombre(), PDO::PARAM_STR);
        $stmt->bindValue(3, $this->getEmail(), PDO::PARAM_STR);
        $stmt->bindValue(4, $this->getTelefono(), PDO::PARAM_STR);
        $stmt->bindValue(5, $this->getId(), PDO::PARAM_INT);
        return $stmt->execute();
    }

    public function eliminarProveedor(int $id): bool
    {
        $id = $this->sanitizeInt($id);
        $stmt = $this->getDb()->prepare("UPDATE proveedores SET activo = 0 WHERE id = ?");
        $stmt->bindParam(1, $id, PDO::PARAM_INT);
        return $stmt->execute();
    }

    public function totalProveedores(): int
    {
        $stmt = $this->getDb()->query("SELECT COUNT(*) AS total FROM proveedores WHERE activo = 1");
        return (int)$stmt->fetch()['total'];
    }

    public function existeRif(string $rif, int $excludeId = 0): bool
    {
        $rif = $this->sanitizeString($rif);
        if ($excludeId > 0) {
            $stmt = $this->getDb()->prepare("SELECT COUNT(*) AS total FROM proveedores WHERE rif = ? AND id != ?");
            $stmt->bindParam(1, $rif, PDO::PARAM_STR);
            $stmt->bindParam(2, $excludeId, PDO::PARAM_INT);
            $stmt->execute();
        } else {
            $stmt = $this->getDb()->prepare("SELECT COUNT(*) AS total FROM proveedores WHERE rif = ?");
            $stmt->bindParam(1, $rif, PDO::PARAM_STR);
            $stmt->execute();
        }
        return (int)$stmt->fetch()['total'] > 0;
    }
}
