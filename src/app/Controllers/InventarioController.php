<?php

namespace App\Controllers;

use App\Core\Reglas;
use App\Core\Logger;
use App\Core\ValidationException;
use App\Core\Validator;
use App\Models\Inventario;

class InventarioController extends BaseController
{
    protected const MODELO = Inventario::class;

    /**
     * @return array<string,mixed>
     */
    public function index(): array
    {
        $model = $this->getModel();

        // La tabla se carga paginada vía AJAX (?action=dt), así que la vista
        // inicial solo necesita agregados, no el listado completo.
        return [
            'totalP'         => $this->seguro(fn() => $model->totalProductos(), 0),
            'critico'        => $this->seguro(fn() => $model->stockCritico(), 0),
            'bajo'           => $this->seguro(fn() => $model->stockBajo(), 0),
            'valor'          => $this->seguro(fn() => $model->valorTotalInventario(), 0),
            'totalProductos' => $this->seguro(fn() => $model->totalProductos(), 0),
        ];
    }

    public function handle(): void
    {
        header('Content-Type: application/json');

        $action = $this->get('action', '');

        try {
            match ($action) {
                'dt'                  => $this->setDataTable(),
                'listar'              => $this->setListar(),
                'kpis'                => $this->setKpis(),
                'categorias'          => $this->setCategorias(),
                'detalle'             => $this->setDetalle(),
                'buscar'              => $this->setBuscar(),
                'crear'               => $this->setCrear(),
                'actualizar'          => $this->setActualizar(),
                'eliminar'            => $this->setEliminar(),
                'crearCategoria'      => $this->setCrearCategoria(),
                'actualizarCategoria' => $this->setActualizarCategoria(),
                'eliminarCategoria'   => $this->setEliminarCategoria(),
                default               => $this->jsonError('La acción solicitada no es válida.', null, 400),
            };
        } catch (ValidationException $e) {
            $this->jsonValidationException($e);
        } catch (\PDOException $e) {
            Logger::error($e, 'Inventario - consulta SQL');
            $this->jsonError('No se pudo conectar con la base de datos. Intenta de nuevo.', null, 500);
        } catch (\InvalidArgumentException $e) {
            $this->jsonError($e->getMessage(), null, 400);
        } catch (\Exception $e) {
            Logger::error($e, 'Inventario');
            $this->jsonError('Ocurrió un error interno. Intenta de nuevo.', null, 500);
        }
    }

    /** Productos paginados para DataTables (server-side). */
    private function setDataTable(): void
    {
        $this->jsonSuccess($this->getModel()->listarDataTable($this->tablaDatos()));
    }

    private function setListar(): void
    {
        $productos = $this->getModel()->obtenerProductos();
        $this->jsonSuccess($productos);
    }

    private function setKpis(): void
    {
        $resumen = $this->getModel()->resumen();

        $this->setResult([
            'total'   => $resumen['total'],
            'critico' => $resumen['critico'],
            'bajo'    => $resumen['bajo'],
            'valor'   => $resumen['valor'],
        ]);
        $this->jsonSuccess($this->getResult());
    }

    private function setCategorias(): void
    {
        $categorias = $this->getModel()->obtenerCategorias();
        $this->jsonSuccess($categorias);
    }

    private function setDetalle(): void
    {
        $id = $this->normalizarCampo('id', $this->get('id'), ['label' => 'id', 'type' => 'entero', 'required' => false]);
        if (!$id) {
            $this->jsonError('El identificador no es válido.', null, 400);
            return;
        }
        $producto = $this->getModel()->obtenerProductoPorId($id);
        if ($producto) {
            $this->jsonSuccess($producto);
        } else {
            $this->jsonError('No se encontró el producto.', null, 404);
        }
    }

    private function setBuscar(): void
    {
        $termino = $this->normalizarCampo('termino', $this->get('termino', ''), ['label' => 'búsqueda', 'type' => 'busqueda']);
        if ($termino === '') {
            $productos = $this->getModel()->obtenerProductos();
        } else {
            $productos = $this->getModel()->buscarProductos($termino);
        }
        $this->jsonSuccess($productos);
    }

    private function setCrear(): void
    {
        if (!$this->csrfValido()) {
            $this->jsonError('La sesión o el formulario expiró. Recarga la página e intenta de nuevo.', null, 400);
            return;
        }

        $datos = $this->normalizar([
            'codigo'       => ['label' => 'código', 'type' => 'texto', 'required' => true, 'max' => 50, 'pattern' => Validator::patron('aplicacion.codigo_producto'), 'patternMessage' => 'El código del producto contiene caracteres no permitidos'],
            'nombre'       => ['label' => 'nombre', 'type' => 'texto', 'required' => true, 'min' => 2, 'max' => 100],
            'descripcion'  => Reglas::descripcion(1000),
            'categoria_id' => Reglas::id('categoría'),
            'stock'        => ['label' => 'stock', 'type' => 'entero', 'required' => true, 'min' => 0, 'max' => Validator::MAX_CANTIDAD],
            'stock_minimo' => ['label' => 'stock mínimo', 'type' => 'entero', 'required' => true, 'min' => 1],
            'costo_compra' => ['label' => 'costo de compra', 'type' => 'decimal', 'required' => false, 'min' => 0],
            'precio_venta' => ['label' => 'precio de venta', 'type' => 'decimal', 'required' => true, 'min' => 0.01],
        ]);

        $codigo       = $datos['codigo'];
        $nombre       = $datos['nombre'];
        $descripcion  = $datos['descripcion'];
        $categoria_id = $datos['categoria_id'];
        $stock        = $datos['stock'];
        $stock_minimo = $datos['stock_minimo'];
        $costo_compra = $datos['costo_compra'];
        $precio_venta = $datos['precio_venta'];

        if ($costo_compra > 0 && $precio_venta < $costo_compra) {
            $this->jsonError('El precio de venta no puede ser menor al costo de compra.', null, 400);
            return;
        }

        if ($this->getModel()->existeCodigo($codigo)) {
            $this->jsonError('Ya existe un producto registrado con ese código.', null, 400);
            return;
        }

        $resultado = $this->getModel()->crearProducto($codigo, $nombre, $categoria_id, $stock, $stock_minimo, $costo_compra, $precio_venta, $descripcion);
        if ($resultado) {
            $this->jsonSuccess(null, 'Producto creado exitosamente');
        } else {
            $this->jsonError('No se pudo crear el producto. Intenta de nuevo.', null, 400);
        }
    }

    private function setActualizar(): void
    {
        if (!$this->csrfValido()) {
            $this->jsonError('La sesión o el formulario expiró. Recarga la página e intenta de nuevo.', null, 400);
            return;
        }

        $datos = $this->normalizar([
            'id'           => Reglas::id('ID del producto'),
            'codigo'       => ['label' => 'código', 'type' => 'texto', 'required' => true, 'max' => 50, 'pattern' => Validator::patron('aplicacion.codigo_producto'), 'patternMessage' => 'El código del producto contiene caracteres no permitidos'],
            'nombre'       => ['label' => 'nombre', 'type' => 'texto', 'required' => true, 'min' => 2, 'max' => 100],
            'descripcion'  => Reglas::descripcion(1000),
            'categoria_id' => Reglas::id('categoría'),
            'stock'        => ['label' => 'stock', 'type' => 'entero', 'required' => true, 'min' => 0],
            'stock_minimo' => ['label' => 'stock mínimo', 'type' => 'entero', 'required' => true, 'min' => 1],
            'costo_compra' => ['label' => 'costo de compra', 'type' => 'decimal', 'required' => false, 'min' => 0],
            'precio_venta' => ['label' => 'precio de venta', 'type' => 'decimal', 'required' => true, 'min' => 0.01],
        ]);

        $id           = $datos['id'];
        $codigo       = $datos['codigo'];
        $nombre       = $datos['nombre'];
        $descripcion  = $datos['descripcion'];
        $categoria_id = $datos['categoria_id'];
        $stock        = $datos['stock'];
        $stock_minimo = $datos['stock_minimo'];
        $costo_compra = $datos['costo_compra'];
        $precio_venta = $datos['precio_venta'];

        if ($costo_compra > 0 && $precio_venta < $costo_compra) {
            $this->jsonError('El precio de venta no puede ser menor al costo de compra.', null, 400);
            return;
        }

        if ($this->getModel()->existeCodigo($codigo, $id)) {
            $this->jsonError('Ya existe otro producto registrado con ese código.', null, 400);
            return;
        }

        $resultado = $this->getModel()->actualizarProducto($id, $codigo, $nombre, $categoria_id, $stock, $stock_minimo, $costo_compra, $precio_venta, $descripcion);
        if ($resultado) {
            $this->jsonSuccess(null, 'Producto actualizado exitosamente');
        } else {
            $this->jsonError('No se pudo actualizar el producto. Intenta de nuevo.', null, 400);
        }
    }

    private function setEliminar(): void
    {
        if (!$this->csrfValido()) {
            $this->jsonError('La sesión o el formulario expiró. Recarga la página e intenta de nuevo.', null, 400);
            return;
        }

        $id = $this->idCampo('id', 'ID del producto');
        $resultado = $this->getModel()->eliminarProducto($id);
        if ($resultado) {
            $this->jsonSuccess(null, 'Producto eliminado exitosamente');
        } else {
            $this->jsonError('No se pudo eliminar el producto. Intenta de nuevo.', null, 400);
        }
    }

    private function setCrearCategoria(): void
    {
        if (!$this->csrfValido()) {
            $this->jsonError('La sesión o el formulario expiró. Recarga la página e intenta de nuevo.', null, 400);
            return;
        }

        $datos = $this->normalizar([
            'nombre' => ['label' => 'nombre de categoría', 'type' => 'texto', 'required' => true, 'min' => 2, 'max' => 100],
        ]);

        $nombre = $datos['nombre'];
        $resultado = $this->getModel()->crearCategoria($nombre);
        if ($resultado) {
            $this->jsonSuccess(null, 'Categoría creada exitosamente');
        } else {
            $this->jsonError('No se pudo crear la categoría. Intenta de nuevo.', null, 400);
        }
    }

    private function setActualizarCategoria(): void
    {
        if (!$this->csrfValido()) {
            $this->jsonError('La sesión o el formulario expiró. Recarga la página e intenta de nuevo.', null, 400);
            return;
        }

        $datos = $this->normalizar([
            'id'     => Reglas::id('ID de la categoría'),
            'nombre' => ['label' => 'nombre de categoría', 'type' => 'texto', 'required' => true, 'min' => 2, 'max' => 100],
        ]);

        $id     = $datos['id'];
        $nombre = $datos['nombre'];
        $resultado = $this->getModel()->actualizarCategoria($id, $nombre);
        if ($resultado) {
            $this->jsonSuccess(null, 'Categoría actualizada exitosamente');
        } else {
            $this->jsonError('No se pudo actualizar la categoría. Intenta de nuevo.', null, 400);
        }
    }

    private function setEliminarCategoria(): void
    {
        if (!$this->csrfValido()) {
            $this->jsonError('La sesión o el formulario expiró. Recarga la página e intenta de nuevo.', null, 400);
            return;
        }

        $id = $this->idCampo('id', 'ID de la categoría');
        $resultado = $this->getModel()->eliminarCategoria($id);
        if ($resultado) {
            $this->jsonSuccess(null, 'Categoría eliminada exitosamente');
        } else {
            $this->jsonError('No se pudo eliminar la categoría. Intenta de nuevo.', null, 400);
        }
    }
}
