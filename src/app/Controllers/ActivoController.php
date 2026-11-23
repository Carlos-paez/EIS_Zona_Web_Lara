<?php

namespace App\Controllers;

use App\Core\Logger;
use App\Core\Router;
use App\Core\ValidationException;
use App\Core\Validator;
use App\Models\Activo;

class ActivoController extends BaseController
{
    private Activo $model;

    public function __construct()
    {
        $this->setModel(new Activo());
    }

    public function getModel(): Activo
    {
        return $this->model;
    }

    public function setModel(Activo $model): void
    {
        $this->model = $model;
    }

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

        $this->cargarRequest();

        $action = $this->get('action', '');

        try {
            match ($action) {
                'listar'     => $this->setListar(),
                'detalle'    => $this->setDetalle($this->get('id')),
                'crear'      => $this->setCrear($this->getAll()),
                'actualizar' => $this->setActualizar($this->getAll()),
                'estado'     => $this->setEstado($this->get('id'), $this->get('activa'), $this->get('csrf_token')),
                'eliminar'   => $this->setEliminar($this->get('id'), $this->get('csrf_token')),
                'kpis'       => $this->setKpis(),
                'tipos'      => $this->setTipos(),
                default      => $this->json(false, null, 'La acción solicitada no es válida.'),
            };
        } catch (ValidationException $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage(), 'fieldErrors' => $e->errores()]);
        } catch (\PDOException $e) {
            Logger::error($e, 'Activos - consulta SQL');
            $msg = $e->getMessage();
            if (str_contains($msg, 'foreign key constraint') || str_contains($msg, 'a foreign key constraint fails')) {
                echo json_encode(['success' => false, 'error' => 'No se puede eliminar el activo porque tiene registros asociados.']);
            } else {
                echo json_encode(['success' => false, 'error' => 'No se pudo conectar con la base de datos. Intenta de nuevo.']);
            }
        } catch (\InvalidArgumentException $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        } catch (\Exception $e) {
            Logger::error($e, 'Activos');
            echo json_encode(['success' => false, 'error' => 'Ocurrió un error interno. Intenta de nuevo.']);
        }
    }

    private function setListar(): void
    {
        $activos = $this->getModel()->obtenerActivos();
        echo json_encode(['success' => true, 'data' => $activos]);
    }

    private function setKpis(): void
    {
        echo json_encode([
            'success' => true,
            'data' => [
                'total'     => $this->getModel()->totalActivos(),
                'ciber'     => $this->getModel()->totalCiber(),
                'ocupados'  => $this->getModel()->totalActivosOcupados(),
                'inactivos' => $this->getModel()->totalInactivos(),
            ]
        ]);
    }

    private function setTipos(): void
    {
        echo json_encode(['success' => true, 'data' => $this->getModel()->listarTiposActivo()]);
    }

    private function setDetalle(mixed $id): void
    {
        $id = Validator::id($id, 'ID del activo');
        $this->set('id', $id);
        $activo = $this->getModel()->obtenerActivoPorId($id);
        if ($activo) {
            echo json_encode(['success' => true, 'data' => $activo]);
        } else {
            echo json_encode(['success' => false, 'error' => 'No se encontró el activo.']);
        }
    }

    private function setCrear(array $datosEntrada): void
    {
        if (!Router::verifyCsrfToken($datosEntrada['csrf_token'] ?? null)) {
            echo json_encode(['success' => false, 'error' => 'La sesión o el formulario expiró. Recarga la página e intenta de nuevo.']);
            return;
        }

        $datos = $this->validarCampos([
            'marca'          => ['label' => 'marca', 'type' => 'texto', 'required' => true, 'min' => 2, 'max' => 100, 'pattern' => Validator::patron('aplicacion.texto_libre'), 'patternMessage' => 'La marca contiene caracteres no permitidos'],
            'descripcion'    => ['label' => 'descripción', 'type' => 'texto', 'required' => false, 'max' => 1000, 'pattern' => Validator::patron('aplicacion.descripcion'), 'patternMessage' => 'La descripción contiene caracteres no permitidos'],
            'tipo_activo_id' => ['label' => 'tipo de activo', 'type' => 'id'],
            'activa'         => ['label' => 'estado', 'type' => 'bool', 'required' => false],
            'is_ciber'       => ['label' => 'ciber', 'type' => 'bool', 'required' => false],
        ], $datosEntrada);

        $marca       = $datos['marca'];
        $descripcion = $datos['descripcion'];
        $tipoActivo  = $datos['tipo_activo_id'];
        $activa      = $datos['activa'];
        $isCiber     = $datos['is_ciber'];

        $this->set('marca', $marca)
            ->set('descripcion', $descripcion)
            ->set('tipo_activo_id', $tipoActivo)
            ->set('activa', $activa)
            ->set('is_ciber', $isCiber);

        $resultado = $this->getModel()->crearActivo($marca, $descripcion, $tipoActivo, $activa, $isCiber);
        echo json_encode(
            $resultado
                ? ['success' => true, 'message' => 'Activo creado exitosamente']
                : ['success' => false, 'error' => 'No se pudo crear el activo. Intenta de nuevo.']
        );
    }

    private function setActualizar(array $datosEntrada): void
    {
        if (!Router::verifyCsrfToken($datosEntrada['csrf_token'] ?? null)) {
            echo json_encode(['success' => false, 'error' => 'La sesión o el formulario expiró. Recarga la página e intenta de nuevo.']);
            return;
        }

        $datos = $this->validarCampos([
            'id'             => ['label' => 'ID del activo', 'type' => 'id'],
            'marca'          => ['label' => 'marca', 'type' => 'texto', 'required' => true, 'min' => 2, 'max' => 100, 'pattern' => Validator::patron('aplicacion.texto_libre'), 'patternMessage' => 'La marca contiene caracteres no permitidos'],
            'descripcion'    => ['label' => 'descripción', 'type' => 'texto', 'required' => false, 'max' => 1000, 'pattern' => Validator::patron('aplicacion.descripcion'), 'patternMessage' => 'La descripción contiene caracteres no permitidos'],
            'tipo_activo_id' => ['label' => 'tipo de activo', 'type' => 'id'],
            'activa'         => ['label' => 'estado', 'type' => 'bool', 'required' => false],
            'is_ciber'       => ['label' => 'ciber', 'type' => 'bool', 'required' => false],
        ], $datosEntrada);

        $id          = $datos['id'];
        $marca       = $datos['marca'];
        $descripcion = $datos['descripcion'];
        $tipoActivo  = $datos['tipo_activo_id'];
        $activa      = $datos['activa'];
        $isCiber     = $datos['is_ciber'];

        $this->set('id', $id)
            ->set('marca', $marca)
            ->set('descripcion', $descripcion)
            ->set('tipo_activo_id', $tipoActivo)
            ->set('activa', $activa)
            ->set('is_ciber', $isCiber);

        $resultado = $this->getModel()->actualizarActivo($id, $marca, $descripcion, $tipoActivo, $activa, $isCiber);
        echo json_encode(
            $resultado
                ? ['success' => true, 'message' => 'Activo actualizado exitosamente']
                : ['success' => false, 'error' => 'No se pudo actualizar el activo. Intenta de nuevo.']
        );
    }

    private function setEstado(mixed $id, mixed $activa, mixed $csrfToken): void
    {
        if (!Router::verifyCsrfToken(is_string($csrfToken) ? $csrfToken : null)) {
            echo json_encode(['success' => false, 'error' => 'La sesión o el formulario expiró. Recarga la página e intenta de nuevo.']);
            return;
        }

        $id     = Validator::id($id, 'ID del activo');
        $activa = Validator::bool($activa, 'estado', true);
        $this->set('id', $id)->set('activa', $activa);

        $resultado = $this->getModel()->cambiarEstadoActivo($id, $activa);
        echo json_encode(
            $resultado
                ? ['success' => true, 'message' => $activa ? 'Activo activado' : 'Activo desactivado']
                : ['success' => false, 'error' => 'No se pudo cambiar el estado. Intenta de nuevo.']
        );
    }

    private function setEliminar(mixed $id, mixed $csrfToken): void
    {
        if (!Router::verifyCsrfToken(is_string($csrfToken) ? $csrfToken : null)) {
            echo json_encode(['success' => false, 'error' => 'La sesión o el formulario expiró. Recarga la página e intenta de nuevo.']);
            return;
        }

        $id = Validator::id($id, 'ID del activo');
        $this->set('id', $id);
        $resultado = $this->getModel()->eliminarActivo($id);
        echo json_encode(
            $resultado
                ? ['success' => true, 'message' => 'Activo eliminado exitosamente']
                : ['success' => false, 'error' => 'No se pudo eliminar el activo. Intenta de nuevo.']
        );
    }

    private function json(bool $success, mixed $data = null, string $error = ''): void
    {
        $result = ['success' => $success];
        if ($data !== null) $result['data'] = $data;
        if ($error) $result['error'] = $error;
        echo json_encode($result);
    }
}
