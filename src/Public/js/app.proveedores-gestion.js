// =====================================================================
// ARCHIVO: app.proveedores-gestion.js
// FUNCIÓN: Maneja la interactividad del módulo de Gestión de Proveedores.
//          CRUD completo de proveedores: listar, crear, editar, eliminar.
// =====================================================================

$(function () {
    var API = '?pagina=proveedores-gestion&action=';

    // ================================================================
    // FUNCIÓN: refrescarKPI()
    // PROPÓSITO: Actualiza el indicador del total de proveedores.
    // ================================================================
    function refrescarKPI() {
        EIS.ajax.get(API + 'kpis', {
            showServerError: false,
            onSuccess: function (r) {
                $('#kpi-total').text(r.data.total);
            },
            errorMessage: 'No se pudieron cargar los indicadores. Intenta de nuevo.'
        });
    }

    // ================================================================
    // FUNCIÓN: refrescarTabla()
    // PROPÓSITO: Recarga la tabla server-side de proveedores.
    // ================================================================
    function refrescarTabla() {
        EIS.datatableReload('#tabla-proveedores');
    }

    // ================================================================
    // FUNCIÓN: aplicarFiltro()
    // PROPÓSITO: Conecta la búsqueda existente a la búsqueda de DataTables.
    // ================================================================
    function aplicarFiltro() {
        if (!(window.jQuery && $.fn.DataTable)) return;
        var dt = $('#tabla-proveedores').DataTable();
        if (dt) {
            dt.search($('#searchProveedorGestion').val() || '');
            dt.draw();
        }
    }

    // ================================================================
    // EVENTOS
    // ================================================================

    // Botón "Nuevo Proveedor"
    $(document).on('click', '.btn-nuevo-proveedor', function () {
        EIS.limpiarErroresFormulario('#form-proveedor');
        $('#proveedor-id').val('');
        $('#form-proveedor')[0].reset();
        $('#modal-proveedor-title').text('Nuevo Proveedor');
        M.updateTextFields();
        $('#modal-proveedor').modal('open');
    });

    // Botón "Editar" en cada fila
    $(document).on('click', '.btn-editar-proveedor', function () {
        var id = $(this).data('id');
        EIS.ajax.get(API + 'detalle', {
            data: { id: id },
            onSuccess: function (r) {
                EIS.limpiarErroresFormulario('#form-proveedor');
                var p = r.data;
                $('#proveedor-id').val(p.id);
                $('#proveedor-rif').val(p.rif);
                $('#proveedor-nombre').val(p.nombre);
                $('#proveedor-email').val(p.email);
                $('#proveedor-telefono').val(p.telefono);
                $('#modal-proveedor-title').text('Editar Proveedor: ' + p.nombre);
                M.updateTextFields();
                $('#modal-proveedor').modal('open');
            },
            errorMessage: EIS.ERROR_CONEXION
        });
    });

    // Submit del formulario (crear o actualizar)
    $('#form-proveedor').on('submit', function (e) {
        e.preventDefault();
        var $form = $(this);

        // La validación del lado del cliente la aplica app.validate.js en la
        // fase de captura del submit (bloquea el envío y marca los campos). El
        // servidor vuelve a validar por seguridad y devuelve "fieldErrors".

        var id = $('#proveedor-id').val();
        var accion = EIS.accionGuardar(id);
        EIS.ajax.form(API + accion, $form, {
            successToast: true,
            onSuccess: function () {
                $('#modal-proveedor').modal('close');
                refrescarKPI();
                refrescarTabla();
            },
            errorMessage: EIS.ERROR_CONEXION
        });
    });

    // Botón "Eliminar" en cada fila
    $(document).on('click', '.btn-eliminar-proveedor', function () {
        var id = $(this).data('id');
        var nombre = $(this).data('nombre');
        if (confirm('¿Eliminar el proveedor "' + nombre + '"?\nNota: No se puede eliminar si tiene solicitudes asociadas.')) {
            EIS.ajax.post(API + 'eliminar', { id: id }, {
                successToast: true,
                onSuccess: function () {
                    refrescarKPI();
                    refrescarTabla();
                },
                errorMessage: EIS.ERROR_CONEXION
            });
        }
    });

    // Búsqueda en tiempo real conectada a DataTables
    if (window.EIS && EIS.datatableWireSearch) {
        EIS.datatableWireSearch('#tabla-proveedores', '#searchProveedorGestion');
    } else {
        $('#searchProveedorGestion').on('keyup', debounce(function () { aplicarFiltro(); }, 300));
    }

    // ================================================================
    // INICIALIZACIÓN
    // ================================================================
    $('.modal').modal();
    $('.tooltipped').tooltip();

    EIS.datatableServer('#tabla-proveedores', {
        url: API + 'dt',
        columns: [
            { data: 'nombre', render: function (d, type, p) {
                var inits = $('<span>').text((p.nombre || '?').substring(0, 2).toUpperCase()).html();
                return '<div style="display:flex;align-items:center;gap:0.75rem;">'
                    + '<div style="width:36px;height:36px;border-radius:50%;background:linear-gradient(135deg,#1565c0,#42a5f5);display:flex;align-items:center;justify-content:center;flex-shrink:0;color:#fff;font-weight:700;font-size:0.8rem;">' + inits + '</div>'
                    + '<div><div style="font-weight:600;font-size:0.9rem;">' + $('<span>').text(p.nombre || '').html() + '</div></div></div>';
            } },
            { data: 'rif', render: function (d) { return $('<span>').text(d || '-').html(); } },
            { data: 'email', render: function (d) { return $('<span>').text(d || '-').html(); } },
            { data: 'telefono', render: function (d) { return $('<span>').text(d || '-').html(); } },
            { data: null, orderable: false, searchable: false, render: function (d, type, p) {
                var nombre = $('<span>').text(p.nombre || '').html();
                return '<button class="btn-floating waves-effect waves-light indigo tooltipped btn-editar-proveedor" data-id="' + p.id + '" data-position="left" data-tooltip="Editar proveedor"><i class="material-icons">edit</i></button>'
                    + '<button class="btn-floating waves-effect waves-light red tooltipped btn-eliminar-proveedor" data-id="' + p.id + '" data-nombre="' + nombre + '" data-position="left" data-tooltip="Eliminar" style="margin-left:4px;"><i class="material-icons">delete</i></button>';
            } }
        ],
        createdRow: function (row, p) {
            $(row).attr('data-id', p.id).attr('data-nombre', $('<span>').text(p.nombre || '').html());
        },
        drawCallback: function () {
            var info = this.api().page.info();
            $('.result-count').text(info.recordsDisplay + ' resultados');
        }
    });
});
