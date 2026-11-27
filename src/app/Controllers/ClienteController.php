<?php

namespace App\Controllers;

use App\Core\Reglas;
use App\Core\Logger;
use App\Core\ValidationException;
use App\Core\Validator;
use App\Models\Cliente;

class ClienteController extends BaseController
{
    protected const MODELO = Cliente::class;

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

        $action = $this->get('action', '');

        try {
            match ($action) {
                'dt'         => $this->setDataTable(),
                'listar'     => $this->setListar(),
                'detalle'    => $this->setDetalle(),
                'crear'      => $this->setCrear(),
                'actualizar' => $this->setActualizar(),
                'eliminar'   => $this->setEliminar(),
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

    /** Respuesta server-side para DataTables (solo la página solicitada). */
    private function setDataTable(): void
    {
        $this->jsonSuccess($this->getModel()->listarDataTable($this->tablaDatos()));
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

    private function setDetalle(): void
    {
        $id = $this->idCampo('id', 'ID del cliente');
        $cliente = $this->getModel()->obtenerClientePorId($id);
        if ($cliente) {
            $this->jsonSuccess($cliente);
        } else {
            $this->jsonError('No se encontró el cliente.', null, 404);
        }
    }

    private function setCrear(): void
    {
        if (!$this->csrfValido()) {
            $this->jsonError('La sesión o el formulario expiró. Recarga la página e intenta de nuevo.', null, 400);
            return;
        }

        $datos = $this->normalizar([
            'cedula'    => ['label' => 'cédula', 'type' => 'cedula'],
            'nombre'    => ['label' => 'nombre', 'type' => 'texto', 'required' => true, 'min' => 2, 'max' => 100, 'pattern' => Validator::patron('aplicacion.texto_libre'), 'patternMessage' => 'El nombre contiene caracteres no permitidos'],
            'apellido'  => ['label' => 'apellido', 'type' => 'texto', 'required' => true, 'min' => 2, 'max' => 100, 'pattern' => Validator::patron('aplicacion.texto_libre'), 'patternMessage' => 'El apellido contiene caracteres no permitidos'],
            'direccion' => Reglas::direccion(500),
            'telefono'  => ['label' => 'teléfono', 'type' => 'telefono'],
        ]);

        $cedula    = $datos['cedula'];
        $nombre    = $datos['nombre'];
        $apellido  = $datos['apellido'];
        $direccion = $datos['direccion'];
        $telefono  = $datos['telefono'];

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

    private function setActualizar(): void
    {
        if (!$this->csrfValido()) {
            $this->jsonError('La sesión o el formulario expiró. Recarga la página e intenta de nuevo.', null, 400);
            return;
        }

        $datos = $this->normalizar([
            'id'        => Reglas::id('ID del cliente'),
            'cedula'    => ['label' => 'cédula', 'type' => 'cedula'],
            'nombre'    => ['label' => 'nombre', 'type' => 'texto', 'required' => true, 'min' => 2, 'max' => 100, 'pattern' => Validator::patron('aplicacion.texto_libre'), 'patternMessage' => 'El nombre contiene caracteres no permitidos'],
            'apellido'  => ['label' => 'apellido', 'type' => 'texto', 'required' => true, 'min' => 2, 'max' => 100, 'pattern' => Validator::patron('aplicacion.texto_libre'), 'patternMessage' => 'El apellido contiene caracteres no permitidos'],
            'direccion' => Reglas::direccion(500),
            'telefono'  => ['label' => 'teléfono', 'type' => 'telefono'],
        ]);

        $id        = $datos['id'];
        $cedula    = $datos['cedula'];
        $nombre    = $datos['nombre'];
        $apellido  = $datos['apellido'];
        $direccion = $datos['direccion'];
        $telefono  = $datos['telefono'];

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

    private function setEliminar(): void
    {
        if (!$this->csrfValido()) {
            $this->jsonError('La sesión o el formulario expiró. Recarga la página e intenta de nuevo.', null, 400);
            return;
        }

        $id = $this->idCampo('id', 'ID del cliente');
        $resultado = $this->getModel()->eliminarCliente($id);
        if ($resultado) {
            $this->jsonSuccess(null, 'Cliente eliminado exitosamente');
        } else {
            $this->jsonError('No se pudo eliminar el cliente. Intenta de nuevo.', null, 400);
        }
    }

    // json helper heredado desde BaseController
}
