<?php

namespace App\Models;

use App\Core\DataTable;
use App\Core\Model;
use PDO;

class Inventario extends Model
{
    private int $id = 0;
    private string $codigo = '';
    private string $nombre = '';
    private string $descripcion = '';
    private int $stock = 0;
    private int $stockMinimo = 5;
    private float $precioCompra = 0.0;
    private float $precioVenta = 0.0;
    private int $fkCategoria = 0;

    public function getId(): int
    {
        return $this->id;
    }

    public function setId(int $id): void
    {
        $this->id = $this->sanitizeInt($id);
    }

    public function getCodigo(): string
    {
        return $this->codigo;
    }

    public function setCodigo(string $codigo): void
    {
        $this->codigo = $this->sanitizeString($codigo);
    }

    public function getNombre(): string
    {
        return $this->nombre;
    }

    public function setNombre(string $nombre): void
    {
        $this->nombre = $this->sanitizeString($nombre);
    }

    public function getDescripcion(): string
    {
        return $this->descripcion;
    }

    public function setDescripcion(string $descripcion): void
    {
        $this->descripcion = $this->sanitizeString($descripcion);
    }

    public function getStock(): int
    {
        return $this->stock;
    }

    public function setStock(int $stock): void
    {
        $this->stock = $this->sanitizeInt($stock);
    }

    public function getStockMinimo(): int
    {
        return $this->stockMinimo;
    }

    public function setStockMinimo(int $stockMinimo): void
    {
        $this->stockMinimo = $this->sanitizeInt($stockMinimo);
    }

    public function getPrecioCompra(): float
    {
        return $this->precioCompra;
    }

    public function setPrecioCompra(float $precioCompra): void
    {
        $this->precioCompra = $this->sanitizeFloat($precioCompra);
    }

    public function getPrecioVenta(): float
    {
        return $this->precioVenta;
    }

    public function setPrecioVenta(float $precioVenta): void
    {
        $this->precioVenta = $this->sanitizeFloat($precioVenta);
    }

    public function getFkCategoria(): int
    {
        return $this->fkCategoria;
    }

    public function setFkCategoria(int $fkCategoria): void
    {
        $this->fkCategoria = $this->sanitizeInt($fkCategoria);
    }

    public function toArray(): array
    {
        return [
            'id'              => $this->getId(),
            'codigo'          => $this->getCodigo(),
            'nombre'          => $this->getNombre(),
            'descripcion'     => $this->getDescripcion(),
            'stock'           => $this->getStock(),
            'stock_minimo'    => $this->getStockMinimo(),
            'precio_compra'   => $this->getPrecioCompra(),
            'precio_venta'    => $this->getPrecioVenta(),
            'fk_categoria'    => $this->getFkCategoria(),
        ];
    }

    public static function fromArray(array $data): self
    {
        $p = new self();
        $p->setId((int)($data['id'] ?? 0));
        $p->setCodigo($data['codigo'] ?? '');
        $p->setNombre($data['nombre'] ?? '');
        $p->setDescripcion($data['descripcion'] ?? '');
        $p->setStock((int)($data['stock'] ?? 0));
        $p->setStockMinimo((int)($data['stock_minimo'] ?? 5));
        $p->setPrecioCompra((float)($data['precio_compra'] ?? 0));
        $p->setPrecioVenta((float)($data['precio_venta'] ?? 0));
        $p->setFkCategoria((int)($data['fk_categoria'] ?? 0));
        return $p;
    }

    public function crearProducto(string $codigo, string $nombre, int $fk_categoria, int $stock, int $stock_minimo, float $precio_compra, float $precio_venta, string $descripcion = ''): bool
    {
        $this->setCodigo($codigo);
        $this->setNombre($nombre);
        $this->setFkCategoria($fk_categoria);
        $this->setStock($stock);
        $this->setStockMinimo($stock_minimo);
        $this->setPrecioCompra($precio_compra);
        $this->setPrecioVenta($precio_venta);
        $this->setDescripcion($descripcion);

        if (!$this->existeCategoria($this->getFkCategoria())) {
            throw new \InvalidArgumentException('La categoría seleccionada no existe.');
        }

        $sql = "INSERT INTO productos (codigo, nombre, descripcion, stock, stock_minimo, precio_compra, precio_venta, fk_categoria, fecha_creacion, fecha_actualizacion) VALUES (?, ?, ?, ?, ?, ?, ?, ?, CURDATE(), CURDATE())";
        $stmt = $this->getDb()->prepare($sql);
        $stmt->bindValue(1, $this->getCodigo(), PDO::PARAM_STR);
        $stmt->bindValue(2, $this->getNombre(), PDO::PARAM_STR);
        $stmt->bindValue(3, $this->getDescripcion(), PDO::PARAM_STR);
        $stmt->bindValue(4, $this->getStock(), PDO::PARAM_INT);
        $stmt->bindValue(5, $this->getStockMinimo(), PDO::PARAM_INT);
        $stmt->bindValue(6, $this->getPrecioCompra(), PDO::PARAM_STR);
        $stmt->bindValue(7, $this->getPrecioVenta(), PDO::PARAM_STR);
        $stmt->bindValue(8, $this->getFkCategoria(), PDO::PARAM_INT);
        return $stmt->execute();
    }

    public function obtenerProductos(): array
    {
        $stmt = $this->getDb()->query("
            SELECT p.id, p.codigo, p.nombre, p.descripcion, p.stock, p.stock_minimo,
                   p.precio_compra, p.precio_venta, p.fecha_creacion, p.fecha_actualizacion,
                   p.fk_categoria AS categoria_id,
                   c.nombre_categoria AS categoria
            FROM productos p
            LEFT JOIN categoria c ON p.fk_categoria = c.id
            WHERE p.activo = 1
            ORDER BY p.nombre
        ");
        return $stmt->fetchAll();
    }

    /**
     * Productos paginados para DataTables. La columna "Estado" se calcula
     * en SQL para que el filtro del frontend se aplique en el servidor.
     */
    public function listarDataTable(DataTable $tabla): array
    {
        $estado = "CASE WHEN p.stock <= 0 THEN 'Sin stock' "
            . "WHEN p.stock <= p.stock_minimo THEN 'Crítico' ELSE 'OK' END";

        return $tabla->responder(
            $this->getDb(),
            'FROM productos p LEFT JOIN categoria c ON p.fk_categoria = c.id',
            'p.activo = 1',
            [
                'p.nombre',
                'p.codigo',
                'p.precio_venta',
                'p.stock',
                $estado . ' AS estado',
                'p.id AS id',
                'p.stock_minimo AS stock_minimo',
                'c.nombre_categoria AS categoria',
            ],
            [
                0 => 'p.nombre',
                1 => 'p.codigo',
                // El <select> envía valores en minúscula ("ok", "crítico",
                // "sin stock"); se normaliza para que la comparación exacta
                // no dependa de la colación de la base de datos.
                4 => 'LOWER(' . $estado . ')',
                6 => 'c.nombre_categoria',
            ],
            'p.nombre ASC, p.id ASC'
        );
    }

    public function obtenerProductoPorId(int $id): array|false
    {
        $id = $this->sanitizeInt($id);
        $sql = "
            SELECT p.id, p.codigo, p.nombre, p.descripcion, p.stock, p.stock_minimo,
                   p.precio_compra AS costo_compra, p.precio_venta,
                   p.fecha_creacion, p.fecha_actualizacion,
                   p.fk_categoria AS categoria_id,
                   c.nombre_categoria AS categoria
            FROM productos p
            LEFT JOIN categoria c ON p.fk_categoria = c.id
            WHERE p.id = ? AND p.activo = 1
        ";
        $stmt = $this->getDb()->prepare($sql);
        $stmt->bindParam(1, $id, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetch();
    }

    public function buscarProductos(string $termino): array
    {
        $termino = $this->sanitizeString($termino);
        $sql = "
            SELECT p.id, p.codigo, p.nombre, p.descripcion, p.stock, p.stock_minimo,
                   p.precio_compra, p.precio_venta, p.fecha_creacion, p.fecha_actualizacion,
                   p.fk_categoria AS categoria_id,
                   c.nombre_categoria AS categoria
            FROM productos p
            LEFT JOIN categoria c ON p.fk_categoria = c.id
            WHERE p.activo = 1 AND (p.nombre LIKE ? OR p.codigo LIKE ?)
            ORDER BY p.nombre
        ";
        $stmt = $this->getDb()->prepare($sql);
        $buscar = "%$termino%";
        $stmt->bindParam(1, $buscar, PDO::PARAM_STR);
        $stmt->bindParam(2, $buscar, PDO::PARAM_STR);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function actualizarProducto(int $id, string $codigo, string $nombre, int $fk_categoria, int $stock, int $stock_minimo, float $precio_compra, float $precio_venta, string $descripcion = ''): bool
    {
        $this->setId($id);
        $this->setCodigo($codigo);
        $this->setNombre($nombre);
        $this->setFkCategoria($fk_categoria);
        $this->setStock($stock);
        $this->setStockMinimo($stock_minimo);
        $this->setPrecioCompra($precio_compra);
        $this->setPrecioVenta($precio_venta);
        $this->setDescripcion($descripcion);

        if (!$this->existeCategoria($this->getFkCategoria())) {
            throw new \InvalidArgumentException('La categoría seleccionada no existe.');
        }

        $sql = "UPDATE productos SET codigo = ?, nombre = ?, descripcion = ?, stock = ?, stock_minimo = ?, precio_compra = ?, precio_venta = ?, fk_categoria = ?, fecha_actualizacion = CURDATE() WHERE id = ?";
        $stmt = $this->getDb()->prepare($sql);
        $stmt->bindValue(1, $this->getCodigo(), PDO::PARAM_STR);
        $stmt->bindValue(2, $this->getNombre(), PDO::PARAM_STR);
        $stmt->bindValue(3, $this->getDescripcion(), PDO::PARAM_STR);
        $stmt->bindValue(4, $this->getStock(), PDO::PARAM_INT);
        $stmt->bindValue(5, $this->getStockMinimo(), PDO::PARAM_INT);
        $stmt->bindValue(6, $this->getPrecioCompra(), PDO::PARAM_STR);
        $stmt->bindValue(7, $this->getPrecioVenta(), PDO::PARAM_STR);
        $stmt->bindValue(8, $this->getFkCategoria(), PDO::PARAM_INT);
        $stmt->bindValue(9, $this->getId(), PDO::PARAM_INT);
        return $stmt->execute();
    }

    public function eliminarProducto(int $id): bool
    {
        $id = $this->sanitizeInt($id);
        $sql = "UPDATE productos SET activo = 0 WHERE id = ?";
        $stmt = $this->getDb()->prepare($sql);
        $stmt->bindParam(1, $id, PDO::PARAM_INT);
        return $stmt->execute();
    }

    public function totalProductos(): int
    {
        $stmt = $this->getDb()->query("SELECT COUNT(*) AS total FROM productos WHERE activo = 1");
        return (int)$stmt->fetch()['total'];
    }

    public function stockCritico(): int
    {
        $stmt = $this->getDb()->query("SELECT COUNT(*) AS total FROM productos WHERE stock <= 0 AND activo = 1");
        return (int)$stmt->fetch()['total'];
    }

    public function stockBajo(): int
    {
        $stmt = $this->getDb()->query("SELECT COUNT(*) AS total FROM productos WHERE stock > 0 AND stock <= stock_minimo AND activo = 1");
        return (int)$stmt->fetch()['total'];
    }

    public function valorTotalInventario(): float
    {
        $stmt = $this->getDb()->query("SELECT SUM(stock * precio_venta) AS total FROM productos WHERE activo = 1");
        $fila = $stmt->fetch();
        return $fila['total'] ? (float)$fila['total'] : 0.0;
    }

    /**
     * Resumen de inventario en una sola consulta, con los mismos tipos que
     * devolvían los métodos separados.
     *
     * @return array{total:int,critico:int,bajo:int,valor:float}
     */
    public function resumen(): array
    {
        $stmt = $this->getDb()->query("
            SELECT COUNT(*) AS total,
                   SUM(CASE WHEN stock <= 0 THEN 1 ELSE 0 END) AS critico,
                   SUM(CASE WHEN stock > 0 AND stock <= stock_minimo THEN 1 ELSE 0 END) AS bajo,
                   SUM(stock * precio_venta) AS valor
            FROM productos
            WHERE activo = 1
        ");
        $fila = $stmt->fetch();

        return [
            'total'   => (int)($fila['total'] ?? 0),
            'critico' => (int)($fila['critico'] ?? 0),
            'bajo'    => (int)($fila['bajo'] ?? 0),
            'valor'   => (float)($fila['valor'] ?? 0),
        ];
    }

    public function obtenerCategorias(): array
    {
        $stmt = $this->getDb()->query("SELECT id, nombre_categoria AS nombre FROM categoria WHERE activo = 1 ORDER BY nombre_categoria");
        return $stmt->fetchAll();
    }

    public function crearCategoria(string $nombre): bool
    {
        $nombre = $this->sanitizeString($nombre);
        $sql = "INSERT INTO categoria (nombre_categoria) VALUES (?)";
        $stmt = $this->getDb()->prepare($sql);
        $stmt->bindParam(1, $nombre, PDO::PARAM_STR);
        return $stmt->execute();
    }

    public function actualizarCategoria(int $id, string $nombre): bool
    {
        $id = $this->sanitizeInt($id);
        $nombre = $this->sanitizeString($nombre);
        $sql = "UPDATE categoria SET nombre_categoria = ? WHERE id = ?";
        $stmt = $this->getDb()->prepare($sql);
        $stmt->bindParam(1, $nombre, PDO::PARAM_STR);
        $stmt->bindParam(2, $id, PDO::PARAM_INT);
        return $stmt->execute();
    }

    public function eliminarCategoria(int $id): bool
    {
        $id = $this->sanitizeInt($id);
        $sql = "UPDATE categoria SET activo = 0 WHERE id = ?";
        $stmt = $this->getDb()->prepare($sql);
        $stmt->bindParam(1, $id, PDO::PARAM_INT);
        return $stmt->execute();
    }

    public function existeCodigo(string $codigo, int $excludeId = 0): bool
    {
        $codigo = $this->sanitizeString($codigo);
        if ($excludeId > 0) {
            $stmt = $this->getDb()->prepare("SELECT COUNT(*) AS total FROM productos WHERE codigo = ? AND id != ?");
            $stmt->bindParam(1, $codigo, PDO::PARAM_STR);
            $stmt->bindParam(2, $excludeId, PDO::PARAM_INT);
            $stmt->execute();
        } else {
            $stmt = $this->getDb()->prepare("SELECT COUNT(*) AS total FROM productos WHERE codigo = ?");
            $stmt->bindParam(1, $codigo, PDO::PARAM_STR);
            $stmt->execute();
        }
        return (int)$stmt->fetch()['total'] > 0;
    }

    public function existeCategoria(int $id): bool
    {
        $id = $this->sanitizeInt($id);
        $stmt = $this->getDb()->prepare("SELECT COUNT(*) AS total FROM categoria WHERE id = ?");
        $stmt->bindParam(1, $id, PDO::PARAM_INT);
        $stmt->execute();
        return (int)$stmt->fetch()['total'] > 0;
    }
}
