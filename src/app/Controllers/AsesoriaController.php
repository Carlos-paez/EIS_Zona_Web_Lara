<?php

namespace App\Controllers;

use App\Core\Reglas;
use App\Core\Logger;
use App\Core\ValidationException;
use App\Core\Validator;
use App\Models\Asesoria;
use App\Models\Cliente;

class AsesoriaController extends BaseController
{
    protected const MODELO = Asesoria::class;

    public function handle(): void
    {
        header('Content-Type: application/json');

        $action = $this->get('action', '');

        try {
            match ($action) {
                'dt'         => $this->setDataTable(),
                'listar'     => $this->setListar(),
                'detalle'    => $this->setDetalle(),
                'buscar'     => $this->setBuscar(),
                'clientes'   => $this->setClientes(),
                'crear'      => $this->setCrear(),
                'kpis'       => $this->setKpis(),
                default      => $this->jsonSimple(false, null, 'La acción solicitada no es válida.'),
            };
        } catch (ValidationException $e) {
            $this->jsonFallos($e->getMessage(), $e->errores());
        } catch (\PDOException $e) {
            Logger::error($e, 'Asesorías - consulta SQL');
            $this->jsonFallo('No se pudo conectar con la base de datos. Intenta de nuevo.');
        } catch (\InvalidArgumentException $e) {
            $this->jsonFallo($e->getMessage());
        } catch (\Exception $e) {
            Logger::error($e, 'Asesorías');
            $this->jsonFallo('Ocurrió un error interno. Intenta de nuevo.');
        }
    }

    /** Historial paginado para DataTables (server-side). */
    private function setDataTable(): void
    {
        $this->jsonDatos($this->getModel()->listarDataTable($this->tablaDatos()));
    }

    private function setListar(): void
    {
        $asesorias = $this->getModel()->obtenerTodas();
        $this->jsonDatos($asesorias);
    }

    private function setKpis(): void
    {
        $this->jsonDatos($this->getModel()->kpis());
    }

    private function setDetalle(): void
    {
        $id = $this->idCampo('id', 'ID de la asesoría');
        $asesoria = $this->getModel()->obtenerPorId($id);
        if ($asesoria) {
            $this->jsonDatos($asesoria);
        } else {
            $this->jsonFallo('No se encontró la asesoría.');
        }
    }

    private function setBuscar(): void
    {
        $cedula = $this->normalizarCampo('cedula', $this->get('cedula', ''), ['label' => 'cédula', 'type' => 'busqueda']);
        if ($cedula === '') {
            $this->jsonDatos([]);
            return;
        }
        $resultados = $this->getModel()->buscarPorCedula($cedula);
        $this->jsonDatos($resultados);
    }

    /**
     * API: Lista de clientes registrados para el selector del formulario.
     */
    private function setClientes(): void
    {
        $clientes = $this->modelo(Cliente::class)->obtenerClientes();
        $this->jsonSimple(true, $clientes);
    }

    private function setCrear(): void
    {
        if (!$this->csrfValido()) {
            $this->jsonFallo('La sesión o el formulario expiró. Recarga la página e intenta de nuevo.');
            return;
        }

        $datos = $this->normalizar([
            'ciudadano'   => ['label' => 'ciudadano', 'type' => 'texto', 'required' => true, 'min' => 2, 'max' => 200, 'pattern' => Validator::patron('aplicacion.texto_libre'), 'patternMessage' => 'El ciudadano contiene caracteres no permitidos'],
            'cedula'      => ['label' => 'cédula', 'type' => 'cedula'],
            'documento'   => ['label' => 'tipo de documento', 'type' => 'texto', 'required' => true, 'min' => 1, 'max' => 100, 'pattern' => Validator::patron('aplicacion.texto_libre'), 'patternMessage' => 'El tipo de documento contiene caracteres no permitidos'],
            'descripcion' => Reglas::descripcion(1000),
            'direccion'   => Reglas::direccion(500),
            'telefono'    => ['label' => 'teléfono', 'type' => 'telefono'],
        ]);

        $ciudadano   = $datos['ciudadano'];
        $cedula      = $datos['cedula'];
        $documento   = $datos['documento'];
        $descripcion = $datos['descripcion'];
        $direccion   = $datos['direccion'];
        $telefono    = $datos['telefono'];

        $resultado = $this->getModel()->crear($ciudadano, $cedula, $documento, $descripcion, $direccion, $telefono);
        $this->jsonOperacion(
            $resultado,
            'Asesoría registrada exitosamente',
            'No se pudo registrar la asesoría. Intenta de nuevo.'
        );
    }

}
