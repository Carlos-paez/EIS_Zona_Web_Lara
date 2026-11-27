<?php

namespace App\Controllers;

use App\Core\DataTable;
use App\Core\Logger;
use App\Core\Model;
use App\Core\ValidationException;
use App\Core\Validator;

abstract class BaseController
{
    /**
     * Modelo principal del controlador. Cada controlador lo declara una sola
     * vez; la clase base se encarga de instanciarlo y compartirlo.
     */
    protected const MODELO = Model::class;

    /**
     * Datos crudos de la petición ($_GET + $_POST). Se leen una sola vez y
     * nunca se modifican: son la fuente de verdad del request.
     */
    private array $request = [];

    /**
     * Datos validados/normalizados. Se asignan una sola vez por acción a
     * través de normalizar(), nunca campo por campo desde los controladores.
     */
    protected array $input = [];

    /** Errores de validación de la petición. */
    protected array $errors = [];

    /** Resultado de la operación. */
    protected array $result = [];

    /**
     * Modelos instanciados durante la petición, indexados por clase. Así un
     * modelo auxiliar (p. ej. Cliente) se crea una sola vez aunque lo usen
     * varios métodos del controlador.
     *
     * @var array<class-string<Model>,Model>
     */
    private array $modelos = [];

    public function __construct()
    {
        // Única lectura del request en toda la petición.
        $this->cargarRequest();
    }

    /**
     * Recarga el request crudo (útil en pruebas o scripts CLI).
     * No altera los datos ya normalizados.
     */
    protected function cargarRequest(): self
    {
        $this->request = array_merge($_GET, $_POST);
        return $this;
    }

    /**
     * Modelo principal del controlador (creado una sola vez).
     */
    public function getModel(): Model
    {
        $clase = static::MODELO;

        if (!isset($this->modelos[$clase])) {
            $this->modelos[$clase] = new $clase();
        }

        return $this->modelos[$clase];
    }

    /**
     * Permite inyectar el modelo (tests, decoradores, etc.).
     */
    public function setModel(Model $model): self
    {
        $this->modelos[static::MODELO] = $model;
        return $this;
    }

    /**
     * Devuelve un modelo auxiliar, instanciándolo como máximo una vez.
     *
     * @param class-string<Model> $clase
     */
    protected function modelo(string $clase): Model
    {
        if (!isset($this->modelos[$clase])) {
            $this->modelos[$clase] = new $clase();
        }

        return $this->modelos[$clase];
    }

    /**
     * Obtener valor del estado de la petición.
     *
     * Prioriza los datos validados; si la acción todavía no normalizó el
     * request, lee directamente el valor crudo (sin volver a setearlo).
     */
    public function get(string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, $this->input)) {
            return $this->input[$key];
        }

        return array_key_exists($key, $this->request) ? $this->request[$key] : $default;
    }

    /**
     * Verifica si existe una clave en el request o en los datos validados.
     */
    public function has(string $key): bool
    {
        return array_key_exists($key, $this->input) || array_key_exists($key, $this->request);
    }

    /**
     * Todos los datos disponibles (crudos + normalizados; estos últimos prevalecen).
     */
    public function getAll(): array
    {
        return array_merge($this->request, $this->input);
    }

    /**
     * Solo los datos ya validados.
     */
    public function getInput(): array
    {
        return $this->input;
    }

    /**
     * Fija los datos validados de una sola vez.
     */
    public function setInput(array $input): self
    {
        $this->input = $input;
        return $this;
    }

    /**
     * Asignar un valor calculado (no perteneciente al request).
     * Los campos del request ya deben estar fijados por normalizar().
     */
    public function set(string $key, mixed $value): self
    {
        $input = $this->getInput();
        $input[$key] = $value;
        return $this->setInput($input);
    }

    /**
     * Limpiar datos validados (el request crudo se mantiene intacto).
     */
    public function clearInput(): self
    {
        return $this->setInput([]);
    }

    /**
     * Valida un esquema contra el request y fija el resultado normalizado
     * de una sola vez. Todos los controladores deben usar este método en
     * lugar de validarCampos() + set() repetidos.
     *
     * @param array<string,array<string,mixed>> $reglas
     * @return array<string,mixed>
     * @throws ValidationException
     */
    protected function normalizar(array $reglas, ?array $origen = null): array
    {
        $datos = $this->validarCampos($reglas, $origen ?? $this->request);
        $this->setInput($datos);
        return $datos;
    }

    /**
     * Normaliza un único campo del request sin reasignar el resto del estado.
     *
     * @param array<string,mixed> $regla
     */
    protected function normalizarCampo(string $campo, mixed $valor, array $regla): mixed
    {
        $datos = $this->validarCampos([$campo => $regla], [$campo => $valor]);
        $this->setInput(array_merge($this->getInput(), $datos));

        return $datos[$campo];
    }

    /**
     * Verifica el token CSRF leyéndolo del request (nunca lo re-asigna).
     */
    protected function csrfValido(): bool
    {
        $token = $this->get('csrf_token');
        return \App\Core\Router::verifyCsrfToken(is_string($token) ? $token : null);
    }

    /**
     * Guard común para acciones AJAX que solo aceptan POST con CSRF válido.
     * Emite la misma respuesta que emitían los controladores por separado.
     */
    protected function requierePostSeguro(): bool
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->jsonFallo('El método de la solicitud no está permitido.');
            return false;
        }

        if (!$this->csrfValido()) {
            $this->jsonFallo('La sesión o el formulario expiró. Recarga la página e intenta de nuevo.');
            return false;
        }

        return true;
    }

    /**
     * Normaliza un campo ID con la regla estándar del sistema.
     */
    protected function idCampo(string $campo, string $label): int
    {
        return $this->normalizarCampo($campo, $this->get($campo), [
            'label' => $label,
            'type'  => 'id',
        ]);
    }

    /**
     * ID del usuario autenticado, con el mismo valor por defecto de siempre.
     */
    protected function usuarioId(): int
    {
        return (int)($_SESSION['user_id'] ?? 0);
    }

    /**
     * Agregar error de validación.
     */
    public function addError(string $field, string $message): self
    {
        $errors = $this->getErrors();
        $errors[$field] = $message;
        return $this->setErrors($errors);
    }

    /**
     * Obtener errores (getter)
     */
    public function getErrors(): array
    {
        return $this->errors;
    }

    /**
     * Reemplazar los errores de validación (setter)
     */
    public function setErrors(array $errors): self
    {
        $this->errors = $errors;
        return $this;
    }

    /**
     * Tiene errores?
     */
    public function hasErrors(): bool
    {
        return !empty($this->getErrors());
    }

    /**
     * Limpiar errores
     */
    public function clearErrors(): self
    {
        return $this->setErrors([]);
    }

    /**
     * Setear resultado
     */
    public function setResult(array $result): self
    {
        $this->result = $result;
        return $this;
    }

    /**
     * Obtener resultado
     */
    public function getResult(): array
    {
        return $this->result;
    }

    /**
     * Datos iniciales que el controlador entrega a la vista.
     *
     * Los módulos sin información propia heredan este comportamiento. Los
     * módulos con KPIs o catálogos lo sobrescriben para consultar SOLAMENTE
     * a través de su modelo; la vista nunca instancia modelos ni accede a BD.
     *
     * @return array<string,mixed>
     */
    public function index(): array
    {
        return [];
    }

    /**
     * Ejecuta una consulta del modelo de forma segura durante el renderizado.
     *
     * Si la consulta falla se registra el error y se entrega el valor por
     * defecto, de modo que la vista reciba siempre datos válidos sin tener
     * que manejar excepciones de base de datos.
     */
    protected function seguro(callable $consulta, mixed $porDefecto): mixed
    {
        try {
            return $consulta() ?? $porDefecto;
        } catch (\Throwable $e) {
            Logger::error($e, 'Datos iniciales de vista (' . static::class . ')');
            return $porDefecto;
        }
    }

    /**
     * Parsea los parámetros del protocolo server-side de DataTables desde
     * el request crudo (draw, start, length, search, columns, order).
     */
    protected function tablaDatos(): DataTable
    {
        return DataTable::desdeRequest($this->getAll());
    }

    /**
     * Respuesta JSON de éxito
     */
    public function jsonSuccess(mixed $data = null, string $message = 'Operación exitosa'): void
    {
        header('Content-Type: application/json');
        echo json_encode([
            'success' => true,
            'data'    => $data,
            'message' => $message
        ]);
        exit;
    }

    /**
     * Respuesta JSON de error
     */
    public function jsonError(string $error, mixed $data = null, int $code = 400): void
    {
        if ($code >= 400 && $code < 600) {
            http_response_code($code);
        }
        header('Content-Type: application/json');
        echo json_encode([
            'success' => false,
            'error'   => $error,
            'data'    => $data
        ]);
        exit;
    }

    /**
     * Respuesta JSON con errores de validación
     */
    public function jsonValidationErrors(?array $errors = null): void
    {
        http_response_code(422);
        header('Content-Type: application/json');
        echo json_encode([
            'success' => false,
            'error'   => 'Revisa los datos del formulario.',
            'errors'  => $errors ?? $this->getErrors()
        ]);
        exit;
    }

    /**
     * Valida un esquema de campos contra el request crudo.
     *
     * @param array<string,array<string,mixed>> $reglas Esquema de validación.
     * @param array<string,mixed>|null          $origen Datos a validar (por defecto el request).
     * @return array<string,mixed>
     * @throws \App\Core\ValidationException
     */
    protected function validarCampos(array $reglas, ?array $origen = null): array
    {
        return Validator::validar($origen ?? $this->request, $reglas);
    }

    /**
     * Respuestas JSON con la forma exacta que ya consume el frontend.
     * No terminan la ejecución: los controladores deciden cuándo retornar.
     */
    protected function jsonSimple(bool $success, mixed $data = null, string $error = ''): void
    {
        header('Content-Type: application/json');
        $result = ['success' => $success];
        if ($data !== null) {
            $result['data'] = $data;
        }
        if ($error !== '') {
            $result['error'] = $error;
        }
        echo json_encode($result);
    }

    protected function jsonDatos(mixed $data): void
    {
        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'data' => $data]);
    }

    protected function jsonFallo(string $error): void
    {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => $error]);
    }

    protected function jsonFallos(string $error, array $fieldErrors): void
    {
        header('Content-Type: application/json');
        echo json_encode([
            'success'     => false,
            'error'       => $error,
            'fieldErrors' => $fieldErrors,
        ]);
    }

    /**
     * Respuesta de una operación con mensaje de éxito/error y datos opcionales.
     */
    protected function jsonOperacion(
        bool $ok,
        string $mensajeExito,
        string $mensajeError,
        mixed $data = null
    ): void {
        header('Content-Type: application/json');
        if ($ok) {
            $result = ['success' => true, 'message' => $mensajeExito];
            if ($data !== null) {
                $result['data'] = $data;
            }
        } else {
            $result = ['success' => false, 'error' => $mensajeError];
        }
        echo json_encode($result);
    }

    /**
     * Responde una ValidationException como HTTP 422 con fieldErrors a nivel
     * raíz, formato que el frontend (EIS.mostrarErroresFormulario) interpreta
     * para marcar cada campo inválido con su propio mensaje.
     */
    public function jsonValidationException(\App\Core\ValidationException $e): void
    {
        http_response_code(422);
        header('Content-Type: application/json');
        echo json_encode([
            'success'     => false,
            'error'       => $e->getMessage(),
            'fieldErrors' => $e->errores(),
        ]);
        exit;
    }

    /**
     * Normaliza un valor según su tipo.
     */
    private function normalizarValor(mixed $value, string $key, string $type): mixed
    {
        return match ($type) {
            'int', 'integer'                       => Validator::entero($value, $key, ['required' => false]),
            'float', 'decimal', 'numeric'          => Validator::decimal($value, $key, ['required' => false]),
            'bool', 'boolean'                      => Validator::bool($value, $key, false),
            'date', 'fecha'                        => Validator::fecha($value, $key, ['required' => false]),
            'email'                                => Validator::email($value, $key, false),
            default                                => Validator::texto($value ?? '', $key, ['required' => false]),
        };
    }

    /**
     * Hidratar desde POST (usando Validator para seguridad).
     * Todos los campos se fijan en una sola asignación.
     */
    public function hydrateFromPost(array $fields): self
    {
        $datos = [];
        foreach ($fields as $key => $type) {
            $datos[$key] = $this->normalizarValor($_POST[$key] ?? null, (string)$key, (string)$type);
        }

        return $this->setInput(array_merge($this->getInput(), $datos));
    }

    /**
     * Hidratar desde GET.
     * Todos los campos se fijan en una sola asignación.
     */
    public function hydrateFromGet(array $fields): self
    {
        $datos = [];
        foreach ($fields as $key => $type) {
            $datos[$key] = $this->normalizarValor($_GET[$key] ?? null, (string)$key, (string)$type);
        }

        return $this->setInput(array_merge($this->getInput(), $datos));
    }
}
