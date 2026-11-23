<?php

namespace App\Controllers;

use App\Core\Reglas;
use App\Core\Logger;
use App\Core\ValidationException;
use App\Core\Validator;
use App\Models\Rol;

class RolController extends BaseController
{
    protected const MODELO = Rol::class;

    public function handle(): void
    {
        header('Content-Type: application/json');

        $action = $this->get('action', '');

        try {
            match ($action) {
                'listar'          => $this->setListar(),
                'detalle'         => $this->setDetalle(),
                'crear'           => $this->setCrear(),
                'actualizar'      => $this->setActualizar(),
                'eliminar'        => $this->setEliminar(),
                'permisos'        => $this->setPermisos(),
                'permisosRol'     => $this->setPermisosRol(),
                'guardarPermisos' => $this->setGuardarPermisos(),
                'usuarios'        => $this->setUsuarios(),
                'asignarRol'      => $this->setAsignarRol(),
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

    private function setDetalle(): void
    {
        $id = $this->idCampo('id', 'ID del rol');
        $rol = $this->getModel()->obtenerRolPorId($id);
        if ($rol) {
            $this->jsonSuccess($rol);
        } else {
            $this->jsonError('No se encontró el rol.', null, 404);
        }
    }

    private function setCrear(): void
    {
        if (!$this->csrfValido()) {
            $this->jsonFallo('La sesión o el formulario expiró. Recarga la página e intenta de nuevo.');
            return;
        }

        $datos = $this->normalizar([
            'nombre'      => ['label' => 'nombre de rol', 'type' => 'texto', 'required' => true, 'min' => 2, 'max' => 50, 'pattern' => Validator::patron('aplicacion.nombre_rol'), 'patternMessage' => 'El nombre del rol contiene caracteres no permitidos'],
            'descripcion' => Reglas::descripcion(500),
        ]);
        $nombre_rol  = $datos['nombre'];
        $descripcion = $datos['descripcion'];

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

    private function setActualizar(): void
    {
        if (!$this->csrfValido()) {
            $this->jsonFallo('La sesión o el formulario expiró. Recarga la página e intenta de nuevo.');
            return;
        }

        $datos = $this->normalizar([
            'id'          => Reglas::id('ID del rol'),
            'nombre'      => ['label' => 'nombre de rol', 'type' => 'texto', 'required' => true, 'min' => 2, 'max' => 50, 'pattern' => Validator::patron('aplicacion.nombre_rol'), 'patternMessage' => 'El nombre del rol contiene caracteres no permitidos'],
            'descripcion' => Reglas::descripcion(500),
        ]);

        $id          = $datos['id'];
        $nombre_rol  = $datos['nombre'];
        $descripcion = $datos['descripcion'];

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

    private function setEliminar(): void
    {
        if (!$this->csrfValido()) {
            $this->jsonError('La sesión o el formulario expiró. Recarga la página e intenta de nuevo.', null, 400);
            return;
        }

        $id = $this->idCampo('id', 'ID del rol');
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

    private function setPermisosRol(): void
    {
        $rol_id = $this->idCampo('rol_id', 'ID del rol');
        $permisos = $this->getModel()->obtenerPermisosPorRol($rol_id);
        $this->jsonSuccess($permisos);
    }

    private function setGuardarPermisos(): void
    {
        if (!$this->csrfValido()) {
            $this->jsonError('La sesión o el formulario expiró. Recarga la página e intenta de nuevo.', null, 400);
            return;
        }

        $rol_id = $this->idCampo('rol_id', 'ID del rol');
        $permisos = $this->get('permisos');
        $permiso_ids = $permisos !== null ? array_values((array)$permisos) : [];
        foreach ($permiso_ids as $p) {
            Validator::entero($p, 'permiso', ['required' => true, 'min' => 1]);
        }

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

    private function setAsignarRol(): void
    {
        if (!$this->csrfValido()) {
            $this->jsonError('La sesión o el formulario expiró. Recarga la página e intenta de nuevo.', null, 400);
            return;
        }

        $usuario_id = $this->idCampo('usuario_id', 'ID del usuario');
        $rol_id = $this->idCampo('rol_id', 'ID del rol');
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
