<?php

namespace App\Models;

use App\Core\Model;
use PDO;

class Venta extends Model
{
    /**
     * Obtiene los productos disponibles para la venta (con stock > 0).
     *
     * @return array Lista de productos con precio de venta.
     */
    public function listarProductos(): array
    {
        $stmt = $this->getDb()->query("
            SELECT id, codigo, nombre, descripcion, stock, precio_venta
            FROM productos
            WHERE stock > 0 AND activo = 1
            ORDER BY nombre
        ");
        return $stmt->fetchAll();
    }

    /**
     * Registra una venta de forma transaccional: cliente (get-or-create),
     * orden de venta y líneas de venta, descontando el stock.
     *
     * @param array  $items     Lista de items: [['id' => int, 'cantidad' => int], ...].
     * @param string $ciudadano Nombre completo del cliente.
     * @param string $cedula    Cédula del cliente.
     * @param string $direccion Dirección del cliente (opcional).
     * @param string $telefono  Teléfono del cliente (opcional).
     * @param int    $usuarioId ID del usuario que registra la venta.
     * @return int|false        ID de la orden creada, o false si falla.
     */
    public function registrarVenta(array $items, string $ciudadano, string $cedula, string $direccion = '', string $telefono = '', int $usuarioId = 0): int|false
    {
        $ciudadano = $this->sanitizeString($ciudadano);
        $cedula    = $this->sanitizeString($cedula);
        $direccion = $this->sanitizeString($direccion);
        $telefono  = $this->sanitizeString($telefono);

        // Separa el nombre completo en nombre y apellido (máximo 2 partes)
        $nombre_partes = explode(' ', $ciudadano, 2);
        $nombre        = $nombre_partes[0];
        $apellido      = $nombre_partes[1] ?? '';

        try {
            $this->getDb()->beginTransaction();

            // 1. Obtener o crear el cliente (reutiliza el modelo centralizado)
            $cliente = new Cliente();
            $fk_cliente = $cliente->obtenerOCrearPorCedula($cedula, $nombre, $apellido, $direccion, $telefono);

            // 2. Crear la orden de venta
            $numero = 'V-' . date('YmdHis');
            $sql = "INSERT INTO orden_de_venta (numero_de_orden, fecha, fk_usuario, fk_cliente) VALUES (?, CURDATE(), ?, ?)";
            $stmt = $this->getDb()->prepare($sql);
            $stmt->bindParam(1, $numero, PDO::PARAM_STR);
            $stmt->bindParam(2, $usuarioId, PDO::PARAM_INT);
            $stmt->bindParam(3, $fk_cliente, PDO::PARAM_INT);
            $stmt->execute();
            $orden_id = (int)$this->getDb()->lastInsertId();

            // 3. Registrar las líneas de venta y descontar stock
            $sqlLinea = "INSERT INTO lineas_venta (cantidad, precio, fk_orden, fk_producto) VALUES (?, ?, ?, ?)";
            $stmtLinea = $this->getDb()->prepare($sqlLinea);
            $sqlStock = "UPDATE productos SET stock = stock - ? WHERE id = ? AND stock >= ?";
            $stmtStock = $this->getDb()->prepare($sqlStock);
            $sqlPrecio = "SELECT precio_venta, stock FROM productos WHERE id = ?";
            $stmtPrecio = $this->getDb()->prepare($sqlPrecio);

            foreach ($items as $item) {
                $productoId = (int)($item['id'] ?? 0);
                $cantidad   = (int)($item['cantidad'] ?? 0);

                // Precio y stock tomados de la base de datos (no del cliente)
                $stmtPrecio->bindParam(1, $productoId, PDO::PARAM_INT);
                $stmtPrecio->execute();
                $producto = $stmtPrecio->fetch();

                if (!$producto) {
                    throw new \InvalidArgumentException('No se encontró el producto.');
                }
                if ((int)$producto['stock'] < $cantidad) {
                    throw new \InvalidArgumentException('No hay stock suficiente para uno de los productos.');
                }

                $precio = (float)$producto['precio_venta'];

                $stmtLinea->bindParam(1, $cantidad, PDO::PARAM_INT);
                $stmtLinea->bindParam(2, $precio, PDO::PARAM_STR);
                $stmtLinea->bindParam(3, $orden_id, PDO::PARAM_INT);
                $stmtLinea->bindParam(4, $productoId, PDO::PARAM_INT);
                $stmtLinea->execute();

                $stmtStock->bindParam(1, $cantidad, PDO::PARAM_INT);
                $stmtStock->bindParam(2, $productoId, PDO::PARAM_INT);
                $stmtStock->bindParam(3, $cantidad, PDO::PARAM_INT);
                $stmtStock->execute();
            }

            $this->getDb()->commit();
            return $orden_id;
        } catch (\Throwable $e) {
            if ($this->getDb()->inTransaction()) {
                $this->getDb()->rollBack();
            }
            throw $e;
        }
    }
    /**
     * Obtiene los datos completos de una venta para generar factura/recibo.
     */
    public function obtenerFactura(int $ordenId): ?array
    {
        $ordenId = $this->sanitizeInt($ordenId);
        if ($ordenId <= 0) {
            return null;
        }

        $sql = "SELECT ov.id, ov.numero_de_orden, ov.fecha,
                       c.nombre, c.apellido, c.cedula, c.direccion, c.telefono,
                       u.user_name AS cajero
                FROM orden_de_venta ov
                INNER JOIN clientes c ON c.id = ov.fk_cliente
                LEFT JOIN usuarios u ON u.id = ov.fk_usuario
                WHERE ov.id = ? AND ov.activo = 1
                LIMIT 1";
        $stmt = $this->getDb()->prepare($sql);
        $stmt->bindParam(1, $ordenId, PDO::PARAM_INT);
        $stmt->execute();
        $venta = $stmt->fetch();

        if (!$venta) {
            return null;
        }

        $sqlLineas = "SELECT p.nombre AS producto, lv.cantidad, lv.precio,
                             (lv.cantidad * lv.precio) AS subtotal
                      FROM lineas_venta lv
                      INNER JOIN productos p ON p.id = lv.fk_producto
                      WHERE lv.fk_orden = ?
                      ORDER BY lv.id ASC";
        $stmtLineas = $this->getDb()->prepare($sqlLineas);
        $stmtLineas->bindParam(1, $ordenId, PDO::PARAM_INT);
        $stmtLineas->execute();
        $lineas = $stmtLineas->fetchAll();

        $total = 0.0;
        foreach ($lineas as &$linea) {
            $linea['cantidad'] = (int)$linea['cantidad'];
            $linea['precio'] = (float)$linea['precio'];
            $linea['subtotal'] = (float)$linea['subtotal'];
            $total += $linea['subtotal'];
        }
        unset($linea);

        $clienteNombre = trim(($venta['nombre'] ?? '') . ' ' . ($venta['apellido'] ?? ''));

        return [
            'id' => (int)$venta['id'],
            'numero' => $venta['numero_de_orden'],
            'fecha' => $venta['fecha'],
            'cliente' => [
                'nombre' => $clienteNombre,
                'cedula' => $venta['cedula'] ?? '',
                'direccion' => $venta['direccion'] ?? '',
                'telefono' => $venta['telefono'] ?? '',
            ],
            'cajero' => $venta['cajero'] ?? '',
            'items' => $lineas,
            'total' => $total,
        ];
    }
}