<?php

namespace App\Controllers;

use App\Core\Exporter;
use App\Core\Logger;
use App\Core\Router;
use App\Core\ValidationException;
use App\Core\Validator;
use App\Models\Reporte;

/**
 * Controlador de Reportes y Estadísticas.
 *
 * Expone endpoints AJAX para consultar KPIs, catálogos de filtros y resultados
 * de un reporte estratégico, y genera la descarga de los resultados en CSV, Excel o PDF.
 */
class ReporteController extends BaseController
{
    private Reporte $model;

    public function __construct()
    {
        $this->setModel(new Reporte());
    }

    public function getModel(): Reporte
    {
        return $this->model;
    }

    public function setModel(Reporte $model): void
    {
        $this->model = $model;
    }

    /**
     * @return array<string,mixed>
     */
    public function index(): array
    {
        $meses = [
            'January' => 'Enero', 'February' => 'Febrero', 'March' => 'Marzo',
            'April' => 'Abril', 'May' => 'Mayo', 'June' => 'Junio',
            'July' => 'Julio', 'August' => 'Agosto', 'September' => 'Septiembre',
            'October' => 'Octubre', 'November' => 'Noviembre', 'December' => 'Diciembre',
        ];
        $mes = date('F');

        return [
            'kpis'      => $this->seguro(fn() => $this->getModel()->kpis(), []),
            'nombreMes' => $meses[$mes] ?? $mes,
        ];
    }

    public function handle(): void
    {
        $this->cargarRequest();

        $action = $this->get('action', '');

        try {
            match ($action) {
                'kpis'      => $this->setKpis(),
                'filtros'   => $this->setFiltros(),
                'consultar' => $this->setConsultar($this->getAll()),
                'exportar'  => $this->setExportar($this->getAll()),
                default     => $this->json(false, null, 'La acción solicitada no es válida.'),
            };
        } catch (ValidationException $e) {
            http_response_code(422);
            $this->json(false, ['fieldErrors' => $e->errores()], $e->getMessage());
        } catch (\InvalidArgumentException $e) {
            $this->json(false, null, $e->getMessage());
        } catch (\Exception $e) {
            Logger::error($e, 'Reportes');
            $this->json(false, null, 'Ocurrió un error interno. Intenta de nuevo.');
        }
    }

    private function setKpis(): void
    {
        $this->json(true, $this->getModel()->kpis());
    }

    private function setFiltros(): void
    {
        $this->json(true, $this->getModel()->catalogosFiltros());
    }

    private function setConsultar(array $datosEntrada): void
    {
        $this->setInput($datosEntrada);
        $datos = $this->validarFiltros();

        $tipo = $datos['tipo'];
        $desde = $datos['desde'] ?? date('Y-m-01');
        $hasta = $datos['hasta'] ?? date('Y-m-d');

        if (in_array($tipo, ['inventario', 'stock_bajo', 'cyber'], true)) {
            $desde = $datos['desde'] ?? date('Y-m-01');
            $hasta = $datos['hasta'] ?? date('Y-m-d');
        } else {
            if (($datos['desde'] ?? '') === '' || ($datos['hasta'] ?? '') === '') {
                throw new ValidationException(['desde' => 'Debe seleccionar el rango de fechas', 'hasta' => 'Debe seleccionar el rango de fechas']);
            }
        }

        $filtros = $this->extraerFiltrosAdicionales();
        $resultado = $this->getModel()->consultar($tipo, $desde, $hasta, $filtros);

        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'data' => $resultado]);
    }

    private function setExportar(array $datosEntrada): void
    {
        $this->setInput($datosEntrada);
        if (!Router::verifyCsrfToken($this->get('csrf_token'))) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => 'La sesión o el formulario expiró. Recarga la página e intenta de nuevo.']);
            return;
        }

        $datos   = $this->validarFiltros(true);
        $tipo    = $datos['tipo'];
        $formato = $datos['formato'];
        $desde   = $datos['desde'] ?? date('Y-m-01');
        $hasta   = $datos['hasta'] ?? date('Y-m-d');

        $filtros = $this->extraerFiltrosAdicionales();
        $resultado = $this->getModel()->consultar($tipo, $desde, $hasta, $filtros);
        $titulo    = $this->getModel()->nombreTipo($tipo);
        $meta      = ['tipo' => $tipo, 'desde' => $desde, 'hasta' => $hasta];

        match ($formato) {
            'csv'   => Exporter::csv($titulo, $resultado['columnas'], $resultado['filas'], $meta),
            'excel' => Exporter::excel($titulo, $resultado['columnas'], $resultado['filas'], $meta),
            'pdf'   => Exporter::pdf($titulo, $resultado['columnas'], $resultado['filas'], $meta),
            default => throw new \InvalidArgumentException('Formato no válido'),
        };
    }

    /**
     * Extrae y sanea filtros secundarios opcionales (categoría, cliente, proveedor, status).
     */
    private function extraerFiltrosAdicionales(): array
    {
        $filtros = [];
        if (!empty($this->get('categoria_id'))) {
            $filtros['categoria_id'] = (int)$this->get('categoria_id');
        }
        if (!empty($this->get('proveedor_id'))) {
            $filtros['proveedor_id'] = (int)$this->get('proveedor_id');
        }
        if (!empty($this->get('cliente_id'))) {
            $filtros['cliente_id'] = (int)$this->get('cliente_id');
        }
        if (!empty($this->get('status_id'))) {
            $filtros['status_id'] = (int)$this->get('status_id');
        }
        if ($this->has('estado_cyber') && $this->get('estado_cyber') !== '') {
            $filtros['estado'] = (int)$this->get('estado_cyber');
        }
        foreach ($filtros as $campo => $valor) {
            $this->set($campo, $valor);
        }
        return $filtros;
    }

    /**
     * Valida los filtros comunes de un reporte (tipo y rango de fechas) y,
     * cuando se solicita, el formato de exportación.
     *
     * @return array{tipo:string,desde?:string,hasta?:string,formato?:string}
     * @throws ValidationException
     */
    private function validarFiltros(bool $conFormato = false): array
    {
        $reglas = [
            'tipo' => ['label' => 'tipo de reporte', 'type' => 'enum', 'allowed' => array_keys(Reporte::TIPOS), 'required' => true],
        ];

        $tipo = $this->get('tipo', '');
        $requiereFechas = !in_array($tipo, ['inventario', 'stock_bajo', 'cyber'], true);

        if ($requiereFechas) {
            $reglas['desde'] = ['label' => 'fecha inicial', 'type' => 'fecha', 'required' => true];
            $reglas['hasta'] = ['label' => 'fecha final', 'type' => 'fecha', 'required' => true];
        } elseif ($this->has('desde') && $this->get('desde') !== '') {
            $reglas['desde'] = ['label' => 'fecha inicial', 'type' => 'fecha', 'required' => false];
        }
        if ($requiereFechas) {
            // already added
        } elseif ($this->has('hasta') && $this->get('hasta') !== '') {
            $reglas['hasta'] = ['label' => 'fecha final', 'type' => 'fecha', 'required' => false];
        }

        if ($conFormato) {
            $reglas['formato'] = ['label' => 'formato de salida', 'type' => 'enum', 'allowed' => ['csv', 'excel', 'pdf'], 'required' => true];
        }

        $datos = $this->validarCampos($reglas, $this->getAll());
        foreach ($datos as $campo => $valor) {
            $this->set($campo, $valor);
        }

        if (isset($datos['desde']) && isset($datos['hasta']) && $datos['desde'] !== '' && $datos['hasta'] !== '') {
            if ($datos['hasta'] < $datos['desde']) {
                throw new ValidationException(['hasta' => 'La fecha inicial no puede ser posterior a la final']);
            }
        }

        return $datos;
    }

    private function json(bool $success, mixed $data = null, string $error = ''): void
    {
        header('Content-Type: application/json');
        $result = ['success' => $success];
        if ($data !== null) $result['data'] = $data;
        if ($error) $result['error'] = $error;
        echo json_encode($result);
    }
}
