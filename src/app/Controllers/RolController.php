<?php

namespace App\Controllers;

use App\Core\Logger;
use App\Core\Router;
use App\Core\ValidationException;
use App\Core\Validator;
use App\Models\Rol;

class RolController extends BaseController
{
    private Rol $model;

    public function __construct()
    {
        $this->setModel(new Rol());
    }

    public function getModel(): Rol
    {
        return $this->model;
    }

    public function setModel(Rol $model): self
    {
        $this->model = $model;
        return $this;
    }

    public function handle(): void
    {
        header('Content-Type: application/json');

        $this->cargarRequest();

        $action = $this->get('action', '');

        try {
            match ($action) {
                'listar'          => $this->setListar(),
                'detalle'         => $this->setDetalle($this->get('id')),
                'crear'           => $this->setCrear($this->getAll()),
                'actualizar'      => $this->setActualizar($this->getAll()),
                'eliminar'        => $this->setEliminar($this->get('id'), $this->get('csrf_token')),
                'permisos'        => $this->setPermisos(),
                'permisosRol'     => $this->setPermisosRol($this->get('rol_id')),
                'guardarPermisos' => $this->setGuardarPermisos($this->getAll()),
                'usuarios'        => $this->setUsuarios(),
                'asignarRol'      => $this->setAsignarRol($this->getAll()),
                default           => $this->jsonError('La acción solicitada no es válida.', null, 400),
            };
        } catch (ValidationException $e) {
            $this->jsonValidationException($e);
        } catch (\PDOException $e) {
            Logger::error($e, 'Roles - consulta SQL');
            $this->jsonError('No se pudo conectar con la base de datos. Intenta de nuevo.', null, 500);
        } catch (\InvalidArgumentException $e) {
            $this->jsonError($e->getMessage(), null, 400);
        } catch (\Exception $e) {
            Logger::error($e, 'Roles');
            $this->jsonError('Ocurrió un error interno. Intenta de nuevo.', null, 500);
        }
    }

    private function setListar(): void
    {
        $roles = $this->getModel()->listarRoles();
        $this->jsonSuccess($roles);
    }

    private function setDetalle(mixed $id): void
    {
        $id = Validator::id($id, 'ID del rol');
        $this->set('id', $id);
        $rol = $this->getModel()->obtenerRolPorId($id);
        if ($rol) {
            $this->jsonSuccess($rol);
        } else {
            $this->jsonError('No se encontró el rol.', null, 404);
        }
    }

    private function setCrear(array $datosEntrada): void
    {
        if (!Router::verifyCsrfToken($datosEntrada['csrf_token'] ?? null)) {
            echo json_encode(['success' => false, 'error' => 'La sesión o el formulario expiró. Recarga la página e intenta de nuevo.']);
            return;
        }

        $datos = $this->validarCampos([
            'nombre'      => ['label' => 'nombre de rol', 'type' => 'texto', 'required' => true, 'min' => 2, 'max' => 50, 'pattern' => Validator::patron('aplicacion.nombre_rol'), 'patternMessage' => 'El nombre del rol contiene caracteres no permitidos'],
            'descripcion' => ['label' => 'descripción', 'type' => 'texto', 'required' => false, 'max' => 500, 'pattern' => Validator::patron('aplicacion.descripcion'), 'patternMessage' => 'La descripción contiene caracteres no permitidos'],
        ], $datosEntrada);
        $nombre_rol  = $datos['nombre'];
        $descripcion = $datos['descripcion'];

        $this->set('nombre_rol', $nombre_rol)->set('descripcion', $descripcion);

        if ($this->getModel()->existeNombreRol($nombre_rol)) {
            $this->jsonError('Ya existe un rol registrado con ese nombre.', null, 400);
            return;
        }

        $resultado = $this->getModel()->crearRol($nombre_rol, $descripcion);
        if ($resultado) {
            $this->jsonSuccess(null, 'Rol creado exitosamente');
        } else {
            $this->jsonError('No se pudo crear el rol. Intenta de nuevo.', null, 400);
        }
    }

    private function setActualizar(array $datosEntrada): void
    {
        if (!Router::verifyCsrfToken($datosEntrada['csrf_token'] ?? null)) {
            echo json_encode(['success' => false, 'error' => 'La sesión o el formulario expiró. Recarga la página e intenta de nuevo.']);
            return;
        }

        $datos = $this->validarCampos([
            'id'          => ['label' => 'ID del rol', 'type' => 'id', 'required' => true],
            'nombre'      => ['label' => 'nombre de rol', 'type' => 'texto', 'required' => true, 'min' => 2, 'max' => 50, 'pattern' => Validator::patron('aplicacion.nombre_rol'), 'patternMessage' => 'El nombre del rol contiene caracteres no permitidos'],
            'descripcion' => ['label' => 'descripción', 'type' => 'texto', 'required' => false, 'max' => 500, 'pattern' => Validator::patron('aplicacion.descripcion'), 'patternMessage' => 'La descripción contiene caracteres no permitidos'],
        ], $datosEntrada);

        $id          = $datos['id'];
        $nombre_rol  = $datos['nombre'];
        $descripcion = $datos['descripcion'];

        $this->set('id', $id)
            ->set('nombre_rol', $nombre_rol)
            ->set('descripcion', $descripcion);

        if ($this->getModel()->existeNombreRol($nombre_rol, $id)) {
            $this->jsonError('Ya existe otro rol registrado con ese nombre.', null, 400);
            return;
        }

        $resultado = $this->getModel()->actualizarRol($id, $nombre_rol, $descripcion);
        if ($resultado) {
            $this->jsonSuccess(null, 'Rol actualizado exitosamente');
        } else {
            $this->jsonError('No se pudo actualizar el rol. Intenta de nuevo.', null, 400);
        }
    }

    private function setEliminar(mixed $id, mixed $csrfToken): void
    {
        if (!Router::verifyCsrfToken(is_string($csrfToken) ? $csrfToken : null)) {
            $this->jsonError('La sesión o el formulario expiró. Recarga la página e intenta de nuevo.', null, 400);
            return;
        }

        $id = Validator::id($id, 'ID del rol');
        $this->set('id', $id);
        if ($id === 1) {
            $this->jsonError('No se puede eliminar el rol de Administrador.', null, 400);
            return;
        }
        $resultado = $this->getModel()->eliminarRol($id);
        if ($resultado) {
            $this->jsonSuccess(null, 'Rol eliminado exitosamente');
        } else {
            $this->jsonError('No se puede eliminar el rol porque tiene usuarios asignados.', null, 400);
        }
    }

    private function setPermisos(): void
    {
        $permisos = $this->getModel()->obtenerPermisos();
        $this->jsonSuccess($permisos);
    }

    private function setPermisosRol(mixed $rolId): void
    {
        $rol_id = Validator::id($rolId, 'ID del rol');
        $this->set('rol_id', $rol_id);
        $permisos = $this->getModel()->obtenerPermisosPorRol($rol_id);
        $this->jsonSuccess($permisos);
    }

    private function setGuardarPermisos(array $datosEntrada): void
    {
        if (!Router::verifyCsrfToken($datosEntrada['csrf_token'] ?? null)) {
            $this->jsonError('La sesión o el formulario expiró. Recarga la página e intenta de nuevo.', null, 400);
            return;
        }

        $rol_id = Validator::id($datosEntrada['rol_id'] ?? null, 'ID del rol');
        $permiso_ids = isset($datosEntrada['permisos']) ? array_values((array)$datosEntrada['permisos']) : [];
        foreach ($permiso_ids as $p) {
            Validator::entero($p, 'permiso', ['required' => true, 'min' => 1]);
        }

        $this->set('rol_id', $rol_id)
            ->set('permisos', $permiso_ids);

        $resultado = $this->getModel()->guardarPermisosRol($rol_id, $permiso_ids);
        if ($resultado) {
            $this->jsonSuccess(null, 'Permisos guardados exitosamente');
        } else {
            $this->jsonError('No se pudieron guardar los permisos. Intenta de nuevo.', null, 400);
        }
    }

    private function setUsuarios(): void
    {
        $usuarios = $this->getModel()->obtenerUsuarios();
        $roles = $this->getModel()->obtenerRoles();
        $this->jsonSuccess([
            'usuarios' => $usuarios,
            'roles'    => $roles,
        ]);
    }

    private function setAsignarRol(array $datosEntrada): void
    {
        if (!Router::verifyCsrfToken($datosEntrada['csrf_token'] ?? null)) {
            $this->jsonError('La sesión o el formulario expiró. Recarga la página e intenta de nuevo.', null, 400);
            return;
        }

        $usuario_id = Validator::id($datosEntrada['usuario_id'] ?? null, 'ID del usuario');
        $rol_id = Validator::id($datosEntrada['rol_id'] ?? null, 'ID del rol');
        $this->set('usuario_id', $usuario_id)->set('rol_id', $rol_id);
        if ($rol_id === 1) {
            $this->jsonError('No se puede asignar el rol de Administrador directamente.', null, 400);
            return;
        }
        $resultado = $this->getModel()->asignarRolAUsuario($usuario_id, $rol_id);
        if ($resultado) {
            $this->jsonSuccess(null, 'Rol asignado exitosamente');
        } else {
            $this->jsonError('No se pudo asignar el rol. Intenta de nuevo.', null, 400);
        }
    }
}
