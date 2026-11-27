<?php

namespace App\Controllers;

use App\Core\Reglas;
use App\Core\Logger;
use App\Core\ValidationException;
use App\Core\Validator;
use App\Models\ProveedorGestion;

class ProveedorGestionController extends BaseController
{
    protected const MODELO = ProveedorGestion::class;

    /**
     * @return array<string,mixed>
     */
    public function index(): array
    {
        return [
            'totalProv' => $this->seguro(fn() => $this->getModel()->totalProveedores(), 0),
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
            Logger::error($e, 'Proveedores (gestión) - consulta SQL');
            $this->jsonError('No se pudo conectar con la base de datos. Intenta de nuevo.', null, 500);
        } catch (\InvalidArgumentException $e) {
            $this->jsonError($e->getMessage(), null, 400);
        } catch (\Exception $e) {
            Logger::error($e, 'Proveedores (gestión)');
            $this->jsonError('Ocurrió un error interno. Intenta de nuevo.', null, 500);
        }
    }

    /** Proveedores paginados para DataTables (server-side). */
    private function setDataTable(): void
    {
        $this->jsonSuccess($this->getModel()->listarDataTable($this->tablaDatos()));
    }

    private function setListar(): void
    {
        $proveedores = $this->getModel()->obtenerProveedores();
        $this->jsonSuccess($proveedores);
    }

    private function setKpis(): void
    {
        $this->setResult([
            'total' => $this->getModel()->totalProveedores(),
        ]);
        $this->jsonSuccess($this->getResult());
    }

    private function setDetalle(): void
    {
        $id = $this->idCampo('id', 'ID del proveedor');
        $proveedor = $this->getModel()->obtenerProveedorPorId($id);
        if ($proveedor) {
            $this->jsonSuccess($proveedor);
        } else {
            $this->jsonError('No se encontró el proveedor.', null, 404);
        }
    }

    private function setCrear(): void
    {
        if (!$this->csrfValido()) {
            $this->jsonFallo('La sesión o el formulario expiró. Recarga la página e intenta de nuevo.');
            return;
        }

        $datos = $this->normalizar([
            'rif'      => ['label' => 'RIF', 'type' => 'rif'],
            'nombre'   => ['label' => 'nombre', 'type' => 'texto', 'required' => true, 'min' => 2, 'max' => 100, 'pattern' => Validator::patron('aplicacion.texto_libre'), 'patternMessage' => 'El nombre contiene caracteres no permitidos'],
            'email'    => ['label' => 'email', 'type' => 'email', 'required' => false],
            'telefono' => ['label' => 'teléfono', 'type' => 'telefono'],
        ]);

        $rif      = $datos['rif'];
        $nombre   = $datos['nombre'];
        $email    = $datos['email'];
        $telefono = $datos['telefono'];

        if ($this->getModel()->existeRif($rif)) {
            $this->jsonError('Ya existe un proveedor registrado con ese RIF.', null, 400);
            return;
        }

        $resultado = $this->getModel()->crearProveedor($rif, $nombre, $email, $telefono);
        if ($resultado) {
            $this->jsonSuccess(null, 'Proveedor creado exitosamente');
        } else {
            $this->jsonError('No se pudo crear el proveedor. Intenta de nuevo.', null, 400);
        }
    }

    private function setActualizar(): void
    {
        if (!$this->csrfValido()) {
            $this->jsonFallo('La sesión o el formulario expiró. Recarga la página e intenta de nuevo.');
            return;
        }

        $datos = $this->normalizar([
            'id'       => Reglas::id('ID del proveedor'),
            'rif'      => ['label' => 'RIF', 'type' => 'rif'],
            'nombre'   => ['label' => 'nombre', 'type' => 'texto', 'required' => true, 'min' => 2, 'max' => 100, 'pattern' => Validator::patron('aplicacion.texto_libre'), 'patternMessage' => 'El nombre contiene caracteres no permitidos'],
            'email'    => ['label' => 'email', 'type' => 'email', 'required' => false],
            'telefono' => ['label' => 'teléfono', 'type' => 'telefono'],
        ]);

        $id       = $datos['id'];
        $rif      = $datos['rif'];
        $nombre   = $datos['nombre'];
        $email    = $datos['email'];
        $telefono = $datos['telefono'];

        if ($this->getModel()->existeRif($rif, $id)) {
            $this->jsonError('Ya existe otro proveedor registrado con ese RIF.', null, 400);
            return;
        }

        $resultado = $this->getModel()->actualizarProveedor($id, $rif, $nombre, $email, $telefono);
        if ($resultado) {
            $this->jsonSuccess(null, 'Proveedor actualizado exitosamente');
        } else {
            $this->jsonError('No se pudo actualizar el proveedor. Intenta de nuevo.', null, 400);
        }
    }

    private function setEliminar(): void
    {
        if (!$this->csrfValido()) {
            $this->jsonFallo('La sesión o el formulario expiró. Recarga la página e intenta de nuevo.');
            return;
        }

        $id = $this->idCampo('id', 'ID del proveedor');
        $resultado = $this->getModel()->eliminarProveedor($id);
        if ($resultado) {
            $this->jsonSuccess(null, 'Proveedor eliminado exitosamente');
        } else {
            $this->jsonError('No se pudo eliminar el proveedor. Intenta de nuevo.', null, 400);
        }
    }
}
