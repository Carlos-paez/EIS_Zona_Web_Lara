<?php

namespace App\Models;

use App\Core\DataTable;
use App\Core\Model;
use PDO;

class Cliente extends Model
{
    private int $id = 0;
    private string $cedula = '';
    private string $nombre = '';
    private string $apellido = '';
    private string $direccion = '';
    private string $telefono = '';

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
        $this->setApellidoOpcional($apellido);
    }

    /**
     * Asigna el apellido permitiendo el valor vacío.
     * Se usa cuando el cliente se reutiliza desde otros módulos y el
     * apellido es opcional, sin relajar la validación del CRUD principal.
     */
    public function setApellidoOpcional(string $apellido): void
    {
        $this->apellido = $this->sanitizeString($apellido);
    }

    public function getDireccion(): string
    {
        return $this->direccion;
    }

    public function setDireccion(string $direccion): void
    {
        $this->direccion = $this->sanitizeString($direccion);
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
            'id'        => $this->getId(),
            'cedula'    => $this->getCedula(),
            'nombre'    => $this->getNombre(),
            'apellido'  => $this->getApellido(),
            'direccion' => $this->getDireccion(),
            'telefono'  => $this->getTelefono(),
        ];
    }

    public static function fromArray(array $data): self
    {
        $cliente = new self();
        $cliente->setId((int)($data['id'] ?? 0));
        $cliente->setCedula($data['cedula'] ?? '');
        $cliente->setNombre($data['nombre'] ?? '');
        $cliente->setApellido($data['apellido'] ?? '');
        $cliente->setDireccion($data['direccion'] ?? '');
        $cliente->setTelefono($data['telefono'] ?? '');
        return $cliente;
    }

    public function obtenerClientes(): array
    {
        $stmt = $this->getDb()->query("SELECT id, cedula, nombre, apellido, direccion, telefono FROM clientes WHERE activo = 1 ORDER BY nombre");
        return $stmt->fetchAll();
    }

    /**
     * Listado paginado para DataTables (server-side). Las columnas
     * buscables y ordenables se declaran aquí, nunca llegan del cliente.
     */
    public function listarDataTable(DataTable $tabla): array
    {
        return $tabla->responder(
            $this->getDb(),
            'FROM clientes c',
            'c.activo = 1',
            [
                'c.id',
                'c.cedula',
                'c.nombre',
                'c.apellido',
                'c.direccion',
                'c.telefono',
            ],
            [
                1 => 'c.cedula',
                2 => 'c.nombre',
                3 => 'c.apellido',
                4 => 'c.direccion',
                5 => 'c.telefono',
            ],
            'c.nombre ASC, c.id ASC'
        );
    }

    public function obtenerClientePorId(int $id): array|false
    {
        $id = $this->sanitizeInt($id);
        $stmt = $this->getDb()->prepare("SELECT * FROM clientes WHERE id = ? AND activo = 1");
        $stmt->bindParam(1, $id, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetch();
    }

    public function obtenerClientePorCedula(string $cedula): array|false
    {
        $cedula = $this->sanitizeString($cedula);
        $stmt = $this->getDb()->prepare("SELECT * FROM clientes WHERE cedula = ? AND activo = 1");
        $stmt->bindParam(1, $cedula, PDO::PARAM_STR);
        $stmt->execute();
        return $stmt->fetch();
    }

    /**
     * Obtiene o crea un cliente por su cédula de forma segura y validada.
     * Pensado para que los módulos relacionados (asesorías, ventas, cybercafé)
     * reutilicen la data de clientes sin duplicar lógica ni saltarse la validación.
     *
     * - Si el cliente ya existe, actualiza únicamente los campos no vacíos
     *   recibidos (nombre, apellido, dirección, teléfono).
     * - Si no existe, lo crea y retorna su ID.
     *
     * @param string $cedula    Cédula del cliente (obligatoria, 5-20 caracteres).
     * @param string $nombre    Nombre del cliente (obligatorio, 2-100 caracteres).
     * @param string $apellido  Apellido del cliente (opcional).
     * @param string $direccion Dirección del cliente (opcional).
     * @param string $telefono  Teléfono del cliente (opcional).
     * @return int              ID del cliente existente o recién creado.
     */
    public function obtenerOCrearPorCedula(string $cedula, string $nombre, string $apellido = '', string $direccion = '', string $telefono = ''): int
    {
        // Encapsulación: se cargan los valores mediante setters con validación.
        // Los campos opcionales se asignan siempre para no heredar estado
        // de llamadas anteriores sobre la misma instancia.
        $this->setCedula($cedula);
        $this->setNombre($nombre);
        $this->setApellidoOpcional($apellido);
        $this->setDireccion($direccion);
        $this->setTelefono($telefono);

        $stmt = $this->getDb()->prepare("SELECT id, nombre, apellido, direccion, telefono FROM clientes WHERE cedula = ?");
        $stmt->bindValue(1, $this->getCedula(), PDO::PARAM_STR);
        $stmt->execute();
        $cliente = $stmt->fetch();

        if ($cliente) {
            $id = (int)$cliente['id'];

            // Solo modifica los campos que el módulo relacionado envía no vacíos
            $nuevoNombre    = $this->getNombre();
            $nuevoApellido  = $this->getApellido() !== '' ? $this->getApellido() : (string)$cliente['apellido'];
            $nuevaDireccion = $this->getDireccion() !== '' ? $this->getDireccion() : (string)$cliente['direccion'];
            $nuevoTelefono  = $this->getTelefono() !== '' ? $this->getTelefono() : (string)$cliente['telefono'];

            if (
                $nuevoNombre !== $cliente['nombre']
                || $nuevoApellido !== $cliente['apellido']
                || $nuevaDireccion !== $cliente['direccion']
                || $nuevoTelefono !== $cliente['telefono']
            ) {
                $stmt = $this->getDb()->prepare("UPDATE clientes SET nombre = ?, apellido = ?, direccion = ?, telefono = ? WHERE id = ?");
                $stmt->bindParam(1, $nuevoNombre, PDO::PARAM_STR);
                $stmt->bindParam(2, $nuevoApellido, PDO::PARAM_STR);
                $stmt->bindParam(3, $nuevaDireccion, PDO::PARAM_STR);
                $stmt->bindParam(4, $nuevoTelefono, PDO::PARAM_STR);
                $stmt->bindParam(5, $id, PDO::PARAM_INT);
                $stmt->execute();
            }

            return $id;
        }

        $sql = "INSERT INTO clientes (cedula, nombre, apellido, direccion, telefono) VALUES (?, ?, ?, ?, ?)";
        $stmt = $this->getDb()->prepare($sql);
        $stmt->bindValue(1, $this->getCedula(), PDO::PARAM_STR);
        $stmt->bindValue(2, $this->getNombre(), PDO::PARAM_STR);
        $stmt->bindValue(3, $this->getApellido(), PDO::PARAM_STR);
        $stmt->bindValue(4, $this->getDireccion(), PDO::PARAM_STR);
        $stmt->bindValue(5, $this->getTelefono(), PDO::PARAM_STR);
        $stmt->execute();
        return (int)$this->getDb()->lastInsertId();
    }

    public function crearCliente(string $cedula, string $nombre, string $apellido, string $direccion, string $telefono): bool
    {
        $this->setCedula($cedula);
        $this->setNombre($nombre);
        $this->setApellido($apellido);
        $this->setDireccion($direccion);
        $this->setTelefono($telefono);

        $sql = "INSERT INTO clientes (cedula, nombre, apellido, direccion, telefono) VALUES (?, ?, ?, ?, ?)";
        $stmt = $this->getDb()->prepare($sql);
        $stmt->bindValue(1, $this->getCedula(), PDO::PARAM_STR);
        $stmt->bindValue(2, $this->getNombre(), PDO::PARAM_STR);
        $stmt->bindValue(3, $this->getApellido(), PDO::PARAM_STR);
        $stmt->bindValue(4, $this->getDireccion(), PDO::PARAM_STR);
        $stmt->bindValue(5, $this->getTelefono(), PDO::PARAM_STR);
        return $stmt->execute();
    }

    public function actualizarCliente(int $id, string $cedula, string $nombre, string $apellido, string $direccion, string $telefono): bool
    {
        $this->setId($id);
        $this->setCedula($cedula);
        $this->setNombre($nombre);
        $this->setApellido($apellido);
        $this->setDireccion($direccion);
        $this->setTelefono($telefono);

        $sql = "UPDATE clientes SET cedula = ?, nombre = ?, apellido = ?, direccion = ?, telefono = ? WHERE id = ?";
        $stmt = $this->getDb()->prepare($sql);
        $stmt->bindValue(1, $this->getCedula(), PDO::PARAM_STR);
        $stmt->bindValue(2, $this->getNombre(), PDO::PARAM_STR);
        $stmt->bindValue(3, $this->getApellido(), PDO::PARAM_STR);
        $stmt->bindValue(4, $this->getDireccion(), PDO::PARAM_STR);
        $stmt->bindValue(5, $this->getTelefono(), PDO::PARAM_STR);
        $stmt->bindValue(6, $this->getId(), PDO::PARAM_INT);
        return $stmt->execute();
    }

    public function eliminarCliente(int $id): bool
    {
        $id = $this->sanitizeInt($id);
        $stmt = $this->getDb()->prepare("UPDATE clientes SET activo = 0 WHERE id = ?");
        $stmt->bindParam(1, $id, PDO::PARAM_INT);
        return $stmt->execute();
    }

    public function totalClientes(): int
    {
        $stmt = $this->getDb()->query("SELECT COUNT(*) AS total FROM clientes WHERE activo = 1");
        return (int)$stmt->fetch()['total'];
    }

    public function existeCedula(string $cedula, int $excludeId = 0): bool
    {
        $cedula = $this->sanitizeString($cedula);
        if ($excludeId > 0) {
            $stmt = $this->getDb()->prepare("SELECT COUNT(*) AS total FROM clientes WHERE cedula = ? AND id != ?");
            $stmt->bindParam(1, $cedula, PDO::PARAM_STR);
            $stmt->bindParam(2, $excludeId, PDO::PARAM_INT);
            $stmt->execute();
        } else {
            $stmt = $this->getDb()->prepare("SELECT COUNT(*) AS total FROM clientes WHERE cedula = ?");
            $stmt->bindParam(1, $cedula, PDO::PARAM_STR);
            $stmt->execute();
        }
        return (int)$stmt->fetch()['total'] > 0;
    }
}
