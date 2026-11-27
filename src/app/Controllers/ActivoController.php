<?php

namespace App\Controllers;

use App\Core\Reglas;
use App\Core\Logger;
use App\Core\ValidationException;
use App\Core\Validator;
use App\Models\Activo;

class ActivoController extends BaseController
{
    protected const MODELO = Activo::class;

    /**
     * Datos iniciales de la vista: KPIs y catálogo de tipos de activo.
     * La vista no instancia al modelo; todo llega desde aquí.
     *
     * @return array<string,mixed>
     */
    public function index(): array
    {
        return [
            'totalActivos' => $this->seguro(fn() => $this->getModel()->totalActivos(), 0),
            'tiposActivo'  => $this->seguro(fn() => $this->getModel()->listarTiposActivo(), []),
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
                'estado'     => $this->setEstado(),
                'eliminar'   => $this->setEliminar(),
                'kpis'       => $this->setKpis(),
                'tipos'      => $this->setTipos(),
                default      => $this->jsonSimple(false, null, 'La acción solicitada no es válida.'),
            };
        } catch (ValidationException $e) {
            $this->jsonFallos($e->getMessage(), $e->errores());
        } catch (\PDOException $e) {
            Logger::error($e, 'Activos - consulta SQL');
            $msg = $e->getMessage();
            if (str_contains($msg, 'foreign key constraint') || str_contains($msg, 'a foreign key constraint fails')) {
                $this->jsonFallo('No se puede eliminar el activo porque tiene registros asociados.');
            } else {
                $this->jsonFallo('No se pudo conectar con la base de datos. Intenta de nuevo.');
            }
        } catch (\InvalidArgumentException $e) {
            $this->jsonFallo($e->getMessage());
        } catch (\Exception $e) {
            Logger::error($e, 'Activos');
            $this->jsonFallo('Ocurrió un error interno. Intenta de nuevo.');
        }
    }

    /** Activos paginados para DataTables (server-side). */
    private function setDataTable(): void
    {
        $this->jsonDatos($this->getModel()->listarDataTable($this->tablaDatos()));
    }

    private function setListar(): void
    {
        $activos = $this->getModel()->obtenerActivos();
        $this->jsonDatos($activos);
    }

    private function setKpis(): void
    {
        $resumen = $this->getModel()->resumenActivos();

        $this->jsonDatos([
            'total'     => $resumen['total'],
            'ciber'     => $resumen['ciber'],
            'ocupados'  => $this->getModel()->totalActivosOcupados(),
            'inactivos' => $resumen['inactivos'],
        ]);
    }

    private function setTipos(): void
    {
        $this->jsonDatos($this->getModel()->listarTiposActivo());
    }

    private function setDetalle(): void
    {
        $id = $this->idCampo('id', 'ID del activo');
        $activo = $this->getModel()->obtenerActivoPorId($id);
        if ($activo) {
            $this->jsonDatos($activo);
        } else {
            $this->jsonFallo('No se encontró el activo.');
        }
    }

    private function setCrear(): void
    {
        if (!$this->csrfValido()) {
            $this->jsonFallo('La sesión o el formulario expiró. Recarga la página e intenta de nuevo.');
            return;
        }

        $datos = $this->normalizar([
            'marca'          => ['label' => 'marca', 'type' => 'texto', 'required' => true, 'min' => 2, 'max' => 100, 'pattern' => Validator::patron('aplicacion.texto_libre'), 'patternMessage' => 'La marca contiene caracteres no permitidos'],
            'descripcion'    => Reglas::descripcion(1000),
            'tipo_activo_id' => Reglas::id('tipo de activo'),
            'activa'         => ['label' => 'estado', 'type' => 'bool', 'required' => false],
            'is_ciber'       => ['label' => 'ciber', 'type' => 'bool', 'required' => false],
        ]);

        $marca       = $datos['marca'];
        $descripcion = $datos['descripcion'];
        $tipoActivo  = $datos['tipo_activo_id'];
        $activa      = $datos['activa'];
        $isCiber     = $datos['is_ciber'];

        $resultado = $this->getModel()->crearActivo($marca, $descripcion, $tipoActivo, $activa, $isCiber);
        $this->jsonOperacion(
            $resultado,
            'Activo creado exitosamente',
            'No se pudo crear el activo. Intenta de nuevo.'
        );
    }

    private function setActualizar(): void
    {
        if (!$this->csrfValido()) {
            $this->jsonFallo('La sesión o el formulario expiró. Recarga la página e intenta de nuevo.');
            return;
        }

        $datos = $this->normalizar([
            'id'             => Reglas::id('ID del activo'),
            'marca'          => ['label' => 'marca', 'type' => 'texto', 'required' => true, 'min' => 2, 'max' => 100, 'pattern' => Validator::patron('aplicacion.texto_libre'), 'patternMessage' => 'La marca contiene caracteres no permitidos'],
            'descripcion'    => Reglas::descripcion(1000),
            'tipo_activo_id' => Reglas::id('tipo de activo'),
            'activa'         => ['label' => 'estado', 'type' => 'bool', 'required' => false],
            'is_ciber'       => ['label' => 'ciber', 'type' => 'bool', 'required' => false],
        ]);

        $id          = $datos['id'];
        $marca       = $datos['marca'];
        $descripcion = $datos['descripcion'];
        $tipoActivo  = $datos['tipo_activo_id'];
        $activa      = $datos['activa'];
        $isCiber     = $datos['is_ciber'];

        $resultado = $this->getModel()->actualizarActivo($id, $marca, $descripcion, $tipoActivo, $activa, $isCiber);
        $this->jsonOperacion($resultado, 'Activo actualizado exitosamente', 'No se pudo actualizar el activo. Intenta de nuevo.');
    }

    private function setEstado(): void
    {
        if (!$this->csrfValido()) {
            $this->jsonFallo('La sesión o el formulario expiró. Recarga la página e intenta de nuevo.');
            return;
        }

        $id     = $this->idCampo('id', 'ID del activo');
        $activa = $this->normalizarCampo('activa', $this->get('activa'), ['label' => 'estado', 'type' => 'bool', 'required' => true]);

        $resultado = $this->getModel()->cambiarEstadoActivo($id, $activa);
        $this->jsonOperacion($resultado, $activa ? 'Activo activado' : 'Activo desactivado', 'No se pudo cambiar el estado. Intenta de nuevo.');
    }

    private function setEliminar(): void
    {
        if (!$this->csrfValido()) {
            $this->jsonFallo('La sesión o el formulario expiró. Recarga la página e intenta de nuevo.');
            return;
        }

        $id = $this->idCampo('id', 'ID del activo');
        $resultado = $this->getModel()->eliminarActivo($id);
        $this->jsonOperacion($resultado, 'Activo eliminado exitosamente', 'No se pudo eliminar el activo. Intenta de nuevo.');
    }

}
