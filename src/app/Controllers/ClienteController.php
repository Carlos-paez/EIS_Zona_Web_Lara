<?php

namespace App\Controllers;

use App\Core\Logger;
use App\Core\Router;
use App\Core\ValidationException;
use App\Core\Validator;
use App\Models\Cliente;

class ClienteController extends BaseController
{
    private Cliente $model;

    public function __construct()
    {
        $this->setModel(new Cliente());
    }

    public function getModel(): Cliente
    {
        return $this->model;
    }

    public function setModel(Cliente $model): self
    {
        $this->model = $model;
        return $this;
    }

    /**
     * @return array<string,mixed>
     */
    public function index(): array
    {
        return [
            'totalClientes' => $this->seguro(fn() => $this->getModel()->totalClientes(), 0),
        ];
    }

    public function handle(): void
    {
        header('Content-Type: application/json');

        $this->cargarRequest();

        $action = $this->get('action', '');

        try {
            match ($action) {
                'listar'     => $this->setListar(),
                'detalle'    => $this->setDetalle($this->get('id')),
                'crear'      => $this->setCrear($this->getAll()),
                'actualizar' => $this->setActualizar($this->getAll()),
                'eliminar'   => $this->setEliminar($this->get('id'), $this->get('csrf_token')),
                'kpis'       => $this->setKpis(),
                default      => $this->jsonError('La acción solicitada no es válida.', null, 400),
            };
        } catch (ValidationException $e) {
            $this->jsonValidationException($e);
        } catch (\PDOException $e) {
            Logger::error($e, 'Clientes - consulta SQL');
            $msg = $e->getMessage();
            if (str_contains($msg, 'foreign key constraint') || str_contains($msg, 'a foreign key constraint fails')) {
                $this->jsonError('No se puede eliminar el cliente porque tiene registros asociados.', null, 400);
            } else {
                $this->jsonError('No se pudo conectar con la base de datos. Intenta de nuevo.', null, 500);
            }
        } catch (\InvalidArgumentException $e) {
            $this->jsonError($e->getMessage(), null, 400);
        } catch (\Exception $e) {
            Logger::error($e, 'Clientes');
            $this->jsonError('Ocurrió un error interno. Intenta de nuevo.', null, 500);
        }
    }

    private function setListar(): void
    {
        $clientes = $this->getModel()->obtenerClientes();
        $this->jsonSuccess($clientes);
    }

    private function setKpis(): void
    {
        $this->setResult([
            'total' => $this->getModel()->totalClientes(),
        ]);
        $this->jsonSuccess($this->getResult());
    }

    private function setDetalle(mixed $id): void
    {
        $id = Validator::id($id, 'ID del cliente');
        $this->set('id', $id);
        $cliente = $this->getModel()->obtenerClientePorId($id);
        if ($cliente) {
            $this->jsonSuccess($cliente);
        } else {
            $this->jsonError('No se encontró el cliente.', null, 404);
        }
    }

    private function setCrear(array $datosEntrada): void
    {
        if (!Router::verifyCsrfToken($datosEntrada['csrf_token'] ?? null)) {
            $this->jsonError('La sesión o el formulario expiró. Recarga la página e intenta de nuevo.', null, 400);
            return;
        }

        $datos = $this->validarCampos([
            'cedula'    => ['label' => 'cédula', 'type' => 'cedula'],
            'nombre'    => ['label' => 'nombre', 'type' => 'texto', 'required' => true, 'min' => 2, 'max' => 100, 'pattern' => Validator::patron('aplicacion.texto_libre'), 'patternMessage' => 'El nombre contiene caracteres no permitidos'],
            'apellido'  => ['label' => 'apellido', 'type' => 'texto', 'required' => true, 'min' => 2, 'max' => 100, 'pattern' => Validator::patron('aplicacion.texto_libre'), 'patternMessage' => 'El apellido contiene caracteres no permitidos'],
            'direccion' => ['label' => 'dirección', 'type' => 'texto', 'required' => false, 'max' => 500, 'pattern' => Validator::patron('aplicacion.direccion'), 'patternMessage' => 'La dirección contiene caracteres no permitidos'],
            'telefono'  => ['label' => 'teléfono', 'type' => 'telefono'],
        ], $datosEntrada);

        $cedula    = $datos['cedula'];
        $nombre    = $datos['nombre'];
        $apellido  = $datos['apellido'];
        $direccion = $datos['direccion'];
        $telefono  = $datos['telefono'];

        $this->set('cedula', $cedula)
            ->set('nombre', $nombre)
            ->set('apellido', $apellido)
            ->set('direccion', $direccion)
            ->set('telefono', $telefono);

        if ($this->getModel()->existeCedula($cedula)) {
            $this->jsonError('Ya existe un cliente registrado con esa cédula.', null, 400);
            return;
        }

        $resultado = $this->getModel()->crearCliente($cedula, $nombre, $apellido, $direccion, $telefono);
        if ($resultado) {
            $this->jsonSuccess(null, 'Cliente creado exitosamente');
        } else {
            $this->jsonError('No se pudo crear el cliente. Intenta de nuevo.', null, 400);
        }
    }

    private function setActualizar(array $datosEntrada): void
    {
        if (!Router::verifyCsrfToken($datosEntrada['csrf_token'] ?? null)) {
            $this->jsonError('La sesión o el formulario expiró. Recarga la página e intenta de nuevo.', null, 400);
            return;
        }

        $datos = $this->validarCampos([
            'id'        => ['label' => 'ID del cliente', 'type' => 'id'],
            'cedula'    => ['label' => 'cédula', 'type' => 'cedula'],
            'nombre'    => ['label' => 'nombre', 'type' => 'texto', 'required' => true, 'min' => 2, 'max' => 100, 'pattern' => Validator::patron('aplicacion.texto_libre'), 'patternMessage' => 'El nombre contiene caracteres no permitidos'],
            'apellido'  => ['label' => 'apellido', 'type' => 'texto', 'required' => true, 'min' => 2, 'max' => 100, 'pattern' => Validator::patron('aplicacion.texto_libre'), 'patternMessage' => 'El apellido contiene caracteres no permitidos'],
            'direccion' => ['label' => 'dirección', 'type' => 'texto', 'required' => false, 'max' => 500, 'pattern' => Validator::patron('aplicacion.direccion'), 'patternMessage' => 'La dirección contiene caracteres no permitidos'],
            'telefono'  => ['label' => 'teléfono', 'type' => 'telefono'],
        ], $datosEntrada);

        $id        = $datos['id'];
        $cedula    = $datos['cedula'];
        $nombre    = $datos['nombre'];
        $apellido  = $datos['apellido'];
        $direccion = $datos['direccion'];
        $telefono  = $datos['telefono'];

        $this->set('id', $id)
            ->set('cedula', $cedula)
            ->set('nombre', $nombre)
            ->set('apellido', $apellido)
            ->set('direccion', $direccion)
            ->set('telefono', $telefono);

        if ($this->getModel()->existeCedula($cedula, $id)) {
            $this->jsonError('Ya existe otro cliente registrado con esa cédula.', null, 400);
            return;
        }

        $resultado = $this->getModel()->actualizarCliente($id, $cedula, $nombre, $apellido, $direccion, $telefono);
        if ($resultado) {
            $this->jsonSuccess(null, 'Cliente actualizado exitosamente');
        } else {
            $this->jsonError('No se pudo actualizar el cliente. Intenta de nuevo.', null, 400);
        }
    }

    private function setEliminar(mixed $id, mixed $csrfToken): void
    {
        if (!Router::verifyCsrfToken(is_string($csrfToken) ? $csrfToken : null)) {
            $this->jsonError('La sesión o el formulario expiró. Recarga la página e intenta de nuevo.', null, 400);
            return;
        }

        $id = Validator::id($id, 'ID del cliente');
        $this->set('id', $id);
        $resultado = $this->getModel()->eliminarCliente($id);
        if ($resultado) {
            $this->jsonSuccess(null, 'Cliente eliminado exitosamente');
        } else {
            $this->jsonError('No se pudo eliminar el cliente. Intenta de nuevo.', null, 400);
        }
    }

    // json helper heredado desde BaseController
}
