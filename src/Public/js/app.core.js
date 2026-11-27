// =====================================================================
// ARCHIVO: app.core.js
// FUNCIÓN: Define el namespace global "EIS" y funciones utilitarias
//          compartidas por todos los módulos del sistema.
// =====================================================================

// Creo el objeto global EIS que servirá como namespace para evitar
// colisiones con otras variables/objetos en el ámbito global
var EIS = {};

// Texto y piezas repetidas en todos los módulos del sistema.
EIS.ERROR_CONEXION = 'No se pudo conectar con el servidor. Intenta de nuevo.';

EIS.accionGuardar = function (id) {
    return id ? 'actualizar' : 'crear';
};

EIS.filaVacia = function (colspan, icono, texto, compacta) {
    var estilo = compacta
        ? 'text-align:center;color:var(--text-muted);'
        : 'text-align:center;padding:2rem;color:var(--text-muted);';
    var htmlIcono = icono
        ? '<i class="material-icons" style="font-size:2.5rem;display:block;margin-bottom:0.5rem;">' + icono + '</i>'
        : '';
    return '<tr><td colspan="' + colspan + '" style="' + estilo + '">' + htmlIcono + texto + '</td></tr>';
};

// =====================================================================
// FUNCIÓN: debounce(fn, delay)
// PROPÓSITO: Limita la frecuencia de ejecución de una función.
//            Es útil para eventos que se disparan frecuentemente
//            como "keyup", "scroll", "resize".
// PARÁMETROS:
//   fn    - Función a ejecutar
//   delay - Milisegundos de espera después del último disparo
// RETORNA: Una función wrapper que ejecuta fn solo después de que
//          hayan transcurrido 'delay' ms sin una nueva llamada.
// =====================================================================
function debounce(fn, delay) {
    var timer; // Almacena el identificador del setTimeout
    return function () {
        var ctx = this, args = arguments; // Preservo el contexto y los argumentos
        clearTimeout(timer); // Cancelo el timer anterior
        timer = setTimeout(function () { fn.apply(ctx, args); }, delay); // Programo nueva ejecución
    };
}

// =====================================================================
// FUNCIÓN: filtrarTabla(inputSelector, tableSelector, colIndex)
// PROPÓSITO: Filtra las filas de una tabla HTML según el texto ingresado
//            en un campo de búsqueda. Si se especifica colIndex, busca
//            solo en esa columna; si no, busca en toda la fila.
// PARÁMETROS:
//   inputSelector  - Selector CSS del campo de búsqueda
//   tableSelector  - Selector CSS de la tabla a filtrar
//   colIndex       - (Opcional) Índice de la columna (0-based) donde buscar
// =====================================================================
function filtrarTabla(inputSelector, tableSelector, colIndex) {
    // Obtengo el texto de búsqueda en minúsculas para comparación sin sensibilidad a mayúsculas
    var q = $(inputSelector).val().toLowerCase();
    // Recorro cada fila (<tr>) del <tbody> de la tabla
    $(tableSelector + ' tbody tr').each(function () {
        var $row = $(this);
        // Si se especificó colIndex, busco solo en esa columna; si no, en toda la fila
        var text = colIndex !== undefined
            ? $row.find('td').eq(colIndex).text().toLowerCase()
            : $row.text().toLowerCase();
        // Muestro u oculto la fila según si el texto contiene la búsqueda
        $row.toggle(text.indexOf(q) !== -1);
    });
    // Actualizo el contador de resultados visibles vs totales
    var visibles = $(tableSelector + ' tbody tr:visible').length;
    var total = $(tableSelector + ' tbody tr').length;
    $(tableSelector).closest('.card').find('.result-count').text('Mostrando ' + visibles + ' de ' + total + ' resultados');
}

// =====================================================================
// MÉTODO: EIS.toast(msg, color, icon, options)
// PROPÓSITO: Muestra una notificación tipo "toast" usando jQuery Toast.
//            Es el método estándar para mostrar mensajes al usuario.
// PARÁMETROS:
//   msg     - Texto del mensaje a mostrar
//   color   - Clase CSS de color (ej: 'red', 'green', 'indigo')
//   icon    - Nombre del ícono Material Icons (ej: 'check_circle', 'error')
//   options - (Opcional) Ajustes finos del toast:
//             heading  : título corto que aparece encima del mensaje
//             hideAfter: milisegundos antes de ocultarse (false = fijo)
//             position : 'top-right' | 'top-left' | 'bottom-right' | ...
//             stack    : máximo de toasts visibles apilados
//             className: clase CSS extra para el toast
//             loader   : muestra la barra de progreso inferior
// =====================================================================
EIS.toast = function (msg, color, icon, options) {
    color = color || 'indigo'; // Color por defecto: índigo
    icon = icon || 'check_circle'; // Ícono por defecto: check_circle
    options = options || {};

    // jQuery Toast Plugin (local): estándar visual en todo el sistema.
    if (window.jQuery && typeof $.toast === 'function') {
        var tipo = 'info';
        var fondo = '#1a237e';
        var c = String(color).toLowerCase();

        if (c.indexOf('green') !== -1 || c.indexOf('success') !== -1) {
            tipo = 'success';
            fondo = '#1b5e20';
        } else if (c.indexOf('red') !== -1 || c.indexOf('danger') !== -1) {
            tipo = 'error';
            fondo = '#b71c1c';
        } else if (c.indexOf('orange') !== -1 || c.indexOf('amber') !== -1 ||
                   c.indexOf('yellow') !== -1 || c.indexOf('warning') !== -1) {
            tipo = 'warning';
            fondo = '#e65100';
        } else if (c.indexOf('indigo') !== -1 || c.indexOf('blue') !== -1 ||
                   c.indexOf('info') !== -1) {
            tipo = 'info';
            fondo = '#1a237e';
        }

        $.toast({
            text: msg,
            heading: options.heading || '',
            icon: tipo,
            position: options.position || 'top-right',
            hideAfter: (options.hideAfter !== undefined) ? options.hideAfter : 3500,
            stack: (options.stack !== undefined) ? options.stack : 5,
            loader: options.loader === true,
            loaderBg: '#ffffff',
            allowToastClose: true,
            showHideTransition: 'slide',
            bgColor: fondo,
            textColor: '#ffffff',
            textAlign: 'left',
            'class': options.className || ''
        });
        return;
    }

    // Respaldo: toast de Materialize si el plugin no está disponible.
    var titulo = options.heading
        ? '<strong style="display:block;margin-bottom:0.15rem;">' + options.heading + '</strong>'
        : '';
    var html = '<i class="material-icons left" style="font-size:1.2rem;">' + icon + '</i>' +
        titulo + msg;
    M.toast({
        html: html,
        classes: color + ' rounded',
        displayLength: (options.hideAfter !== undefined) ? options.hideAfter : 3000
    });
};

// =====================================================================
// MÉTODO: EIS.formSelect(sel)
// PROPÓSITO: (Re)inicializa de forma SEGURA un <select> de Materialize.
//            A diferencia de $('select').formSelect(), destruye primero
//            la instancia existente para evitar que Materialize vuelva a
//            envolver el <select> (lo que deja barras desplegables
//            duplicadas y huérfanas en la página, sobre todo en modales).
//            Útil cuando un formulario/modal repuebla las opciones de un
//            select dinámicamente (destroy + formSelect).
// PARÁMETROS:
//   sel - Selector o elemento jQuery del <select> a (re)inicializar
// =====================================================================
EIS.formSelect = function (sel) {
    var $sel = $(sel);
    $sel.each(function () {
        var inst = M.FormSelect.getInstance(this);
        if (inst) {
            inst.destroy();
        }
        $(this).formSelect();
    });
    // Re-inyecto la barra de búsqueda en las barras desplegables recién
    // creadas (app.selects.js expone habilitarBusquedaEnSelects).
    if (window.EIS && EIS.habilitarBusquedaEnSelects) {
        EIS.habilitarBusquedaEnSelects();
    }
    return $sel;
};

// =====================================================================
// MÉTODO: EIS.limpiarErroresFormulario(form)
// PROPÓSITO: Elimina los mensajes de error y los resaltados que dejó la
//            función EIS.mostrarErroresFormulario en un formulario.
//            Se invoca antes de cada envío y cuando el usuario corrige.
// PARÁMETROS:
//   form - Elemento <form> (o selector/objeto jQuery del formulario)
// =====================================================================
EIS.limpiarErroresFormulario = function (form) {
    var $form = $(form);
    if (!$form.length) return;

    // Quito los mensajes por campo (validación propia, del plugin o del servidor)
    $form.find('.eis-field-feedback, .eis-field-error, .eis-field-hint').remove();

    // Quito todos los estados visuales que añade la validación
    $form.find('.eis-field-status').remove();
    $form.find('.eis-has-status').removeClass('eis-has-status');
    $form.find('.eis-invalid, .eis-valid, .invalid').each(function () {
        $(this)
            .removeClass('eis-invalid eis-valid invalid')
            .removeAttr('aria-invalid')
            .removeAttr('aria-describedby');
    });

    // Elimino el panel de errores global del formulario
    $form.find('.eis-form-error').remove();
    $form.removeData('eisToastTs eisToastMsg');
};

// =====================================================================
// MÉTODO: EIS.mostrarErroresFormulario(form, data)
// PROPÓSITO: Muestra en pantalla los errores de validación que devolvió
//            el servidor (PHP). Si la respuesta trae "fieldErrors" (mapa
//            campo => mensaje), marca cada campo en rojo con su mensaje;
//            siempre muestra además un panel rojo con el mensaje general.
//            El usuario ve el error de forma persistente, no como toast.
// PARÁMETROS:
//   form - Elemento <form> donde se mostrarán los errores
//   data - Objeto de respuesta del servidor (JSON.parse ya hecho)
// =====================================================================
EIS.mostrarErroresFormulario = function (form, data) {
    var $form = $(form);
    if (!$form.length) return;

    // Guardo el último aviso antes de limpiar: limpiarErroresFormulario
    // reinicia la memoria de toasts y aquí se decide si repetirlo.
    var previoToast = $form.data('eisToastTs') || 0;
    var previoMsg = $form.data('eisToastMsg') || '';

    EIS.limpiarErroresFormulario($form);

    // --- Errores por campo --------------------------------------------
    // Se aceptan tanto a nivel raíz (fieldErrors) como anidados en data
    // (data.fieldErrors) para tolerar distintos formatos de respuesta.
    var fieldErrors = (data && data.fieldErrors)
        ? data.fieldErrors
        : (data && data.data && data.data.fieldErrors) ? data.data.fieldErrors : {};

    var nombres = Object.keys(fieldErrors);

    $.each(fieldErrors, function (name, msg) {
        var $field = $form.find('[name="' + name + '"]').first();
        if (!$field.length) return;

        // Uso el mismo pintado que la validación en tiempo real para que el
        // error del servidor se vea exactamente igual que el del navegador.
        if (typeof EIS.marcarErrorCampo === 'function') {
            EIS.marcarErrorCampo($field, msg);
            return;
        }

        // Respaldo si app.validate.js no estuviera cargado.
        var $wrap = $field.closest('.input-field').length
            ? $field.closest('.input-field')
            : $field.closest('.select-wrapper').length
                ? $field.closest('.select-wrapper')
                : $field.parent();

        if ($field.is('select, input[type="checkbox"], input[type="radio"]')) {
            $wrap.addClass('invalid eis-invalid');
        } else {
            $field.addClass('invalid eis-invalid');
        }

        $('<div class="eis-field-error helper-text"></div>')
            .text(msg)
            .appendTo($wrap);
    });

    // --- Panel de error global ----------------------------------------
    var msg = (data && data.error) ? data.error : 'Completa los campos obligatorios antes de continuar.';
    var $panel = $('<div class="card-panel eis-form-error" role="alert" aria-live="assertive"></div>');
    var $icono = $(
        '<div class="eis-form-error-icon" aria-hidden="true">' +
        '<i class="material-icons">error_outline</i></div>'
    );
    var $cuerpo = $('<div class="eis-form-error-body"></div>');
    $('<strong class="eis-form-error-title"></strong>').text(msg).appendTo($cuerpo);

    if (nombres.length) {
        var $lista = $('<ul class="eis-form-error-list"></ul>');
        $.each(nombres.slice(0, 6), function (_, name) {
            var $field = $form.find('[name="' + name + '"]').first();
            var etiqueta = '';

            if (typeof EIS.etiquetaCampo === 'function' && $field.length) {
                etiqueta = EIS.etiquetaCampo($field[0]);
            }
            if (!etiqueta) etiqueta = String(name).replace(/[_\-]+/g, ' ');

            var $item = $('<li></li>');
            $('<button type="button" class="eis-form-error-link"></button>')
                .attr('data-field', name)
                .text(etiqueta + ': ' + fieldErrors[name])
                .appendTo($item);
            $lista.append($item);
        });
        if (nombres.length > 6) {
            var restantes = nombres.length - 6;
            $('<li class="eis-form-error-more"></li>')
                .text('y ' + restantes + (restantes === 1 ? ' campo más con errores.' : ' campos más con errores.'))
                .appendTo($lista);
        }
        $cuerpo.append($lista);
    }

    $panel.append($icono, $cuerpo);
    $form.prepend($panel);

    // Al pulsar un error del resumen, llevo el foco al campo correspondiente.
    $panel.on('click', '.eis-form-error-link', function (e) {
        e.preventDefault();
        var $field = $form.find('[name="' + $(this).attr('data-field') + '"]').first();
        if (!$field.length) return;
        $field.trigger('focus');
        if ($field.is('select')) {
            var dropdown = $field.closest('.select-wrapper').find('input.select-dropdown').first();
            if (dropdown.length) dropdown.trigger('focus');
        }
    });

    // Notificación no intrusiva con jQuery Toast Plugin. Se evita repetir el
    // mismo aviso si el usuario vuelve a enviar en pocos segundos.
    var ahoraToast = Date.now();
    if (EIS.toast) {
        if (msg !== previoMsg || (ahoraToast - previoToast) > 3000) {
            EIS.toast(msg, 'red', 'error', {
                heading: 'Revisa el formulario',
                hideAfter: 4500,
                className: 'eis-toast-form',
                stack: 3
            });
        }
        $form.data('eisToastTs', ahoraToast);
        $form.data('eisToastMsg', msg);
    }

    // Enfoque el primer campo con error para que el usuario lo corrija rápido
    var $firstError = $form.find('.eis-invalid').first();
    if ($firstError.length) {
        var $target = $firstError.is('input, select, textarea')
            ? $firstError
            : $firstError.find('input, select, textarea').first();
        if ($target.length) {
            setTimeout(function () { $target.trigger('focus'); }, 150);
        }
    }
};

// =====================================================================
// MÉTODO: EIS.mostrarErrorAnexo(form, data)
// PROPÓSITO: Similar a EIS.mostrarErroresFormulario pero para formularios
//            que ya tienen su propio contenedor de error (p. ej. el
//            cybercafé con <div id="pcFormError">). Rellena ese contenedor
//            con el mensaje del servidor y lo desliza a la vista.
// PARÁMETROS:
//   form      - Elemento <form> que contiene el contenedor de error
//   errorSelector - Selector del contenedor de error dentro del form
//   data      - Objeto de respuesta del servidor
// =====================================================================
EIS.mostrarErrorAnexo = function (form, errorSelector, data) {
    var $form = $(form);
    if (!$form.length) return;
    var $panel = $form.find(errorSelector);
    if (!$panel.length) return;
    var msg = (data && data.error) ? data.error : 'Ocurrió un error. Verifica los datos e intenta de nuevo.';
    $panel.find('.pc-form-error-message').text(msg);
    $panel.find('.pc-form-error-message').html(msg.replace(/\n/g, '<br>'));
    $panel.slideDown(250);
};

// =====================================================================
// INTEGRACIÓN CON JQUERY DATATABLES
// Funciones utilitarias para inicializar y manejar DataTables de forma
// consistente en todos los módulos. Se apoyan en DataTables 1.13.x
// (jquery.dataTables.min.js) y en la integración dataTables.materialize.js
// que ya define los valores por defecto (es/fest, dom, etc.).
// =====================================================================

// Comprueba si la librería DataTables ya está disponible.
function eisDataTablesDisponible() {
    return !!(window.jQuery && $.fn && $.fn.dataTable && $.fn.dataTable.version);
}

// ---------------------------------------------------------------------
// EIS.datatable(selector, opts)
// Inicializa DataTables sobre una tabla existente (o devuelve la API si
// ya está inicializada). Los "opts" permiten sobrescribir la config por
// defecto. Se ignoran las filas de "tabla vacía" (con <td colspan>).
// ---------------------------------------------------------------------
EIS.datatable = function (selector, opts) {
    opts = opts || {};
    var $table = $(selector);
    if (!$table.length) return null;
    if ($.fn.DataTable && $.fn.DataTable.isDataTable($table)) {
        return $table.DataTable();
    }

    // Opciones por defecto compartidas
    var defaults = {
        pageLength: 10,
        lengthMenu: [5, 10, 25, 50],
        orderClasses: false,
        // Se renderizan filas desde el DOM inicial; DataTables gestiona
        // búsqueda/paginación sobre ellas en memoria.
        searching: true,
        paging: true,
        info: true
    };

    // Filtro el DOM: quito las filas de "sin datos" (colspan) para no
    // romper el conteo de columnas de DataTables.
    $table.find('tbody tr').each(function () {
        if ($(this).find('td[colspan]').length) {
            $(this).remove();
        }
    });

    var config = $.extend(true, {}, defaults, opts);
    return $table.DataTable(config);
};

// ---------------------------------------------------------------------
// EIS.datatableRefresh(selector)
// Tras re-renderizar el <tbody> por AJAX (los módulos vacían y llenan
// las filas con HTML), esta función vuelve a cargar las filas desde el
// DOM actual y redibuja la tabla conservando búsqueda/paginación.
// ---------------------------------------------------------------------
EIS.datatableRefresh = function (selector) {
    var $table = $(selector);
    if (!$table.length) return;
    if (!$.fn.DataTable || !$.fn.DataTable.isDataTable($table)) {
        // Si aún no se inicializó, lo hacemos ahora con la config base.
        EIS.datatable(selector);
        return;
    }
    var dt = $table.DataTable();

    // Quito filas de "sin datos" (colspan) y desengancho las filas reales
    // antes de limpiar DataTables para no perder nodos ni duplicarlos.
    $table.find('tbody tr').each(function () {
        if ($(this).find('td[colspan]').length) {
            $(this).remove();
        }
    });
    var $rows = $table.find('tbody tr').detach();

    dt.clear();
    if ($rows.length) {
        dt.rows.add($rows);
    }
    dt.draw();

    // Re-inicializo tooltips Materialize de los nuevos botones.
    if (window.M && M.Tooltip) {
        try { $('.tooltipped').tooltip(); } catch (e) {}
    }
    return dt;
};

// ---------------------------------------------------------------------
// EIS.datatableWireSearch(selector, inputSelector)
// Conecta un input de búsqueda existente a la búsqueda global de
// DataTables (equivale a .search()). Útil para los módulos que ya
// tienen su propia barra de búsqueda.
// ---------------------------------------------------------------------
EIS.datatableWireSearch = function (selector, inputSelector) {
    var $input = $(inputSelector);
    if (!$input.length) return;
    var timer;
    $input.off('keyup.dt search.dt input.dt').on('keyup.dt input.dt', function () {
        clearTimeout(timer);
        var self = this;
        timer = setTimeout(function () {
            var dt = $(selector).DataTable();
            if (dt) {
                dt.search(self.value.trim()).draw();
            }
        }, 250);
    });
};

// ---------------------------------------------------------------------
// EIS.datatableWireColumnFilter(selector, selectSelector, columnIndex)
// Conecta un <select> existente a un filtro de columna de DataTables,
// de modo que al cambiar el filtro se filtre por esa columna.
// ---------------------------------------------------------------------
EIS.datatableWireColumnFilter = function (selector, selectSelector, columnIndex) {
    var $select = $(selectSelector);
    if (!$select.length) return;
    $select.off('change.dt').on('change.dt', function () {
        var dt = $(selector).DataTable();
        if (!dt) return;
        var val = $(this).val();
        dt.column(columnIndex).search(val ? val.toString() : '').draw();
    });
};

// ---------------------------------------------------------------------
// EIS.datatableDestroy(selector)
// Destruye una instancia de DataTables (envuelve la tabla correctamente)
// sin quitar la etiqueta. Útil al reconstruir una tabla por completo.
// ---------------------------------------------------------------------
EIS.datatableDestroy = function (selector) {
    var $table = $(selector);
    if ($.fn.DataTable && $.fn.DataTable.isDataTable($table)) {
        $table.DataTable().destroy();
        $table.removeClass('dataTable');
        $table.find('.dataTables_empty').remove();
    }
};

// ---------------------------------------------------------------------
// EIS.datatableServer(selector, opts)
// Inicializa DataTables en modo serverSide contra un endpoint del sistema.
// La paginación, búsqueda global, filtro por columna y ordenación se
// resuelven en PHP: el navegador solo recibe la página visible.
//
// El backend responde { success:true, data:{ draw, recordsTotal,
// recordsFiltered, data:[...] } }. dataFilter extrae ese payload para
// entregárselo a DataTables en el formato nativo del protocolo.
//
// Opciones propias:
//   url       - endpoint ?pagina=modulo&action=dt
//   ajaxData  - función(d) => parámetros extra enviados al servidor
//   columns   - definiciones estándar de DataTables (data/render/orderable)
// ---------------------------------------------------------------------
EIS.datatableServer = function (selector, opts) {
    opts = opts || {};
    var $table = $(selector);
    if (!$table.length) return null;
    if ($.fn.DataTable && $.fn.DataTable.isDataTable($table)) {
        return $table.DataTable();
    }

    // La fila "Cargando..." no debe contar como fila de datos.
    $table.find('tbody tr').each(function () {
        if ($(this).find('td[colspan]').length) $(this).remove();
    });

    var ultimoDraw = 0;
    var drawUsuario = typeof opts.drawCallback === 'function' ? opts.drawCallback : null;

    var defaults = {
        processing: true,
        serverSide: true,
        pageLength: 10,
        lengthMenu: [5, 10, 25, 50],
        orderClasses: false,
        order: [],
        searching: true,
        paging: true,
        info: true,
        ajax: {
            url: opts.url,
            type: 'GET',
            data: function (d) {
                ultimoDraw = d.draw;
                if (typeof opts.ajaxData === 'function') {
                    $.extend(d, opts.ajaxData(d) || {});
                }
            },
            dataFilter: function (raw) {
                var respuesta;
                try {
                    respuesta = JSON.parse(raw);
                } catch (e) {
                    return raw;
                }
                var payload = (respuesta && respuesta.success !== false)
                    ? respuesta.data
                    : null;
                if (!payload || typeof payload.recordsFiltered === 'undefined') {
                    return JSON.stringify({
                        draw: ultimoDraw,
                        recordsTotal: 0,
                        recordsFiltered: 0,
                        data: [],
                        error: (respuesta && respuesta.error) || 'No se pudieron cargar los datos.'
                    });
                }
                return JSON.stringify(payload);
            },
            error: function (xhr) {
                if (xhr && xhr.status === 403 && typeof EIS.toast === 'function') {
                    EIS.toast('No tienes permisos para consultar estos datos.', 'red', 'error');
                }
            }
        },
        drawCallback: function () {
            if (window.M && M.Tooltip) {
                try { $table.find('.tooltipped').tooltip(); } catch (e) {}
            }
            if (drawUsuario) drawUsuario.apply(this, arguments);
        }
    };

    var config = $.extend(true, {}, defaults, opts);
    delete config.url;
    delete config.ajaxData;
    config.drawCallback = defaults.drawCallback;

    return $table.DataTable(config);
};

// ---------------------------------------------------------------------
// EIS.datatableReload(selector, resetPaging)
// Recarga una tabla server-side tras crear/editar/eliminar registros.
// Por defecto vuelve a la primera página para que el cambio sea visible.
// ---------------------------------------------------------------------
EIS.datatableReload = function (selector, resetPaging) {
    var $table = $(selector);
    if (!$table.length || !$.fn.DataTable || !$.fn.DataTable.isDataTable($table)) {
        return null;
    }
    var dt = $table.DataTable();
    dt.ajax.reload(null, resetPaging !== false);
    return dt;
};

// =====================================================================
// SPINNER GLOBAL DE CARGA (3D TOWER LOADER)
// Provee control programático y automático para todas las peticiones
// y formularios de la aplicación.
// Aparece de inmediato desde el primer milisegundo de cada acción.
// =====================================================================
(function ($) {
    'use strict';

    var pendingRequests = 0;
    var overlayId = 'eisGlobalLoaderOverlay';
    var textId = 'eisGlobalLoaderText';
    var showTime = 0;
    var minDisplayMs = 500; // Mantiene el spinner visible al menos 500ms para evitar parpadeos instantáneos

    function ensureLoaderDom() {
        if ($('#' + overlayId).length === 0) {
            var html = [
                '<div id="' + overlayId + '" class="eis-loader-overlay" aria-live="assertive" aria-label="Cargando">',
                '  <div class="eis-loader-content">',
                '    <div class="eis-loader-wrapper">',
                '      <div class="eis-tower-loader">',
                '        <div class="box box-1"><div class="side-left"></div><div class="side-right"></div><div class="side-top"></div></div>',
                '        <div class="box box-2"><div class="side-left"></div><div class="side-right"></div><div class="side-top"></div></div>',
                '        <div class="box box-3"><div class="side-left"></div><div class="side-right"></div><div class="side-top"></div></div>',
                '        <div class="box box-4"><div class="side-left"></div><div class="side-right"></div><div class="side-top"></div></div>',
                '      </div>',
                '    </div>',
                '    <div id="' + textId + '" class="eis-loader-text">Procesando solicitud...</div>',
                '  </div>',
                '</div>'
            ].join('');
            $('body').append(html);
        }
    }

    EIS.showLoader = function (mensaje) {
        ensureLoaderDom();
        pendingRequests++;
        if (mensaje) {
            $('#' + textId).text(mensaje);
        } else if (pendingRequests === 1) {
            $('#' + textId).text('Procesando solicitud...');
        }
        showTime = Date.now();
        $('#' + overlayId).addClass('active');
    };

    EIS.hideLoader = function (force) {
        if (force) {
            pendingRequests = 0;
        } else {
            pendingRequests = Math.max(0, pendingRequests - 1);
        }

        if (pendingRequests === 0) {
            var elapsed = Date.now() - showTime;
            var remaining = Math.max(0, minDisplayMs - elapsed);
            setTimeout(function () {
                if (pendingRequests === 0) {
                    $('#' + overlayId).removeClass('active');
                }
            }, remaining);
        }
    };

    // Auto-hook inmediato en ajaxSend para que aparezca en cuanto se despacha la petición
    $(document).on('ajaxSend', function () {
        EIS.showLoader();
    });

    $(document).ajaxStop(function () {
        EIS.hideLoader(true);
    });

    $(document).ajaxError(function () {
        EIS.hideLoader(true);
    });

    // Auto-hook para envíos tradicionales de formularios
    $(document).on('submit', 'form', function (e) {
        var $form = $(this);
        if (e.isDefaultPrevented() || $form.data('no-loader')) {
            return;
        }
        // Mostramos inmediatamente el spinner
        EIS.showLoader('Procesando solicitud...');
    });

})(window.jQuery);

