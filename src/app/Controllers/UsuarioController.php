<?php

namespace App\Controllers;

use App\Core\Reglas;
use App\Core\Logger;
use App\Core\ValidationException;
use App\Core\Validator;
use App\Models\Usuario;

class UsuarioController extends BaseController
{
    protected const MODELO = Usuario::class;

    public function handle(): void
    {
        header('Content-Type: application/json');

        $action = $this->get('action', '');

        try {
            match ($action) {
                'dt'           => $this->setDataTable(),
                'listar'       => $this->setListar(),
                'detalle'      => $this->setDetalle(),
                'kpis'         => $this->setKpis(),
                'roles'        => $this->setRoles(),
                'crear'        => $this->setCrear(),
                'actualizar'   => $this->setActualizar(),
                'estado'       => $this->setEstado(),
                'eliminar'     => $this->setEliminar(),
                'password'     => $this->setPassword(),
                default        => $this->jsonSimple(false, null, 'La acción solicitada no es válida.'),
            };
        } catch (ValidationException $e) {
            $this->jsonFallos($e->getMessage(), $e->errores());
        } catch (\PDOException $e) {
            Logger::error($e, 'Usuarios - consulta SQL');
            $msg = $e->getMessage();
            if (str_contains($msg, 'foreign key constraint') || str_contains($msg, 'a foreign key constraint fails')) {
                $this->jsonFallo('No se puede eliminar el usuario porque tiene registros asociados.');
            } elseif (str_contains($msg, 'Duplicate entry')) {
                $this->jsonFallo('El nombre de usuario ya está en uso.');
            } else {
                $this->jsonFallo('No se pudo conectar con la base de datos. Intenta de nuevo.');
            }
        } catch (\InvalidArgumentException $e) {
            $this->jsonFallo($e->getMessage());
        } catch (\Exception $e) {
            Logger::error($e, 'Usuarios');
            $this->jsonFallo('Ocurrió un error interno. Intenta de nuevo.');
        }
    }

    /** Usuarios paginados para DataTables (server-side). */
    private function setDataTable(): void
    {
        $rolId = $this->get('rol');
        $rolId = is_scalar($rolId) ? (int)$rolId : 0;

        $this->jsonDatos($this->getModel()->listarDataTable($this->tablaDatos(), $rolId));
    }

    private function setListar(): void
    {
        $usuarios = $this->getModel()->obtenerTodos();
        $this->jsonDatos($usuarios);
    }

    private function setDetalle(): void
    {
        $id = $this->idCampo('id', 'ID del usuario');
        $usuario = $this->getModel()->obtenerPorId($id);
        if ($usuario) {
            $usuario['activo'] = $usuario['estatus_num'] ?? ($usuario['estatus'] === '1' || $usuario['estatus'] === 'activo' ? '1' : '0');
            $this->jsonDatos($usuario);
        } else {
            $this->jsonFallo('No se encontró el usuario.');
        }
    }

    /**
     * Calcula los KPIs de usuarios una sola vez: lo usan tanto el endpoint
     * AJAX como los datos iniciales de la vista.
     *
     * @return array<string,int>
     */
    private function calcularKpis(): array
    {
        return $this->seguro(
            fn() => $this->getModel()->kpis(),
            [
                'total'           => 0,
                'activos'         => 0,
                'inactivos'       => 0,
                'administradores' => 0,
            ]
        );
    }

    private function setKpis(): void
    {
        $this->jsonDatos($this->calcularKpis());
    }

    /**
     * @return array<string,mixed>
     */
    public function index(): array
    {
        $kpis = $this->calcularKpis();

        return [
            'totalUsuarios' => $kpis['total'],
            'activos'       => $kpis['activos'],
            'inactivos'     => $kpis['inactivos'],
            'adminCount'    => $kpis['administradores'],
        ];
    }

    private function setRoles(): void
    {
        $this->jsonDatos($this->getModel()->obtenerRolesAsignables());
    }

    private function setCrear(): void
    {
        if (!$this->csrfValido()) {
            $this->jsonFallo('La sesión o el formulario expiró. Recarga la página e intenta de nuevo.');
            return;
        }

        $datos = $this->normalizar([
            'user_name' => ['label' => 'nombre de usuario', 'type' => 'username'],
            'nombre'    => ['label' => 'nombre', 'type' => 'texto', 'required' => true, 'min' => 2, 'max' => 100, 'pattern' => Validator::patron('aplicacion.texto_libre'), 'patternMessage' => 'El nombre contiene caracteres no permitidos'],
            'apellido'  => ['label' => 'apellido', 'type' => 'texto', 'required' => false, 'max' => 100, 'pattern' => Validator::patron('aplicacion.texto_libre'), 'patternMessage' => 'El apellido contiene caracteres no permitidos'],
            'email'     => ['label' => 'email', 'type' => 'email', 'required' => true],
            'password'  => ['label' => 'contraseña', 'type' => 'password', 'required' => true, 'min' => 8, 'complejidad' => true],
            'rol'       => ['label' => 'rol', 'type' => 'entero', 'required' => false, 'min' => 1],
        ]);

        $user_name = $datos['user_name'];
        $nombre    = $datos['nombre'];
        $apellido  = $datos['apellido'];
        $email     = $datos['email'];
        $password  = $datos['password'];
        $rol       = $datos['rol'];

        if ($this->getModel()->existeUsername($user_name)) {
            throw new ValidationException(['user_name' => 'Ya existe un usuario con ese nombre de usuario']);
        }

        $resultado = $this->getModel()->crear($user_name, $password, $nombre, $apellido, $email, $rol > 0 ? $rol : null);
        $this->jsonOperacion($resultado, 'Usuario creado exitosamente', 'No se pudo crear el usuario. Intenta de nuevo.');
    }

    private function setActualizar(): void
    {
        if (!$this->csrfValido()) {
            $this->jsonFallo('La sesión o el formulario expiró. Recarga la página e intenta de nuevo.');
            return;
        }

        $datos = $this->normalizar([
            'id'       => Reglas::id('ID del usuario'),
            'nombre'   => ['label' => 'nombre', 'type' => 'texto', 'required' => true, 'min' => 2, 'max' => 100, 'pattern' => Validator::patron('aplicacion.texto_libre'), 'patternMessage' => 'El nombre contiene caracteres no permitidos'],
            'apellido' => ['label' => 'apellido', 'type' => 'texto', 'required' => false, 'max' => 100, 'pattern' => Validator::patron('aplicacion.texto_libre'), 'patternMessage' => 'El apellido contiene caracteres no permitidos'],
            'email'    => ['label' => 'email', 'type' => 'email', 'required' => true],
            'rol'      => ['label' => 'rol', 'type' => 'entero', 'required' => false, 'min' => 1],
            'estatus'  => ['label' => 'estado', 'type' => 'enum', 'allowed' => ['0', '1'], 'required' => true],
            'password' => ['label' => 'contraseña', 'type' => 'password', 'required' => false, 'min' => 8, 'complejidad' => true],
        ]);

        $id       = $datos['id'];
        $nombre   = $datos['nombre'];
        $apellido = $datos['apellido'];
        $email    = $datos['email'];
        $rol      = $datos['rol'];
        $estatus  = $datos['estatus'];
        $password = $datos['password'];

        if ((int)$estatus === 0 && $id === $this->usuarioId()) {
            throw new \InvalidArgumentException('No puedes desactivar tu propio usuario.');
        }

        $resultado = $this->getModel()->actualizar($id, $nombre, $apellido, $email, $rol > 0 ? $rol : null, $estatus);

        if ($resultado && $password !== '') {
            try {
                $resultado = $this->getModel()->actualizarPassword($id, $password);
            } catch (\InvalidArgumentException $e) {
                $this->jsonFallo($e->getMessage());
                return;
            }
        }

        $this->jsonOperacion($resultado, 'Usuario actualizado exitosamente', 'No se pudo actualizar el usuario. Intenta de nuevo.');
    }

    private function setEstado(): void
    {
        if (!$this->csrfValido()) {
            $this->jsonFallo('La sesión o el formulario expiró. Recarga la página e intenta de nuevo.');
            return;
        }

        $datos = $this->normalizar([
            'id'     => Reglas::id('ID del usuario'),
            'activo' => ['label' => 'estado', 'type' => 'bool', 'required' => true],
        ]);

        $id     = $datos['id'];
        $activo = $datos['activo'];

        if ($activo === 0 && $id === $this->usuarioId()) {
            throw new \InvalidArgumentException('No puedes desactivar tu propio usuario.');
        }

        $resultado = $this->getModel()->cambiarEstado($id, $activo === 1);
        $this->jsonOperacion($resultado, $activo ? 'Usuario activado' : 'Usuario desactivado', 'No se pudo cambiar el estado. Intenta de nuevo.');
    }

    private function setPassword(): void
    {
        if (!$this->csrfValido()) {
            $this->jsonFallo('La sesión o el formulario expiró. Recarga la página e intenta de nuevo.');
            return;
        }

        $datos = $this->normalizar([
            'id'       => Reglas::id('ID del usuario'),
            'password' => ['label' => 'contraseña', 'type' => 'password', 'required' => true, 'min' => 8, 'complejidad' => true],
        ]);

        $id       = $datos['id'];
        $password = $datos['password'];

        $resultado = $this->getModel()->actualizarPassword($id, $password);
        $this->jsonOperacion($resultado, 'Contraseña actualizada', 'No se pudo actualizar la contraseña. Intenta de nuevo.');
    }

    private function setEliminar(): void
    {
        if (!$this->csrfValido()) {
            $this->jsonFallo('La sesión o el formulario expiró. Recarga la página e intenta de nuevo.');
            return;
        }

        $id = $this->idCampo('id', 'ID del usuario');
        if ($id === $this->usuarioId()) {
            $this->jsonFallo('No puedes eliminar tu propio usuario.');
            return;
        }

        $resultado = $this->getModel()->eliminar($id);
        $this->jsonOperacion($resultado, 'Usuario eliminado exitosamente', 'No se pudo eliminar el usuario. Intenta de nuevo.');
    }

}