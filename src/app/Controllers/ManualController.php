<?php

namespace App\Controllers;

use App\Core\Exporter;
use App\Core\Logger;
use App\Core\ManualPdf;

/**
 * Controlador del Manual de Usuario.
 *
 * La página es de lectura libre para cualquier usuario autenticado; la única
 * acción disponible genera el PDF en el servidor con FPDF.
 */
class ManualController extends BaseController
{
    public function handle(): void
    {
        if ($this->get('action', '') !== 'exportar_pdf') {
            $this->jsonError('La acción solicitada no es válida.', null, 400);
            return;
        }

        if (!$this->csrfValido()) {
            $this->jsonError('La sesión o el formulario expiró. Recarga la página e intenta de nuevo.', null, 400);
            return;
        }

        try {
            $documento = new ManualPdf();
            $documento->generar();
            Exporter::descargarPdf(Exporter::nombre('manual_usuario', 'pdf'), $documento);
        } catch (\Throwable $e) {
            Logger::error($e, 'Manual de usuario - exportación PDF');
            $this->jsonError('No se pudo generar el manual en PDF. Intenta de nuevo.', null, 500);
        }
    }
}
