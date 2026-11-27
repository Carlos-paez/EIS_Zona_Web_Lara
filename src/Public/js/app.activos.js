$(function () {
    var API = '?pagina=activos&action=';

    function refrescarKPI() {
        EIS.ajax.get(API + 'kpis', {
            showServerError: false,
            onSuccess: function (r) {
                var d = r.data || {};
                $('#kpi-total').text(d.total || 0);
                $('#kpi-ciber').text(d.ciber || 0);
                $('#kpi-ocupados').text(d.ocupados || 0);
                $('#kpi-inactivos').text(d.inactivos || 0);
            },
            errorMessage: 'No se pudieron cargar los indicadores. Intenta de nuevo.'
        });
    }

    // La tabla es server-side: el servidor envía solo la página visible.
    function refrescarTabla() {
        EIS.datatableReload('#tabla-activos');
    }

    function aplicarFiltro() {
        if (!(window.jQuery && $.fn.DataTable)) return;
        var dt = $('#tabla-activos').DataTable();
        if (!dt) return;
        var q = $('#searchActivo').val();
        var tipo = $('#filterTipo').val() || '';
        dt.search(q ? q : '');
        dt.column(2).search(tipo ? tipo : '', false, false);
        dt.draw();
    }

    $(document).on('click', '.btn-nuevo-activo', function () {
        EIS.limpiarErroresFormulario('#form-activo');
        $('#activo-id').val('');
        $('#form-activo')[0].reset();
        $('#activo-activa').prop('checked', true);
        $('#activo-ciber').prop('checked', false);
        $('#modal-activo-title').text('Nuevo Activo');
        M.FormSelect.init($('#activo-tipo'));
        M.updateTextFields();
        $('#modal-activo').modal('open');
    });

    $(document).on('click', '.btn-editar-activo', function () {
        var id = $(this).data('id');
        EIS.ajax.get(API + 'detalle', {
            data: { id: id },
            onSuccess: function (r) {
                EIS.limpiarErroresFormulario('#form-activo');
                var a = r.data;
                $('#activo-id').val(a.id);
                $('#activo-marca').val(a.marca);
                $('#activo-descripcion').val(a.descripcion);
                $('#activo-tipo').val(String(a.tipo_activo_id));
                M.FormSelect.init($('#activo-tipo'));
                $('#activo-activa').prop('checked', a.activa == 1);
                $('#activo-ciber').prop('checked', a.is_ciber == 1);
                $('#modal-activo-title').text('Editar Activo: ' + a.marca);
                M.updateTextFields();
                $('#modal-activo').modal('open');
            },
            errorMessage: EIS.ERROR_CONEXION
        });
    });

    $('#form-activo').on('submit', function (e) {
        e.preventDefault();
        var $form = $(this);

        // La validación la hace el servidor (PHP): los errores se muestran
        // en pantalla de forma persistente a través de fieldErrors.

        var id = $('#activo-id').val();
        var accion = EIS.accionGuardar(id);
        EIS.ajax.form(API + accion, $form, {
            successToast: true,
            onSuccess: function () {
                $('#modal-activo').modal('close');
                refrescarKPI();
                refrescarTabla();
            },
            errorMessage: EIS.ERROR_CONEXION
        });
    });

    $(document).on('click', '.btn-eliminar-activo', function () {
        var id = $(this).data('id');
        var nombre = $(this).data('nombre');
        if (confirm('¿Eliminar el activo "' + nombre + '"?\nNota: No se puede eliminar si tiene sesiones de cybercafé asociadas.')) {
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

    // Búsqueda y filtro por tipo conectados a DataTables
    if (window.EIS && EIS.datatableWireSearch) {
        EIS.datatableWireSearch('#tabla-activos', '#searchActivo');
    } else {
        $('#searchActivo').on('keyup', debounce(function () { aplicarFiltro(); }, 300));
    }
    if (window.EIS && EIS.datatableWireColumnFilter && $('#filterTipo').length) {
        EIS.datatableWireColumnFilter('#tabla-activos', '#filterTipo', 2);
    } else {
        $('#filterTipo').on('change', function () { aplicarFiltro(); });
    }

    refrescarKPI();
    $('.modal').modal();
    $('.tooltipped').tooltip();
    M.FormSelect.init($('#filterTipo'));

    EIS.datatableServer('#tabla-activos', {
        url: API + 'dt',
        columns: [
            { data: 'marca', render: function (d) { return $('<span>').text(d || '').html(); } },
            { data: 'descripcion', render: function (d) { return $('<span>').text(d || '-').html(); } },
            { data: 'nombre_tipo', render: function (d) { return $('<span>').text(d || '-').html(); } },
            { data: null, orderable: false, searchable: false, render: function (d, type, a) {
                if (a.activa == 0) {
                    return '<span class="new badge red" data-badge-caption="">Inactivo</span>';
                }
                return a.estado === 'ocupada'
                    ? '<span class="new badge orange" data-badge-caption="">Ocupada</span>'
                    : '<span class="new badge green" data-badge-caption="">Activo</span>';
            } },
            { data: null, orderable: false, searchable: false, render: function (d, type, a) {
                var nombre = $('<span>').text((a.marca || '') + ' ' + (a.descripcion || '')).html();
                return '<button class="btn-floating waves-effect waves-light indigo tooltipped btn-editar-activo" data-id="' + a.id + '" data-position="left" data-tooltip="Editar activo"><i class="material-icons">edit</i></button>'
                    + '<button class="btn-floating waves-effect waves-light red tooltipped btn-eliminar-activo" data-id="' + a.id + '" data-nombre="' + nombre + '" data-position="left" data-tooltip="Eliminar" style="margin-left:4px;"><i class="material-icons">delete</i></button>';
            } }
        ],
        createdRow: function (row, a) {
            $(row).attr('data-id', a.id);
        },
        drawCallback: function () {
            var info = this.api().page.info();
            $('.result-count').text(info.recordsDisplay + ' resultados');
        }
    });
});
