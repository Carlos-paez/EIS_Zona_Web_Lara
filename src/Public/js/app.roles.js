// =====================================================================
// ARCHIVO: app.roles.js
// FUNCIÓN: Maneja toda la interactividad del módulo de Roles y Permisos.
//          Se comunica con el controlador PHP mediante AJAX y permite:
//          - CRUD de roles (Crear, Leer, Actualizar, Eliminar)
//          - Asignación/desasignación de permisos a roles
//          - Asignación de roles a usuarios
//          - Filtros y búsqueda en tabla de roles
// =====================================================================

// Espero a que el DOM esté listo para ejecutar el código
$(function () {
    // URL base de la API del módulo de roles
    // Se concatena con cada acción (listar, crear, actualizar, eliminar, etc.)
    var API = '?pagina=roles&action=';

    // ================================================================
    // FUNCIÓN: refrescarKPI()
    // PROPÓSITO: Actualiza los indicadores (KPIs) de la cabecera:
    //            total de roles, total de usuarios, roles con usuarios
    //            y total de permisos. Hace dos llamadas AJAX paralelas.
    // ================================================================
    function refrescarKPI() {
        // Primera llamada: obtengo la lista de roles para calcular KPIs
        EIS.ajax.get(API + 'listar', {
            showServerError: false,
            onSuccess: function (r) {
                if (!r.data) return;
                var totalRoles = r.data.length; // Cantidad total de roles
                var totalUsuarios = 0; // Acumulador de usuarios
                var conRol = 0; // Contador de roles que tienen al menos 1 usuario

                // Recorro cada rol y sumo sus usuarios
                $.each(r.data, function (i, rol) {
                    totalUsuarios += parseInt(rol.total_usuarios) || 0;
                    if (parseInt(rol.total_usuarios) > 0) conRol++;
                });

                // Actualizo las tarjetas KPI
                $('#kpi-roles').text(totalRoles);       // Total de roles
                $('#kpi-usuarios').text(totalUsuarios); // Total de usuarios con rol
                $('#kpi-con-rol').text(conRol);         // Roles con al menos 1 usuario
            },
            errorMessage: 'No se pudieron cargar los indicadores. Intenta de nuevo.'
        });

        // Segunda llamada: obtengo la lista de permisos para el KPI de permisos
        EIS.ajax.get(API + 'permisos', {
            showServerError: false,
            onSuccess: function (r) {
                if (r.data) {
                    $('#kpi-permisos').text(r.data.length); // Total de permisos registrados
                }
            },
            errorMessage: 'No se pudieron cargar los permisos. Intenta de nuevo.'
        });
    }

    // ================================================================
    // FUNCIÓN: refrescarTabla()
    // PROPÓSITO: Recarga la tabla de roles desde el servidor vía AJAX.
    //            Renderiza cada fila con avatar circular, nombre,
    //            descripción, usuarios asociados y botones de acción.
    // ================================================================
    function refrescarTabla() {
        // GET request para obtener todos los roles
        EIS.ajax.get(API + 'listar', {
            showServerError: false,
            onSuccess: function (r) {
            var tbody = $('#tabla-roles-body'); // <tbody> de la tabla de roles
            tbody.empty(); // Limpio el contenido actual

            // Si no hay roles, muestro mensaje de tabla vacía
            if (!r.data || r.data.length === 0) {
                tbody.html(EIS.filaVacia(5, 'admin_panel_settings', 'No hay roles registrados'));
                EIS.datatableRefresh('.rol-table');
                return;
            }

            // Recorro cada rol recibido del servidor
            $.each(r.data, function (i, rol) {
                // Verifico si el rol tiene usuarios asignados
                var tieneUsuarios = parseInt(rol.total_usuarios) > 0;
                var usuariosBadge = tieneUsuarios
                    ? '<span style="font-weight:600;color:var(--success);">' + rol.total_usuarios + '</span>'  // Verde si tiene
                    : '<span style="color:var(--text-muted);">0</span>'; // Gris si no tiene

                // Paleta de colores para los avatares circulares (se repite cíclicamente)
                var colors = ['#3949ab', '#43a047', '#fb8c00', '#e53935', '#00acc1', '#8e24aa', '#6d4c41', '#546e7a'];
                var color = colors[i % colors.length]; // Asigno color según índice
                var inicial = (rol.nombre || 'R').charAt(0).toUpperCase(); // Primera letra del nombre

                // --- CONSTRUCCIÓN DE LA FILA ---
                var row = '<tr data-id="' + rol.id + '" data-nombre="' + $('<span>').text(rol.nombre).html() + '">';

                // Columna 1: Avatar circular + Nombre del rol
                row += '<td style="padding:0.75rem 1rem;"><div style="display:flex;align-items:center;gap:0.75rem;"><div style="width:38px;height:38px;border-radius:50%;background:linear-gradient(135deg,' + color + ',' + color + 'cc);display:flex;align-items:center;justify-content:center;flex-shrink:0;color:#fff;font-weight:700;font-size:0.9rem;">' + inicial + '</div><div><div style="font-weight:600;font-size:0.9rem;">' + $('<span>').text(rol.nombre).html() + '</div></div></div></td>';

                // Columna 2: Descripción del rol (oculto en móvil)
                row += '<td class="hide-on-small-only" style="padding:0.75rem 1rem;color:var(--text-muted);font-size:0.85rem;">' + $('<span>').text(rol.descripcion || 'Sin descripción').html() + '</td>';

                // Columna 3: Badge con cantidad de usuarios asignados
                row += '<td style="padding:0.75rem 1rem;">' + usuariosBadge + '</td>';

                // Columna 4: Fecha de creación del rol (oculto en móvil)
                var creado = rol.created_at ? String(rol.created_at).split(' ')[0] : '-';
                row += '<td class="hide-on-small-only" style="padding:0.75rem 1rem;color:var(--text-muted);font-size:0.8rem;">' + $('<span>').text(creado).html() + '</td>';

                // Columna 5: Botones de acción (Editar, Permisos, Eliminar)
                row += '<td style="padding:0.75rem 1rem;text-align:right;white-space:nowrap;">';
                row += '<button class="btn-floating waves-effect waves-light indigo tooltipped btn-editar-rol" data-id="' + rol.id + '" data-position="left" data-tooltip="Editar"><i class="material-icons">edit</i></button>';
                row += '<button class="btn-floating waves-effect waves-light grey tooltipped btn-permisos-rol" data-id="' + rol.id + '" data-position="left" data-tooltip="Permisos" style="margin-left:4px;"><i class="material-icons">security</i></button>';
                row += '<button class="btn-floating waves-effect waves-light red tooltipped btn-eliminar-rol" data-id="' + rol.id + '" data-nombre="' + $('<span>').text(rol.nombre).html() + '" data-position="left" data-tooltip="Eliminar" style="margin-left:4px;"><i class="material-icons">delete</i></button>';
                row += '</td></tr>';

                tbody.append(row); // Agrego la fila al tbody
            });

            // Actualizo el contador de resultados
            $('.tooltipped').tooltip();
            EIS.datatableRefresh('.rol-table');
            },
            errorMessage: 'No se pudo cargar la tabla. Intenta de nuevo.'
        });
    }

    // ================================================================
    // FUNCIÓN: aplicarFiltro()
    // PROPÓSITO: Conecta la búsqueda y el filtro (con/sin usuarios) con
    //            DataTables. La parte de con/sin usuarios se resuelve
    //            con un filtro de búsqueda por fila (columna 2).
    // ================================================================
    function aplicarFiltro() {
        if (!(window.jQuery && $.fn.DataTable)) return;
        var dt = $('.rol-table').DataTable();
        if (!dt) return;
        var q = $('#searchRol').val();
        dt.search(q ? q : '').draw();
    }

    // Filtro DataTables para "Con usuarios / Sin usuarios" por columna 2.
    if (window.jQuery && $.fn.DataTable && $.fn.dataTable.ext) {
        $.fn.dataTable.ext.search.push(function (settings, data, dataIndex) {
            var dt = $('.rol-table').DataTable();
            if (settings.nTable !== dt.table().node()) return true; // solo aplica a roles
            var filtro = $('#filterRolEstado').val();
            if (!filtro) return true;
            var usuarios = parseInt(data[2]) || 0;
            if (filtro === 'con-usuarios') return usuarios > 0;
            if (filtro === 'sin-usuarios') return usuarios === 0;
            return true;
        });
    }

    // ================================================================
    // FUNCIÓN: abrirModalRol(titulo, datos)
    // PROPÓSITO: Abre el modal de creación/edición de rol.
    // PARÁMETROS:
    //   titulo - String con el título del modal
    //   datos  - (Opcional) Objeto con datos del rol para editar
    // ================================================================
    function abrirModalRol(titulo, datos) {
        $('#modal-rol-title').text(titulo);       // Título del modal
        $('#modal-rol-icon').text(titulo === 'Nuevo Rol' ? 'add' : 'edit'); // Ícono según acción
        EIS.limpiarErroresFormulario('#formRol'); // Limpio errores de validación previos
        $('#formRol')[0].reset();                 // Reseteo el formulario
        $('#rol-id').val('');                     // Limpio el ID (nuevo rol)

        if (datos) {
            // Si hay datos, cargo los campos para edición
            $('#rol-id').val(datos.id);               // ID del rol
            $('#rol-nombre').val(datos.nombre);       // Nombre
            $('#rol-descripcion').val(datos.descripcion); // Descripción
        }

        $('#modalRol').modal('open'); // Abro el modal de Materialize
        M.updateTextFields();        // Actualizo los labels flotantes
    }

    // ================================================================
    // FUNCIÓN: abrirModalPermisos(rol_id, rol_nombre)
    // PROPÓSITO: Abre el modal de gestión de permisos para un rol.
    //            Agrupa los permisos por módulo para facilitar la
    //            asignación y carga los que ya están asignados.
    // PARÁMETROS:
    //   rol_id     - ID del rol
    //   rol_nombre - Nombre del rol (para mostrar en el título)
    // ================================================================
    function abrirModalPermisos(rol_id, rol_nombre) {
        $('#permisoRolNombre').text(rol_nombre);     // Muestro el nombre del rol
        $('#permisos-rol-id').val(rol_id);           // Guardo el ID del rol
        $('#permisos-container').html('<p style="color:var(--text-muted);text-align:center;">Cargando...</p>'); // Mensaje de carga
        $('#modalPermisos').modal('open');           // Abro el modal

        // Primera llamada: obtengo todos los permisos disponibles (enriquecidos con catálogo)
        EIS.ajax.get(API + 'permisos', {
            showServerError: false,
            showNetworkError: false,
            onSuccess: function (rPermisos) {
            if (!rPermisos.data) {
                $('#permisos-container').html('<p style="color:var(--danger);text-align:center;">No se pudieron cargar los permisos. Intenta de nuevo.</p>');
                return;
            }

            // Segunda llamada: obtengo los permisos ya asignados a este rol
            EIS.ajax.get(API + 'permisosRol', {
                data: { rol_id: rol_id },
                showServerError: false,
                showNetworkError: false,
                onSuccess: function (rAsignados) {
                var asignados = rAsignados.data || []; // IDs de permisos asignados
                var html = '';

                // Agrupo los permisos por módulo.
                var grupos = {};
                var orden = [];
                $.each(rPermisos.data, function (i, p) {
                    var modulo = p.modulo || 'otros';
                    if (!grupos[modulo]) {
                        grupos[modulo] = {
                            etiqueta: p.etiquetaModulo || modulo,
                            icono: p.icono || 'lock_open',
                            items: []
                        };
                        orden.push(modulo);
                    }
                    grupos[modulo].items.push(p);
                });

                // Renderizo cada grupo con su cabecera y permisos.
                $.each(orden, function (idx, modulo) {
                    var grupo = grupos[modulo];

                    // Permiso base del módulo (el que controla el acceso).
                    var baseItem = null;
                    $.each(grupo.items, function (j, item) {
                        if (item.esBase) baseItem = item;
                    });
                    var baseId = baseItem ? String(baseItem.id) : '';

                    html += '<div class="permiso-grupo" style="margin-bottom:1rem;">';
                    html += '  <div style="display:flex;align-items:center;gap:0.5rem;padding:0.5rem 0.75rem;background:linear-gradient(90deg, rgba(57,73,171,0.08) 0%, transparent 100%);border-left:3px solid var(--primary);border-radius:4px;">';
                    html += '    <i class="material-icons" style="color:var(--primary);font-size:1.2rem;">' + $('<span>').text(grupo.icono).html() + '</i>';
                    html += '    <span style="font-weight:600;font-size:0.95rem;">' + $('<span>').text(grupo.etiqueta).html() + '</span>';
                    html += '  </div>';
                    html += '  <div style="display:flex;flex-direction:column;gap:0.4rem;margin-top:0.5rem;padding-left:0.25rem;">';

                    $.each(grupo.items, function (j, p) {
                        var checked = asignados.indexOf(p.id) !== -1; // Verifico si ya está asignado
                        var icono = p.icono || grupo.icono || 'lock_open';
                        var etiqueta = p.etiqueta || p.nombre;

                        // Datos para mantener la coherencia entre el permiso base
                        // del módulo y sus permisos de acción.
                        var atributos = ' data-modulo="' + $('<span>').text(modulo).html() + '"';
                        if (p.esBase) {
                            atributos += ' data-es-base="1"';
                        } else if (baseId) {
                            atributos += ' data-base-id="' + baseId + '"';
                        }

                        // Construyo un item con etiqueta, ícono y toggle switch
                        html += '<div style="display:flex;align-items:center;justify-content:space-between;padding:0.55rem 0.75rem;background:var(--surface-hover);border-radius:8px;">';
                        html += '  <span style="font-weight:500;font-size:0.88rem;display:flex;align-items:center;gap:0.5rem;"><i class="material-icons" style="font-size:1rem;color:var(--text-muted);">' + $('<span>').text(icono).html() + '</i> ' + $('<span>').text(etiqueta).html() + '</span>';
                        // Switch de Materialize: checked si está asignado
                        html += '  <div class="switch"><label><input type="checkbox" class="permiso-checkbox" value="' + p.id + '"' + atributos + (checked ? ' checked' : '') + '><span class="lever"></span></label></div>';
                        html += '</div>';
                    });

                    html += '  </div>';
                    html += '</div>';
                });

                // Inserto los grupos de permisos en el contenedor
                $('#permisos-container').html(html || '<p style="color:var(--text-muted);text-align:center;">No hay permisos disponibles</p>');

                // Coherencia inicial: si el módulo ya tiene alguna acción
                // asignada pero le falta el permiso base, se marca la base.
                $('.permiso-checkbox[data-base-id]').each(function () {
                    if ($(this).is(':checked')) {
                        $('.permiso-checkbox[value="' + $(this).attr('data-base-id') + '"]').prop('checked', true);
                    }
                });
                },
                onError: function () {
                    $('#permisos-container').html('<p style="color:var(--danger);text-align:center;">No se pudieron cargar los permisos del rol. Intenta de nuevo.</p>');
                }
            });
            },
            onError: function () {
                $('#permisos-container').html('<p style="color:var(--danger);text-align:center;">No se pudieron cargar los permisos. Intenta de nuevo.</p>');
            }
        });
    }

    // ================================================================
    // FUNCIÓN: abrirModalAsignar()
    // PROPÓSITO: Abre el modal para asignar un rol a un usuario.
    //            Carga la lista de usuarios y roles desde el servidor
    //            y los muestra en selects.
    // ================================================================
    function abrirModalAsignar() {
        // Limpio y preparo los selects con opción placeholder
        $('#asignar-usuario').empty().append('<option value="" disabled selected>Seleccionar usuario</option>');
        $('#asignar-rol').empty().append('<option value="" disabled selected>Seleccionar rol</option>');

        // Obtengo usuarios y roles del servidor
        EIS.ajax.get(API + 'usuarios', {
            showServerError: false,
            onSuccess: function (r) {
                if (!r.data) return;

                // Lleno el select de usuarios
                $.each(r.data.usuarios, function (i, u) {
                    var estado = u.activo ? '' : ' (Inactivo)'; // Indico si el usuario está inactivo
                    $('#asignar-usuario').append('<option value="' + u.id + '">' + $('<span>').text(u.nombre).html() + ' (' + $('<span>').text(u.username).html() + ') - ' + $('<span>').text(u.rol || 'Sin rol').html() + estado + '</option>');
                });

                // Lleno el select de roles
                $.each(r.data.roles, function (i, rol) {
                    $('#asignar-rol').append('<option value="' + rol.id + '">' + $('<span>').text(rol.nombre).html() + '</option>');
                });

                // (Re)inicializo los selects de Materialize y abro el modal
                EIS.formSelect('#asignar-usuario');
                EIS.formSelect('#asignar-rol');
                $('#modalAsignar').modal('open');
            },
            errorMessage: 'No se pudieron cargar los usuarios. Intenta de nuevo.'
        });
    }

    // ================================================================
    // EVENTOS DE BOTONES
    // ================================================================

    // Botón "Nuevo Rol" en la cabecera
    $(document).on('click', '#btnNuevoRol', function () {
        abrirModalRol('Nuevo Rol', null); // Abre modal vacío para crear
    });

    // Botón "Editar" en cada fila de la tabla
    $(document).on('click', '.btn-editar-rol', function () {
        var id = $(this).data('id'); // ID del rol
        // Cargo los datos del rol vía AJAX
        EIS.ajax.get(API + 'detalle', {
            data: { id: id },
            onSuccess: function (r) {
                abrirModalRol('Editar Rol', r.data); // Abro modal con datos
            },
            errorMessage: EIS.ERROR_CONEXION
        });
    });

    // Botón "Eliminar" en cada fila de la tabla
    $(document).on('click', '.btn-eliminar-rol', function () {
        var id = $(this).data('id');       // ID del rol
        var nombre = $(this).data('nombre'); // Nombre del rol
        // Confirmación antes de eliminar
        if (confirm('¿Eliminar el rol "' + nombre + '"?')) {
            // POST request para eliminar el rol
            EIS.ajax.post(API + 'eliminar', { id: id }, {
                successToast: true,
                onSuccess: function () {
                    refrescarTabla(); // Recargo tabla
                    refrescarKPI();   // Actualizo KPIs
                },
                errorMessage: EIS.ERROR_CONEXION
            });
        }
    });

    // Botón "Permisos" en cada fila de la tabla
    $(document).on('click', '.btn-permisos-rol', function () {
        var id = $(this).data('id'); // ID del rol
        var nombre = $(this).closest('tr').data('nombre') || ''; // Nombre desde la fila
        abrirModalPermisos(id, nombre); // Abro modal de permisos
    });

    // ================================================================
    // EVENTOS DE BOTONES GUARDAR EN MODALES
    // ================================================================

    // Botón "Guardar" en modal de rol
    $('#btnGuardarRol').on('click', function () {
        var $form = $('#formRol');

        // Validación del lado del cliente antes de enviar (si está disponible).
        if (EIS.validarFormulario) {
            var errores = EIS.validarFormulario($form);
            if (Object.keys(errores).length) {
                EIS.mostrarErroresFormulario($form, {
                    error: 'Revisa los campos marcados e intenta de nuevo.',
                    fieldErrors: errores
                });
                return;
            }
        }

        var id = $('#rol-id').val(); // ID del rol (vacío si es nuevo)
        var accion = EIS.accionGuardar(id);
        var data = $form.serialize(); // Envía id, nombre y descripción

        // El envío ya fue validado en el cliente por EIS.validarFormulario;
        // el servidor vuelve a validar (fieldErrors) por seguridad.

        // POST request para crear o actualizar el rol
        EIS.ajax.post(API + accion, data, {
            form: $form,
            successToast: true,
            onSuccess: function () {
                $('#modalRol').modal('close'); // Cierro modal
                refrescarTabla(); // Recargo tabla
                refrescarKPI();   // Actualizo KPIs
            },
            errorMessage: EIS.ERROR_CONEXION
        });
    });

    // Coherencia de permisos: una acción ("modulo:verbo") solo tiene sentido
    // si el módulo tiene marcado su permiso base de acceso.
    $(document).on('change', '.permiso-checkbox', function () {
        var $check = $(this);
        var modulo = String($check.attr('data-modulo') || '');

        // Permiso base: al quitar el acceso al módulo se quitan sus acciones.
        if ($check.is('[data-es-base]')) {
            if (!$check.is(':checked')) {
                $('.permiso-checkbox[data-modulo="' + modulo + '"]').not($check).prop('checked', false);
            }
            return;
        }

        // Acción: al marcarla se marca automáticamente el acceso al módulo.
        var baseId = $check.attr('data-base-id');
        if ($check.is(':checked') && baseId) {
            $('.permiso-checkbox[value="' + baseId + '"]').prop('checked', true);
        }
    });

    // Botón "Guardar" en modal de permisos
    $('#btnGuardarPermisos').on('click', function () {
        var rol_id = $('#permisos-rol-id').val(); // ID del rol
        var permisos = []; // Arreglo de IDs de permisos seleccionados
        // Recojo todos los checkboxes marcados
        $('.permiso-checkbox:checked').each(function () {
            permisos.push($(this).val());
        });

        // POST request para guardar los permisos del rol
        EIS.ajax.post(API + 'guardarPermisos', { rol_id: rol_id, permisos: permisos }, {
            successToast: true,
            onSuccess: function () {
                $('#modalPermisos').modal('close'); // Cierro modal
            },
            errorMessage: EIS.ERROR_CONEXION
        });
    });

    // Botón "Asignar Rol" en modal de asignación
    $('#btnAsignarRol').on('click', function () {
        var usuario_id = $('#asignar-usuario').val(); // ID del usuario seleccionado
        var rol_id = $('#asignar-rol').val();          // ID del rol seleccionado

        // Validación: ambos campos deben estar seleccionados
        if (!usuario_id || !rol_id) {
            EIS.toast('Selecciona un usuario y un rol.', 'red', 'error');
            return;
        }

        // POST request para asignar el rol al usuario
        EIS.ajax.post(API + 'asignarRol', { usuario_id: usuario_id, rol_id: rol_id }, {
            successToast: true,
            onSuccess: function () {
                $('#modalAsignar').modal('close'); // Cierro modal
                refrescarTabla(); // Recargo tabla
                refrescarKPI();   // Actualizo KPIs
            },
            errorMessage: EIS.ERROR_CONEXION
        });
    });

    // Botón "Asignar Rol" en la cabecera (abre el modal de asignación)
    $(document).on('click', '#btnAsignarRolHeader', function () {
        abrirModalAsignar();
    });

    // ================================================================
    // EVENTOS DE FILTROS Y BÚSQUEDA
    // ================================================================

    // Búsqueda y filtro conectados a DataTables
    if (window.EIS && EIS.datatableWireSearch) {
        EIS.datatableWireSearch('.rol-table', '#searchRol');
    } else {
        $('#searchRol').on('keyup', debounce(function () { aplicarFiltro(); }, 300));
    }
    if (window.EIS && EIS.datatableWireColumnFilter && $('#filterRolEstado').length) {
        $('#filterRolEstado').off('change.dt').on('change.dt', function () {
            var dt = $('.rol-table').DataTable();
            if (dt) dt.draw();
        });
    } else {
        $('#filterRolEstado').on('change', function () { aplicarFiltro(); });
    }

    // ================================================================
    // INICIALIZACIÓN DE COMPONENTES MATERIALIZE
    // ================================================================

    // Activo tooltips y modales de Materialize (los selects ya los
    // inicializó app.init.js; aquí NO se vuelve a llamar formSelect()
    // para no duplicar las barras desplegables).
    $('.tooltipped').tooltip();
    $('.modal').modal();

    // Inicializo DataTables sobre la tabla de roles
    if (window.jQuery && $.fn.DataTable) {
        EIS.datatable('.rol-table');
    }

    // ================================================================
    // CARGA INICIAL DE DATOS
    // ================================================================

    refrescarKPI();   // Cargo los indicadores al iniciar
    refrescarTabla(); // Cargo la tabla de roles al iniciar
});
