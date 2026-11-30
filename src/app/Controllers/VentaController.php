<?php

namespace App\Controllers;

use App\Core\Exporter;
use App\Core\FacturaPdf;
use App\Core\Reglas;
use App\Core\Logger;
use App\Core\ValidationException;
use App\Core\Validator;
use App\Models\Cliente;
use App\Models\Venta;

class VentaController extends BaseController
{
    protected const MODELO = Venta::class;

    public function handle(): void
    {
        header('Content-Type: application/json');

        $action = $this->get('action', '');

        try {
            match ($action) {
                'productos'     => $this->setProductos(),
                'clientes'      => $this->setClientes(),
                'buscarCliente' => $this->setBuscarCliente(),
                'registrar'     => $this->setRegistrar(),
                'factura'       => $this->setFactura(),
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
        $clientes = $this->modelo(Cliente::class)->obtenerClientes();
        $this->jsonSuccess($clientes);
    }

    private function setBuscarCliente(): void
    {
        $cedula = $this->normalizarCampo('cedula', $this->get('cedula', ''), ['label' => 'cédula', 'type' => 'texto', 'required' => false, 'max' => 20]);
        if ($cedula === '') {
            $this->jsonSuccess(null);
            return;
        }
        $cliente = $this->modelo(Cliente::class)->obtenerClientePorCedula($cedula);
        $this->jsonSuccess($cliente ?: null);
    }

    private function setRegistrar(): void
    {
        if (!$this->csrfValido()) {
            $this->jsonError('La sesión o el formulario expiró. Recarga la página e intenta de nuevo.', null, 400);
            return;
        }

        $datos = $this->normalizar([
            'ciudadano' => ['label' => 'nombre del cliente', 'type' => 'texto', 'required' => true, 'min' => 2, 'max' => Validator::MAX_NOMBRE, 'pattern' => Validator::patron('aplicacion.texto_libre'), 'patternMessage' => 'El nombre del cliente contiene caracteres no permitidos'],
            'cedula'    => ['label' => 'cédula', 'type' => 'cedula'],
            'direccion' => Reglas::direccion(Validator::MAX_DIRECCION),
            'telefono'  => ['label' => 'teléfono', 'type' => 'telefono'],
        ]);

        $ciudadano = $datos['ciudadano'];
        $cedula    = $datos['cedula'];
        $direccion = $datos['direccion'];
        $telefono  = $datos['telefono'];
        try {
            $items = Validator::itemsVenta($this->get('items', ''));
        } catch (\InvalidArgumentException $e) {
            throw new ValidationException(['items' => $e->getMessage()]);
        }

        $usuarioId = $this->usuarioId();

        $orden_id = $this->getModel()->registrarVenta($items, $ciudadano, $cedula, $direccion, $telefono, $usuarioId);
        if ($orden_id) {
            $factura = $this->getModel()->obtenerFactura((int)$orden_id);
            $this->jsonSuccess(['orden_id' => $orden_id, 'factura' => $factura], 'Venta registrada exitosamente');
        } else {
            $this->jsonError('No se pudo registrar la venta. Intenta de nuevo.', null, 400);
        }
    }

    private function setFactura(): void
    {
        $id = $this->idCampo('id', 'ID de la venta');
        $factura = $this->getModel()->obtenerFactura($id);
        if (!$factura) {
            $this->jsonError('No se encontró la factura solicitada.', null, 404);
            return;
        }

        // Descarga de la factura: PDF generado en el servidor con FPDF.
        if ($this->get('pdf', '') === '1') {
            if (!$this->csrfValido()) {
                $this->jsonError('La sesión o el formulario expiró. Recarga la página e intenta de nuevo.', null, 400);
                return;
            }

            try {
                $documento = new FacturaPdf($factura);
                $documento->generar();
                $nombre = Exporter::nombre('factura ' . (string)($factura['numero'] ?? $id), 'pdf');
                Exporter::descargarPdf($nombre, $documento);
            } catch (\Throwable $e) {
                Logger::error($e, 'Ventas - PDF de factura');
                $this->jsonError('No se pudo generar la factura en PDF. Intenta de nuevo.', null, 500);
            }
            return;
        }

        $this->jsonSuccess($factura);
    }

    // json heredado desde BaseController
}
