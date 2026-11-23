<?php

namespace App\Controllers;

use App\Core\Reglas;
use App\Core\Logger;
use App\Core\ValidationException;
use App\Core\Validator;
use App\Models\CiberControl;
use App\Models\Cliente;

/**
 * Controlador del módulo Control de Cybercafé.
 *
 * Proporciona tanto el renderizado de la página (index) como el API
 * AJAX (?pagina=ciberControl&action=...) consumido por app.cyber.js.
 */
class CiberController extends BaseController
{
    protected const MODELO = CiberControl::class;

    /**
     * Despacha las peticiones AJAX del módulo.
     */
    public function handle(): void
    {
        header('Content-Type: application/json');

        $action = $this->get('action', '');

        try {
            match ($action) {
                'estaciones'      => $this->setEstaciones(),
                'tarifas'         => $this->setTarifas(),
                'clientes'        => $this->setClientes(),
                'buscarCliente'   => $this->setBuscarCliente(),
                'iniciar'         => $this->setIniciar(),
                'finalizar'       => $this->setFinalizar(),
                'estadisticas'    => $this->setEstadisticas(),
                'historial'       => $this->setHistorial(),
                'tiposActivo'     => $this->setTiposActivo(),
                'obtenerPC'       => $this->setObtenerPC(),
                'crearPC'         => $this->setCrearPC(),
                'actualizarPC'    => $this->setActualizarPC(),
                'eliminarPC'      => $this->setEliminarPC(),
                'cambiarEstadoPC' => $this->setCambiarEstadoPC(),
                default           => $this->jsonSimple(false, null, 'La acción solicitada no es válida.'),
            };
        } catch (ValidationException $e) {
            $this->jsonFallos($e->getMessage(), $e->errores());
        } catch (\PDOException $e) {
            Logger::error($e, 'Cyber (CiberController) - consulta SQL');
            $this->jsonFallo('No se pudo conectar con la base de datos. Intenta de nuevo.');
        } catch (\InvalidArgumentException $e) {
            $this->jsonFallo($e->getMessage());
        } catch (\Exception $e) {
            Logger::error($e, 'Cyber (CiberController)');
            $this->jsonFallo('Ocurrió un error interno. Intenta de nuevo.');
        }
    }

    /**
     * Datos iniciales de la vista. Antes este método renderizaba el layout
     * por su cuenta; ahora solo prepara datos y el Router se encarga de
     * inyectarlos en la vista (C → M → BD → C → V).
     *
     * @return array<string,mixed>
     */
    public function index(): array
    {
        return [
            'totalEstaciones' => $this->seguro(fn() => $this->getModel()->totalEstaciones(), 0),
            'tiposActivo'     => $this->seguro(fn() => $this->getModel()->listarTiposActivo(), []),
        ];
    }

    /**
     * API: Lista de estaciones (activas de cybercafé) con su estado.
     */
    private function setEstaciones(): void
    {
        $estaciones = $this->getModel()->listarEstaciones();
        $this->jsonDatos($estaciones);
    }

    /**
     * API: Tarifas disponibles.
     */
    private function setTarifas(): void
    {
        $this->jsonDatos($this->getModel()->listarTarifas());
    }

    /**
     * API: Lista de clientes registrados para el selector del formulario.
     */
    private function setClientes(): void
    {
        $clientes = $this->modelo(Cliente::class)->obtenerClientes();
        $this->jsonDatos($clientes);
    }

    /**
     * API: Busca un cliente por cédula para precargar el formulario.
     */
    private function setBuscarCliente(): void
    {
        $cedula = $this->normalizarCampo('cedula', $this->get('cedula', ''), ['label' => 'cédula', 'type' => 'busqueda']);
        if ($cedula === '') {
            $this->jsonDatos(null);
            return;
        }
        $cliente = $this->getModel()->buscarCliente($cedula);
        $this->jsonDatos($cliente ?: null);
    }

    /**
     * API: Inicia una sesión de cybercafé.
     */
    private function setIniciar(): void
    {
        if (!$this->requierePostSeguro()) {
            return;
        }

        $datos = $this->normalizar([
            'ciudadano'  => ['label' => 'ciudadano', 'type' => 'texto', 'required' => true, 'min' => 2, 'max' => 100, 'pattern' => Validator::patron('aplicacion.texto_libre'), 'patternMessage' => 'El nombre del ciudadano contiene caracteres no permitidos'],
            'cedula'     => ['label' => 'cédula', 'type' => 'cedula'],
            'direccion'  => Reglas::direccion(500),
            'telefono'   => ['label' => 'teléfono', 'type' => 'telefono'],
            'activo_id'  => Reglas::id('equipo (PC)'),
            'tarifa_id'  => Reglas::id('tarifa'),
            'tiempo_uso' => ['label' => 'tiempo de uso', 'type' => 'tiempoUso'],
        ]);

        $ciudadano = $datos['ciudadano'];
        $cedula    = $datos['cedula'];
        $direccion = $datos['direccion'];
        $telefono  = $datos['telefono'];
        $activoId  = $datos['activo_id'];
        $tarifaId  = $datos['tarifa_id'];
        $tiempoUso = $datos['tiempo_uso'];

        $sesionId = $this->getModel()->iniciarSesion(
            $ciudadano,
            $cedula,
            $direccion,
            $telefono,
            $activoId,
            $tarifaId,
            $tiempoUso
        );

        $this->jsonOperacion($sesionId, 'Sesión iniciada correctamente', 'No se pudo iniciar la sesión. Intenta de nuevo.', ['sesion_id' => $sesionId]);
    }

    /**
     * API: Finaliza una sesión de cybercafé.
     */
    private function setFinalizar(): void
    {
        if (!$this->requierePostSeguro()) {
            return;
        }

        $sesionId = $this->idCampo('sesion_id', 'ID de sesión');

        $resultado = $this->getModel()->finalizarSesion($sesionId);
        $this->jsonOperacion($resultado, 'Sesión finalizada correctamente', 'No se pudo finalizar la sesión. Intenta de nuevo.');
    }

    /**
     * API: Estadísticas del cyber.
     */
    private function setEstadisticas(): void
    {
        $conteo      = $this->getModel()->conteoEstaciones();
        $total       = $conteo['total'];
        $ocupadas    = $conteo['ocupadas'];
        $disponibles = $total - $ocupadas;

        $this->jsonDatos([
            'total'         => $total,
            'disponibles'   => $disponibles,
            'ocupadas'      => $ocupadas,
            'mantenimiento' => 0,
        ]);
    }

    /**
     * API: Historial de sesiones de una estación.
     */
    private function setHistorial(): void
    {
        $activoId = $this->idCampo('activo_id', 'ID del equipo');
        $historial = $this->getModel()->historialEstacion($activoId);
        $this->jsonDatos($historial);
    }

    /**
     * API: Tipos de activo para el selector de PC.
     */
    private function setTiposActivo(): void
    {
        $this->jsonDatos($this->getModel()->listarTiposActivo());
    }

    /**
     * API: Obtener una PC para editar.
     */
    private function setObtenerPC(): void
    {
        $id = $this->idCampo('id', 'ID de la PC');
        $pc = $this->getModel()->obtenerPC($id);
        if ($pc) {
            $this->jsonDatos($pc);
        } else {
            $this->jsonFallo('No se encontró la PC.');
        }
    }

    /**
     * API: Crear una PC (activo de cybercafé).
     */
    private function setCrearPC(): void
    {
        if (!$this->requierePostSeguro()) {
            return;
        }

        $datos = $this->normalizar([
            'marca'          => ['label' => 'marca', 'type' => 'texto', 'required' => true, 'min' => 2, 'max' => 100, 'pattern' => Validator::patron('aplicacion.texto_libre'), 'patternMessage' => 'La marca contiene caracteres no permitidos'],
            'descripcion'    => Reglas::descripcion(1000),
            'tipo_activo_id' => Reglas::id('tipo de PC'),
            'activa'         => ['label' => 'estado', 'type' => 'bool', 'required' => false],
        ]);

        $marca       = $datos['marca'];
        $descripcion = $datos['descripcion'];
        $tipoActivo  = $datos['tipo_activo_id'];
        $activa      = $datos['activa'];

        $id = $this->getModel()->crearPC($marca, $descripcion, $tipoActivo, $activa);
        $this->jsonOperacion($id, 'PC creada exitosamente', 'No se pudo crear la PC. Intenta de nuevo.', ['id' => $id]);
    }

    /**
     * API: Actualizar una PC.
     */
    private function setActualizarPC(): void
    {
        if (!$this->requierePostSeguro()) {
            return;
        }

        $datos = $this->normalizar([
            'id'             => Reglas::id('ID de la PC'),
            'marca'          => ['label' => 'marca', 'type' => 'texto', 'required' => true, 'min' => 2, 'max' => 100, 'pattern' => Validator::patron('aplicacion.texto_libre'), 'patternMessage' => 'La marca contiene caracteres no permitidos'],
            'descripcion'    => Reglas::descripcion(1000),
            'tipo_activo_id' => Reglas::id('tipo de PC'),
            'activa'         => ['label' => 'estado', 'type' => 'bool', 'required' => false],
        ]);

        $id          = $datos['id'];
        $marca       = $datos['marca'];
        $descripcion = $datos['descripcion'];
        $tipoActivo  = $datos['tipo_activo_id'];
        $activa      = $datos['activa'];

        $resultado = $this->getModel()->actualizarPC($id, $marca, $descripcion, $tipoActivo, $activa);
        $this->jsonOperacion($resultado, 'PC actualizada exitosamente', 'No se pudo actualizar la PC. Intenta de nuevo.');
    }

    /**
     * API: Cambiar el estado activa/desactivada de una PC.
     */
    private function setCambiarEstadoPC(): void
    {
        if (!$this->requierePostSeguro()) {
            return;
        }

        $id     = $this->idCampo('id', 'ID de la PC');
        $activa = $this->normalizarCampo('activa', $this->get('activa'), ['label' => 'estado', 'type' => 'bool', 'required' => true]);

        $resultado = $this->getModel()->cambiarEstadoPC($id, $activa);
        $this->jsonOperacion($resultado, $activa ? 'PC activada' : 'PC desactivada', 'No se pudo cambiar el estado. Intenta de nuevo.');
    }

    /**
     * API: Eliminar una PC (solo si no tiene sesiones).
     */
    private function setEliminarPC(): void
    {
        if (!$this->requierePostSeguro()) {
            return;
        }

        $id = $this->idCampo('id', 'ID de la PC');

        $resultado = $this->getModel()->eliminarPC($id);
        $this->jsonOperacion($resultado, 'PC eliminada exitosamente', 'No se pudo eliminar la PC. Intenta de nuevo.');
    }

}
