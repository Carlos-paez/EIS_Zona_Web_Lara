<?php

namespace App\Controllers;

use App\Core\Logger;
use App\Core\Router;
use App\Core\ValidationException;
use App\Core\Validator;
use App\Models\Inventario;

class InventarioController extends BaseController
{
    private Inventario $model;

    public function __construct()
    {
        $this->setModel(new Inventario());
    }

    public function getModel(): Inventario
    {
        return $this->model;
    }

    public function setModel(Inventario $model): self
    {
        $this->model = $model;
        return $this;
    }

    /**
     * @return array<string,mixed>
     */
    public function index(): array
    {
        $model     = $this->getModel();
        $productos = $this->seguro(fn() => $model->obtenerProductos(), []);

        return [
            'productos'      => $productos,
            'totalP'         => $this->seguro(fn() => $model->totalProductos(), 0),
            'critico'        => $this->seguro(fn() => $model->stockCritico(), 0),
            'bajo'           => $this->seguro(fn() => $model->stockBajo(), 0),
            'valor'          => $this->seguro(fn() => $model->valorTotalInventario(), 0),
            'totalProductos' => count($productos),
        ];
    }

    public function handle(): void
    {
        header('Content-Type: application/json');

        $this->cargarRequest();

        $action = $this->get('action', '');

        try {
            match ($action) {
                'listar'              => $this->setListar(),
                'kpis'                => $this->setKpis(),
                'categorias'          => $this->setCategorias(),
                'detalle'             => $this->setDetalle($this->get('id')),
                'buscar'              => $this->setBuscar($this->get('termino', '')),
                'crear'               => $this->setCrear($this->getAll()),
                'actualizar'          => $this->setActualizar($this->getAll()),
                'eliminar'            => $this->setEliminar($this->get('id'), $this->get('csrf_token')),
                'crearCategoria'      => $this->setCrearCategoria($this->getAll()),
                'actualizarCategoria' => $this->setActualizarCategoria($this->getAll()),
                'eliminarCategoria'   => $this->setEliminarCategoria($this->get('id'), $this->get('csrf_token')),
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

    private function setListar(): void
    {
        $productos = $this->getModel()->obtenerProductos();
        $this->jsonSuccess($productos);
    }

    private function setKpis(): void
    {
        $this->setResult([
            'total'   => $this->getModel()->totalProductos(),
            'critico' => $this->getModel()->stockCritico(),
            'bajo'    => $this->getModel()->stockBajo(),
            'valor'   => $this->getModel()->valorTotalInventario(),
        ]);
        $this->jsonSuccess($this->getResult());
    }

    private function setCategorias(): void
    {
        $categorias = $this->getModel()->obtenerCategorias();
        $this->jsonSuccess($categorias);
    }

    private function setDetalle(mixed $id): void
    {
        $id = Validator::entero($id, 'id', ['required' => false]);
        $this->set('id', $id);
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

    private function setBuscar(mixed $termino): void
    {
        $termino = Validator::busqueda($termino ?? '', 'búsqueda');
        $this->set('termino', $termino);
        if ($termino === '') {
            $productos = $this->getModel()->obtenerProductos();
        } else {
            $productos = $this->getModel()->buscarProductos($termino);
        }
        $this->jsonSuccess($productos);
    }

    private function setCrear(array $datosEntrada): void
    {
        if (!Router::verifyCsrfToken($datosEntrada['csrf_token'] ?? null)) {
            $this->jsonError('La sesión o el formulario expiró. Recarga la página e intenta de nuevo.', null, 400);
            return;
        }

        $datos = $this->validarCampos([
            'codigo'       => ['label' => 'código', 'type' => 'texto', 'required' => true, 'max' => 50, 'pattern' => Validator::patron('aplicacion.codigo_producto'), 'patternMessage' => 'El código del producto contiene caracteres no permitidos'],
            'nombre'       => ['label' => 'nombre', 'type' => 'texto', 'required' => true, 'min' => 2, 'max' => 100],
            'descripcion'  => ['label' => 'descripción', 'type' => 'texto', 'required' => false, 'max' => 1000, 'pattern' => Validator::patron('aplicacion.descripcion'), 'patternMessage' => 'La descripción contiene caracteres no permitidos'],
            'categoria_id' => ['label' => 'categoría', 'type' => 'id'],
            'stock'        => ['label' => 'stock', 'type' => 'entero', 'required' => true, 'min' => 0, 'max' => Validator::MAX_CANTIDAD],
            'stock_minimo' => ['label' => 'stock mínimo', 'type' => 'entero', 'required' => true, 'min' => 1],
            'costo_compra' => ['label' => 'costo de compra', 'type' => 'decimal', 'required' => false, 'min' => 0],
            'precio_venta' => ['label' => 'precio de venta', 'type' => 'decimal', 'required' => true, 'min' => 0.01],
        ], $datosEntrada);

        $codigo       = $datos['codigo'];
        $nombre       = $datos['nombre'];
        $descripcion  = $datos['descripcion'];
        $categoria_id = $datos['categoria_id'];
        $stock        = $datos['stock'];
        $stock_minimo = $datos['stock_minimo'];
        $costo_compra = $datos['costo_compra'];
        $precio_venta = $datos['precio_venta'];

        $this->set('codigo', $codigo)
            ->set('nombre', $nombre)
            ->set('descripcion', $descripcion)
            ->set('categoria_id', $categoria_id)
            ->set('stock', $stock)
            ->set('stock_minimo', $stock_minimo)
            ->set('costo_compra', $costo_compra)
            ->set('precio_venta', $precio_venta);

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

    private function setActualizar(array $datosEntrada): void
    {
        if (!Router::verifyCsrfToken($datosEntrada['csrf_token'] ?? null)) {
            $this->jsonError('La sesión o el formulario expiró. Recarga la página e intenta de nuevo.', null, 400);
            return;
        }

        $datos = $this->validarCampos([
            'id'           => ['label' => 'ID del producto', 'type' => 'id'],
            'codigo'       => ['label' => 'código', 'type' => 'texto', 'required' => true, 'max' => 50, 'pattern' => Validator::patron('aplicacion.codigo_producto'), 'patternMessage' => 'El código del producto contiene caracteres no permitidos'],
            'nombre'       => ['label' => 'nombre', 'type' => 'texto', 'required' => true, 'min' => 2, 'max' => 100],
            'descripcion'  => ['label' => 'descripción', 'type' => 'texto', 'required' => false, 'max' => 1000, 'pattern' => Validator::patron('aplicacion.descripcion'), 'patternMessage' => 'La descripción contiene caracteres no permitidos'],
            'categoria_id' => ['label' => 'categoría', 'type' => 'id'],
            'stock'        => ['label' => 'stock', 'type' => 'entero', 'required' => true, 'min' => 0],
            'stock_minimo' => ['label' => 'stock mínimo', 'type' => 'entero', 'required' => true, 'min' => 1],
            'costo_compra' => ['label' => 'costo de compra', 'type' => 'decimal', 'required' => false, 'min' => 0],
            'precio_venta' => ['label' => 'precio de venta', 'type' => 'decimal', 'required' => true, 'min' => 0.01],
        ], $datosEntrada);

        $id           = $datos['id'];
        $codigo       = $datos['codigo'];
        $nombre       = $datos['nombre'];
        $descripcion  = $datos['descripcion'];
        $categoria_id = $datos['categoria_id'];
        $stock        = $datos['stock'];
        $stock_minimo = $datos['stock_minimo'];
        $costo_compra = $datos['costo_compra'];
        $precio_venta = $datos['precio_venta'];

        $this->set('id', $id)
            ->set('codigo', $codigo)
            ->set('nombre', $nombre)
            ->set('descripcion', $descripcion)
            ->set('categoria_id', $categoria_id)
            ->set('stock', $stock)
            ->set('stock_minimo', $stock_minimo)
            ->set('costo_compra', $costo_compra)
            ->set('precio_venta', $precio_venta);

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

    private function setEliminar(mixed $id, mixed $csrfToken): void
    {
        if (!Router::verifyCsrfToken(is_string($csrfToken) ? $csrfToken : null)) {
            $this->jsonError('La sesión o el formulario expiró. Recarga la página e intenta de nuevo.', null, 400);
            return;
        }

        $id = Validator::id($id, 'ID del producto');
        $this->set('id', $id);
        $resultado = $this->getModel()->eliminarProducto($id);
        if ($resultado) {
            $this->jsonSuccess(null, 'Producto eliminado exitosamente');
        } else {
            $this->jsonError('No se pudo eliminar el producto. Intenta de nuevo.', null, 400);
        }
    }

    private function setCrearCategoria(array $datosEntrada): void
    {
        if (!Router::verifyCsrfToken($datosEntrada['csrf_token'] ?? null)) {
            $this->jsonError('La sesión o el formulario expiró. Recarga la página e intenta de nuevo.', null, 400);
            return;
        }

        $datos = $this->validarCampos([
            'nombre' => ['label' => 'nombre de categoría', 'type' => 'texto', 'required' => true, 'min' => 2, 'max' => 100],
        ], $datosEntrada);

        $nombre = $datos['nombre'];
        $this->set('nombre', $nombre);
        $resultado = $this->getModel()->crearCategoria($nombre);
        if ($resultado) {
            $this->jsonSuccess(null, 'Categoría creada exitosamente');
        } else {
            $this->jsonError('No se pudo crear la categoría. Intenta de nuevo.', null, 400);
        }
    }

    private function setActualizarCategoria(array $datosEntrada): void
    {
        if (!Router::verifyCsrfToken($datosEntrada['csrf_token'] ?? null)) {
            $this->jsonError('La sesión o el formulario expiró. Recarga la página e intenta de nuevo.', null, 400);
            return;
        }

        $datos = $this->validarCampos([
            'id'     => ['label' => 'ID de la categoría', 'type' => 'id'],
            'nombre' => ['label' => 'nombre de categoría', 'type' => 'texto', 'required' => true, 'min' => 2, 'max' => 100],
        ], $datosEntrada);

        $id     = $datos['id'];
        $nombre = $datos['nombre'];
        $this->set('id', $id)->set('nombre', $nombre);
        $resultado = $this->getModel()->actualizarCategoria($id, $nombre);
        if ($resultado) {
            $this->jsonSuccess(null, 'Categoría actualizada exitosamente');
        } else {
            $this->jsonError('No se pudo actualizar la categoría. Intenta de nuevo.', null, 400);
        }
    }

    private function setEliminarCategoria(mixed $id, mixed $csrfToken): void
    {
        if (!Router::verifyCsrfToken(is_string($csrfToken) ? $csrfToken : null)) {
            $this->jsonError('La sesión o el formulario expiró. Recarga la página e intenta de nuevo.', null, 400);
            return;
        }

        $id = Validator::id($id, 'ID de la categoría');
        $this->set('id', $id);
        $resultado = $this->getModel()->eliminarCategoria($id);
        if ($resultado) {
            $this->jsonSuccess(null, 'Categoría eliminada exitosamente');
        } else {
            $this->jsonError('No se pudo eliminar la categoría. Intenta de nuevo.', null, 400);
        }
    }
}
