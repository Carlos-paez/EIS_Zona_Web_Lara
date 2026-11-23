<?php

namespace App\Controllers;

use App\Core\Logger;
use App\Core\Router;
use App\Core\ValidationException;
use App\Core\Validator;
use App\Models\Cliente;
use App\Models\Venta;

class VentaController extends BaseController
{
    private Venta $model;

    public function __construct()
    {
        $this->setModel(new Venta());
    }

    public function getModel(): Venta
    {
        return $this->model;
    }

    public function setModel(Venta $model): self
    {
        $this->model = $model;
        return $this;
    }

    public function handle(): void
    {
        header('Content-Type: application/json');

        $this->cargarRequest();

        $action = $this->get('action', '');

        try {
            match ($action) {
                'productos'     => $this->setProductos(),
                'clientes'      => $this->setClientes(),
                'buscarCliente' => $this->setBuscarCliente($this->get('cedula', '')),
                'registrar'     => $this->setRegistrar($this->getAll()),
                default         => $this->jsonError('La acción solicitada no es válida.', null, 400),
            };
        } catch (ValidationException $e) {
            $this->jsonValidationException($e);
        } catch (\PDOException $e) {
            Logger::error($e, 'Ventas - consulta SQL');
            $this->jsonError('No se pudo conectar con la base de datos. Intenta de nuevo.', null, 500);
        } catch (\InvalidArgumentException $e) {
            $this->jsonError($e->getMessage(), null, 400);
        } catch (\Throwable $e) {
            Logger::error($e, 'Ventas');
            $this->jsonError('Ocurrió un error interno. Intenta de nuevo.', null, 500);
        }
    }

    private function setProductos(): void
    {
        $productos = $this->getModel()->listarProductos();
        $this->jsonSuccess($productos);
    }

    private function setClientes(): void
    {
        $clientes = (new Cliente())->obtenerClientes();
        $this->jsonSuccess($clientes);
    }

    private function setBuscarCliente(mixed $cedula): void
    {
        $cedula = Validator::texto($cedula ?? '', 'cédula', ['required' => false, 'max' => 20]);
        $this->set('cedula', $cedula);
        if ($cedula === '') {
            $this->jsonSuccess(null);
            return;
        }
        $cliente = (new Cliente())->obtenerClientePorCedula($cedula);
        $this->jsonSuccess($cliente ?: null);
    }

    private function setRegistrar(array $datosEntrada): void
    {
        if (!Router::verifyCsrfToken($datosEntrada['csrf_token'] ?? null)) {
            $this->jsonError('La sesión o el formulario expiró. Recarga la página e intenta de nuevo.', null, 400);
            return;
        }

        $datos = $this->validarCampos([
            'ciudadano' => ['label' => 'nombre del cliente', 'type' => 'texto', 'required' => true, 'min' => 2, 'max' => Validator::MAX_NOMBRE, 'pattern' => Validator::patron('aplicacion.texto_libre'), 'patternMessage' => 'El nombre del cliente contiene caracteres no permitidos'],
            'cedula'    => ['label' => 'cédula', 'type' => 'cedula'],
            'direccion' => ['label' => 'dirección', 'type' => 'texto', 'required' => false, 'max' => Validator::MAX_DIRECCION, 'pattern' => Validator::patron('aplicacion.direccion'), 'patternMessage' => 'La dirección contiene caracteres no permitidos'],
            'telefono'  => ['label' => 'teléfono', 'type' => 'telefono'],
        ], $datosEntrada);

        $ciudadano = $datos['ciudadano'];
        $cedula    = $datos['cedula'];
        $direccion = $datos['direccion'];
        $telefono  = $datos['telefono'];
        try {
            $items = Validator::itemsVenta($datosEntrada['items'] ?? '');
        } catch (\InvalidArgumentException $e) {
            throw new ValidationException(['items' => $e->getMessage()]);
        }

        $this->set('ciudadano', $ciudadano)
            ->set('cedula', $cedula)
            ->set('direccion', $direccion)
            ->set('telefono', $telefono)
            ->set('items', $items);

        $usuarioId = (int)($_SESSION['user_id'] ?? 0);

        $orden_id = $this->getModel()->registrarVenta($items, $ciudadano, $cedula, $direccion, $telefono, $usuarioId);
        if ($orden_id) {
            $this->jsonSuccess(['orden_id' => $orden_id], 'Venta registrada exitosamente');
        } else {
            $this->jsonError('No se pudo registrar la venta. Intenta de nuevo.', null, 400);
        }
    }

    // json heredado desde BaseController
}
