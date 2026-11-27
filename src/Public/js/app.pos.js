// =====================================================================
// ARCHIVO: app.pos.js
// FUNCIÓN: Maneja la interactividad del módulo POS (Punto de Venta).
//          Implementa un carrito de compras conectado al backend:
//          - Carga el catálogo de productos via AJAX
//          - Agrega/elimina productos con cantidades
//          - Busca el cliente por cédula y precarga sus datos
//          - Procesa la venta enviando los items al servidor
//          - Renderizado seguro de todo contenido dinámico (escHtml)
// =====================================================================

$(function () {

    // URL base de la API del módulo de ventas
    var API = '?pagina=ventas&action=';

    function escHtml(str) {
        return $('<span>').text(str).html();
    }

    // Iconos genéricos para el catálogo (asignados según el producto)
    var iconos = [
        'shopping_bag', 'devices', 'computer', 'keyboard', 'mouse',
        'headphones', 'monitor', 'memory', 'cable', 'print'
    ];

    // ================================================================
    // ESTADO DEL CARRITO
    // ================================================================

    var productos = [];           // Catálogo completo cargado desde el backend
    var clientes = [];            // Clientes registrados para el selector del formulario
    var posCart = [];             // Carrito: [{id, nombre, precio, cantidad, stock}]
    var posTotal = 0;             // Total acumulado de la venta en números
    var facturaActual = null;     // Última factura generada

    // ================================================================
    // FUNCIÓN: cargarProductos()
    // PROPÓSITO: Solicita al backend el catálogo de productos disponibles.
    // ================================================================
    function cargarProductos() {
        EIS.ajax.get(API + 'productos', {
            onSuccess: function (r) {
                productos = r.data || [];
                renderProductos();
            },
            onError: function (r, xhr) {
                if (xhr) {
                    $('#posLoading').html('<i class="material-icons" style="font-size:3rem;display:block;margin-bottom:0.5rem;opacity:0.3;">cloud_off</i> No se pudo conectar con el servidor. Intenta de nuevo.');
                    EIS.toast(EIS.ERROR_CONEXION, 'red', 'error');
                } else {
                    EIS.toast((r && r.error) || 'No se pudieron cargar los productos. Intenta de nuevo.', 'red', 'error');
                }
            }
        });
    }

    // ================================================================
    // FUNCIÓN: iconoProducto(p)
    // PROPÓSITO: Asigna un ícono determinístico a cada producto.
    // ================================================================
    function iconoProducto(p) {
        return iconos[(p.id || 0) % iconos.length];
    }

    // ================================================================
    // FUNCIÓN: renderProductos()
    // PROPÓSITO: Renderiza la grilla de productos aplicando el filtro
    //            de búsqueda actual. Todo el contenido es escapado.
    // ================================================================
    function renderProductos() {
        var $grid = $('#posProducts');
        var q = $('#posSearch').val().trim().toLowerCase();

        var filtrados = productos.filter(function (p) {
            if (!q) return true;
            var texto = (p.nombre + ' ' + (p.codigo || '') + ' ' + (p.descripcion || '')).toLowerCase();
            return texto.indexOf(q) !== -1;
        });

        if (filtrados.length === 0) {
            $grid.html('<div class="col s12 center-align" style="color:var(--text-muted);padding:2rem 0;"><i class="material-icons" style="font-size:3rem;display:block;margin-bottom:0.5rem;opacity:0.3;">search_off</i>No hay productos disponibles</div>');
            return;
        }

        var html = '';
        filtrados.forEach(function (p) {
            var enCarrito = posCart.find(function (i) { return i.id == p.id; });
            var cant = enCarrito ? enCarrito.cantidad : 0;

            html += '<div class="col s6 m4 l3">'
                + '<div class="card-panel pos-product" data-id="' + p.id + '" data-name="' + escHtml(p.nombre) + '" data-price="' + escHtml(p.precio_venta) + '" data-stock="' + p.stock + '" title="' + escHtml(p.nombre) + '">'
                + '<i class="material-icons" style="font-size:2.5rem;color:var(--text-muted);">' + iconoProducto(p) + '</i>'
                + '<h6 style="font-size:0.9rem;margin:0.5rem 0 0.25rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">' + escHtml(p.nombre) + '</h6>'
                + '<span style="color:var(--primary);font-weight:700;font-size:1.1rem;">$' + escHtml(parseFloat(p.precio_venta).toFixed(2)) + '</span>'
                + (cant > 0 ? '<div class="chip green white-text" style="font-size:0.7rem;height:auto;padding:0.1rem 0.5rem;margin-left:0.35rem;">' + cant + '</div>' : '')
                + '<div class="pos-add-btn"><i class="material-icons">add</i></div>'
                + '</div>'
                + '</div>';
        });

        $grid.html(html);
    }

    // ================================================================
    // FUNCIÓN: agregarAlCarrito(id)
    // PROPÓSITO: Incrementa la cantidad de un producto en el carrito.
    //            No permite superar el stock disponible.
    // ================================================================
    function agregarAlCarrito(id) {
        var p = productos.find(function (pr) { return pr.id == id; });
        if (!p) return;

        var item = posCart.find(function (i) { return i.id == id; });
        var cantidadActual = item ? item.cantidad : 0;

        if (cantidadActual >= parseInt(p.stock, 10)) {
            EIS.toast('Se alcanzó el stock máximo para ' + p.nombre + '.', 'red', 'error');
            return;
        }

        if (item) {
            item.cantidad++;
            item.subtotal = parseFloat(item.precio) * item.cantidad;
        } else {
            posCart.push({
                id: p.id,
                nombre: p.nombre,
                precio: parseFloat(p.precio_venta),
                cantidad: 1,
                stock: parseInt(p.stock, 10),
                subtotal: parseFloat(p.precio_venta)
            });
        }

        posTotal = posCart.reduce(function (acc, i) { return acc + i.subtotal; }, 0);
        actualizarPosUI();
        renderProductos();

        EIS.toast(p.nombre + ' agregado al carrito', 'green', 'add_shopping_cart');
    }

    // ================================================================
    // FUNCIÓN: cambiarCantidad(id, delta)
    // PROPÓSITO: Suma o resta cantidad a un item del carrito.
    // ================================================================
    function cambiarCantidad(id, delta) {
        var item = posCart.find(function (i) { return i.id == id; });
        if (!item) return;

        var nueva = item.cantidad + delta;
        if (nueva < 1) {
            EIS.toast('Usa la X para quitar el producto del carrito.', 'orange', 'info');
            return;
        }
        if (nueva > item.stock) {
            EIS.toast('Stock máximo disponible: ' + item.stock + '.', 'red', 'error');
            return;
        }

        item.cantidad = nueva;
        item.subtotal = item.precio * nueva;
        posTotal = posCart.reduce(function (acc, i) { return acc + i.subtotal; }, 0);
        actualizarPosUI();
    }

    // ================================================================
    // FUNCIÓN: eliminarDelCarrito(id)
    // PROPÓSITO: Elimina un producto por completo del carrito.
    // ================================================================
    function eliminarDelCarrito(id) {
        posCart = posCart.filter(function (i) { return i.id != id; });
        posTotal = posCart.reduce(function (acc, i) { return acc + i.subtotal; }, 0);
        actualizarPosUI();
        renderProductos();
        EIS.toast('Producto eliminado del carrito', 'orange', 'remove_shopping_cart');
    }

    // ================================================================
    // FUNCIÓN: actualizarPosUI()
    // PROPÓSITO: Actualiza todos los elementos de la interfaz del POS
    //            que dependen del estado del carrito.
    // ================================================================
    function actualizarPosUI() {
        actualizarMiniTotal();
        actualizarCarritoModal();
    }

    // ================================================================
    // FUNCIÓN: actualizarMiniTotal()
    // PROPÓSITO: Actualiza totales y contadores de la interfaz.
    // ================================================================
    function actualizarMiniTotal() {
        var count = posCart.reduce(function (acc, i) { return acc + i.cantidad; }, 0);
        var totalStr = '$' + posTotal.toFixed(2);

        $('#posMiniTotal').text(totalStr);
        $('#posMiniTotalMobile').text(totalStr);
        $('#posTotal').text(totalStr);
        $('#cartCountBadge').text(count);
        $('#cartCountLabel').text(count + ' ' + (count === 1 ? 'producto' : 'productos'));
    }

    // ================================================================
    // FUNCIÓN: actualizarCarritoModal()
    // PROPÓSITO: Renderiza la lista de items con controles de cantidad.
    // ================================================================
    function actualizarCarritoModal() {
        var $div = $('#posCartItems');

        if (posCart.length === 0) {
            $div.html('<p style="color:var(--text-muted);text-align:center;margin-top:2rem;"><i class="material-icons" style="font-size:3.5rem;display:block;margin-bottom:0.5rem;opacity:0.25;">remove_shopping_cart</i> El carrito está vacío<br><small style="color:var(--text-light);">Agrega productos desde el catálogo</small></p>');
            return;
        }

        var html = '';
        posCart.forEach(function (item) {
            html += '<div class="cart-item">'
                + '<div style="display:flex;align-items:center;gap:1rem;flex:1;min-width:0;">'
                + '<span class="chip indigo white-text" style="width:28px;height:28px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:700;padding:0;font-size:0.8rem;flex-shrink:0;">' + item.id + '</span>'
                + '<div style="min-width:0;flex:1;"><div style="font-weight:600;font-size:0.9rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">' + escHtml(item.nombre) + '</div>'
                + '<div style="color:var(--text-muted);font-size:0.85rem;">$' + item.precio.toFixed(2) + ' c/u</div></div>'
                + '<div style="display:flex;align-items:center;gap:0.25rem;flex-shrink:0;">'
                + '<button class="btn-floating waves-effect waves-light indigo lighten-2 btn-cantidad-menos" data-id="' + item.id + '" style="width:26px;height:26px;line-height:26px;font-size:1rem;" title="Disminuir"><i class="material-icons" style="font-size:1rem;">remove</i></button>'
                + '<span style="min-width:28px;text-align:center;font-weight:700;">' + item.cantidad + '</span>'
                + '<button class="btn-floating waves-effect waves-light indigo lighten-2 btn-cantidad-mas" data-id="' + item.id + '" style="width:26px;height:26px;line-height:26px;font-size:1rem;" title="Aumentar"><i class="material-icons" style="font-size:1rem;">add</i></button>'
                + '</div>'
                + '<div style="font-weight:700;font-size:0.95rem;color:var(--primary);white-space:nowrap;flex-shrink:0;">$' + item.subtotal.toFixed(2) + '</div>'
                + '</div>'
                + '<span class="cart-item-remove" data-id="' + item.id + '" title="Eliminar"><i class="material-icons" style="font-size:1.2rem;">close</i></span>'
                + '</div>';
        });

        $div.html(html);
    }

    // ================================================================
    // FUNCIÓN: refrescarSelect($sel)
    // PROPÓSITO: Destruye y recrea un <select> de Materialize para
    //            reflejar las opciones recién actualizadas.
    // ================================================================
    function refrescarSelect($sel) {
        var el = $sel[0];
        if (!el) return;
        var inst = M.FormSelect.getInstance(el);
        if (inst) inst.destroy();
        $sel.formSelect();

        // Re-inyecta la barra de búsqueda con filtro por texto (nombre o
        // cédula). formSelect() regenera el <ul> del desplegable y con
        // ello elimina la barra que pudo inyectarse antes.
        if (window.EIS && EIS.activarBusquedaEnSelect) {
            EIS.activarBusquedaEnSelect('#posClienteSelect', 'Buscar cliente por nombre o cédula...');
        }
    }

    // ================================================================
    // FUNCIÓN: poblarSelectClientes()
    // PROPÓSITO: Llena el selector de clientes registrados. La primera
    //            opción ("Crear nuevo cliente") es la selección por defecto.
    // ================================================================
    function poblarSelectClientes() {
        var html = '<option value="">── Crear nuevo cliente ──</option>';
        clientes.forEach(function (c) {
            var nombreCompleto = (c.nombre || '') + ((c.apellido || '') ? ' ' + c.apellido : '');
            html += '<option value="' + escHtml(c.cedula) + '">' + escHtml(nombreCompleto + ' (' + c.cedula + ')') + '</option>';
        });
        var $sel = $('#posClienteSelect');
        $sel.html(html).val('');
        refrescarSelect($sel);
    }

    // ================================================================
    // FUNCIÓN: cargarClientes()
    // PROPÓSITO: Solicita al backend la lista de clientes registrados.
    // ================================================================
    function cargarClientes() {
        EIS.ajax.get(API + 'clientes', {
            onSuccess: function (r) {
                clientes = r.data || [];
                poblarSelectClientes();
            },
            errorMessage: 'No se pudieron cargar los clientes. Intenta de nuevo.'
        });
    }

    // ================================================================
    // FUNCIÓN: aplicarCliente(c)
    // PROPÓSITO: Precarga los datos de un cliente en el formulario,
    //            bloquea la cédula y sincroniza el selector.
    // ================================================================
    function aplicarCliente(c) {
        var nombreCompleto = (c.nombre || '') + ((c.apellido || '') ? ' ' + c.apellido : '');
        if (nombreCompleto) {
            $('#posCiudadano').val(nombreCompleto);
        }
        $('#posCedula').val(c.cedula || '').prop('readonly', true);
        $('#posDireccion').val(c.direccion || '');
        $('#posTelefono').val(c.telefono || '');
        if (c.cedula) {
            $('#posClienteSelect').val(c.cedula);
            refrescarSelect($('#posClienteSelect'));
        }
        M.updateTextFields();
    }

    // ================================================================
    // FUNCIÓN: limpiarCamposNuevoCliente()
    // PROPÓSITO: Deja el formulario listo para capturar un cliente nuevo
    //            (limpia campos y habilita la cédula).
    // ================================================================
    function limpiarCamposNuevoCliente() {
        $('#posCiudadano').val('');
        $('#posCedula').val('').prop('readonly', false);
        $('#posDireccion').val('');
        $('#posTelefono').val('');
        M.updateTextFields();
    }

    // ================================================================
    // FUNCIÓN: limpiarClienteForm()
    // PROPÓSITO: Reinicia por completo el formulario del cliente y el
    //            selector a su estado inicial (modo "crear nuevo").
    // ================================================================
    function limpiarClienteForm() {
        $('#posClienteForm')[0].reset();
        $('#posClienteSelect').val('');
        refrescarSelect($('#posClienteSelect'));
        $('#posCedula').prop('readonly', false);
        M.updateTextFields();
    }

    // ================================================================
    // FUNCIÓN: buscarCliente(cedula)
    // PROPÓSITO: Consulta el backend y precarga los datos del cliente
    //            en el formulario si ya está registrado.
    // ================================================================
    function buscarCliente(cedula) {
        if (!cedula) return;
        EIS.ajax.get(API + 'buscarCliente', {
            data: { cedula: cedula },
            showServerError: false,
            onSuccess: function (r) {
                if (!r.data) return;
                aplicarCliente(r.data);
                EIS.toast('Cliente encontrado. Se precargaron sus datos.', 'indigo', 'person');
            },
            errorMessage: 'No se pudo buscar el cliente. Intenta de nuevo.'
        });
    }

    // ================================================================
    // FUNCIÓN: vaciarCarrito()
    // PROPÓSITO: Limpia el carrito después de confirmación.
    // ================================================================
    function vaciarCarrito() {
        if (posCart.length === 0) return;
        if (confirm('¿Vaciar todo el carrito?')) {
            posCart = [];
            posTotal = 0;
            actualizarPosUI();
            renderProductos();
            EIS.toast('Carrito vaciado', 'red', 'delete_sweep');
        }
    }

    // ================================================================
    // EVENTO: Click en un producto del catálogo (.pos-product)
    // ================================================================
    $(document).on('click', '.pos-product', function () {
        var id = $(this).data('id');
        agregarAlCarrito(id);

        $(this).addClass('selected');
        setTimeout(function () { $('.pos-product.selected').removeClass('selected'); }, 400);
    });

    // ================================================================
    // EVENTO: Click en botones de cantidad del carrito
    // ================================================================
    $(document).on('click', '.btn-cantidad-mas', function () {
        cambiarCantidad($(this).data('id'), 1);
    });

    $(document).on('click', '.btn-cantidad-menos', function () {
        cambiarCantidad($(this).data('id'), -1);
    });

    // ================================================================
    // EVENTO: Click en botón eliminar producto del carrito (.cart-item-remove)
    // ================================================================
    $(document).on('click', '.cart-item-remove', function () {
        eliminarDelCarrito($(this).data('id'));
    });

    // ================================================================
    // EVENTO: Click en botón "Abrir Carrito" (#openCartBtn)
    // ================================================================
    $(document).on('click', '#openCartBtn', function () {
        var instance = M.Modal.getInstance($('#posCartModal'));
        if (!instance) {
            $('#posCartModal').modal();
            instance = M.Modal.getInstance($('#posCartModal'));
        }
        actualizarCarritoModal();
        instance.open();

        // Garantiza la barra de búsqueda del selector de clientes. Es
        // idempotente: si el desplegable ya la tiene, solo actualiza el
        // placeholder.
        if (window.EIS && EIS.activarBusquedaEnSelect) {
            EIS.activarBusquedaEnSelect('#posClienteSelect', 'Buscar cliente por nombre o cédula...');
        }
    });

    // ================================================================
    // EVENTO: Click en botón "Vaciar Carrito" (#vaciarCarrito)
    // ================================================================
    $(document).on('click', '#vaciarCarrito', function () {
        vaciarCarrito();
    });

    // ================================================================
    // EVENTO: Blur de la cédula → precarga datos del cliente
    // ================================================================
    $(document).on('blur', '#posCedula', function () {
        if ($(this).prop('readonly')) return;
        buscarCliente($(this).val().trim());
    });

    // ================================================================
    // EVENTO: Cambio en el selector de cliente registrado
    //   - cédula seleccionada → precarga sus datos y bloquea la cédula
    //   - opción por defecto    → habilita la captura de un cliente nuevo
    // ================================================================
    $(document).on('change', '#posClienteSelect', function () {
        var cedula = $(this).val();
        if (!cedula) {
            limpiarCamposNuevoCliente();
            return;
        }
        var c = clientes.find(function (x) { return x.cedula === cedula; });
        if (c) aplicarCliente(c);
    });

    // ================================================================
    // ================================================================
    // FACTURA: renderizado, impresión y descarga PDF
    // ================================================================
    function formatoMoneda(n) {
        return '$' + Number(n || 0).toFixed(2);
    }

    function renderFactura(factura) {
        var cliente = factura.cliente || {};
        var items = factura.items || [];
        var filas = '';
        items.forEach(function (it, idx) {
            filas += '<tr>' +
                '<td style="padding:0.45rem 0.5rem;border-bottom:1px solid #e5e7eb;">' + (idx + 1) + '</td>' +
                '<td style="padding:0.45rem 0.5rem;border-bottom:1px solid #e5e7eb;">' + escHtml(it.producto || '') + '</td>' +
                '<td style="padding:0.45rem 0.5rem;border-bottom:1px solid #e5e7eb;text-align:center;">' + Number(it.cantidad || 0) + '</td>' +
                '<td style="padding:0.45rem 0.5rem;border-bottom:1px solid #e5e7eb;text-align:right;">' + formatoMoneda(it.precio) + '</td>' +
                '<td style="padding:0.45rem 0.5rem;border-bottom:1px solid #e5e7eb;text-align:right;font-weight:600;">' + formatoMoneda(it.subtotal) + '</td>' +
            '</tr>';
        });

        var html = '' +
            '<div style="display:flex;justify-content:space-between;gap:1rem;flex-wrap:wrap;margin-bottom:1rem;">' +
                '<div>' +
                    '<div style="font-size:1.25rem;font-weight:800;color:#283593;">EIS System</div>' +
                    '<div style="color:#6b7280;font-size:0.85rem;">Factura / Recibo de Venta</div>' +
                '</div>' +
                '<div style="text-align:right;">' +
                    '<div style="font-weight:700;">N°: ' + escHtml(factura.numero || '') + '</div>' +
                    '<div style="color:#6b7280;font-size:0.85rem;">Fecha: ' + escHtml(factura.fecha || '') + '</div>' +
                    '<div style="color:#6b7280;font-size:0.85rem;">Cajero: ' + escHtml(factura.cajero || '-') + '</div>' +
                '</div>' +
            '</div>' +
            '<div style="background:#f8fafc;border:1px solid #e5e7eb;border-radius:8px;padding:0.75rem 1rem;margin-bottom:1rem;">' +
                '<div style="font-weight:700;margin-bottom:0.25rem;color:#374151;">Cliente</div>' +
                '<div><strong>Nombre:</strong> ' + escHtml(cliente.nombre || '-') + '</div>' +
                '<div><strong>Cédula:</strong> ' + escHtml(cliente.cedula || '-') + '</div>' +
                '<div><strong>Teléfono:</strong> ' + escHtml(cliente.telefono || '-') + '</div>' +
                '<div><strong>Dirección:</strong> ' + escHtml(cliente.direccion || '-') + '</div>' +
            '</div>' +
            '<table style="width:100%;border-collapse:collapse;margin-bottom:1rem;">' +
                '<thead><tr style="background:#e8eaf6;color:#283593;">' +
                    '<th style="padding:0.55rem 0.5rem;text-align:left;">#</th>' +
                    '<th style="padding:0.55rem 0.5rem;text-align:left;">Producto</th>' +
                    '<th style="padding:0.55rem 0.5rem;text-align:center;">Cant.</th>' +
                    '<th style="padding:0.55rem 0.5rem;text-align:right;">Precio</th>' +
                    '<th style="padding:0.55rem 0.5rem;text-align:right;">Subtotal</th>' +
                '</tr></thead>' +
                '<tbody>' + filas + '</tbody>' +
            '</table>' +
            '<div style="display:flex;justify-content:flex-end;">' +
                '<div style="min-width:220px;border-top:2px solid #283593;padding-top:0.5rem;">' +
                    '<div style="display:flex;justify-content:space-between;font-size:1.1rem;font-weight:800;color:#1f2937;">' +
                        '<span>Total</span><span>' + formatoMoneda(factura.total) + '</span>' +
                    '</div>' +
                '</div>' +
            '</div>' +
            '<div style="margin-top:1.25rem;text-align:center;color:#6b7280;font-size:0.8rem;">Gracias por su compra.</div>';

        $('#facturaContenido').html(html);
    }

    function imprimirFactura(factura) {
        if (!factura) return;
        var contenido = document.getElementById('facturaContenido');
        if (!contenido) return;
        var win = window.open('', '_blank', 'width=900,height=700');
        if (!win) { EIS.toast('Permite ventanas emergentes para imprimir la factura.', 'orange', 'warning'); return; }
        win.document.write('<!DOCTYPE html><html><head><meta charset="UTF-8"><title>Factura ' + escHtml(factura.numero || '') + '</title>' +
            '<style>body{font-family:Arial,sans-serif;margin:24px;color:#1f2937;} table{width:100%;border-collapse:collapse;} th,td{font-size:13px;} @media print{body{margin:0;}}</style>' +
            '</head><body>' + contenido.innerHTML + '</body></html>');
        win.document.close();
        win.focus();
        setTimeout(function () { win.print(); }, 300);
    }

    function descargarFacturaPDF(factura) {
        if (!factura) return;
        var jsPDFCtor = (window.jspdf && window.jspdf.jsPDF) ? window.jspdf.jsPDF : null;
        if (!jsPDFCtor) { EIS.toast('No se pudo cargar el generador de PDF.', 'red', 'error'); return; }
        var doc = new jsPDFCtor({ unit: 'mm', format: 'a4' });
        var y = 15;
        var margen = 14;
        var ancho = 182;

        doc.setFontSize(18); doc.setTextColor(40, 53, 147);
        doc.text('EIS System', margen, y);
        doc.setFontSize(10); doc.setTextColor(100);
        doc.text('Factura / Recibo de Venta', margen, y + 6);
        doc.setTextColor(40);
        doc.text('N°: ' + (factura.numero || ''), 196, y, { align: 'right' });
        doc.text('Fecha: ' + (factura.fecha || ''), 196, y + 5, { align: 'right' });
        doc.text('Cajero: ' + (factura.cajero || '-'), 196, y + 10, { align: 'right' });

        y += 18;
        doc.setDrawColor(229); doc.roundedRect(margen, y, ancho, 24, 2, 2);
        doc.setFontSize(10); doc.setTextColor(30);
        var c = factura.cliente || {};
        doc.text('Cliente: ' + (c.nombre || '-'), margen + 3, y + 6);
        doc.text('Cédula: ' + (c.cedula || '-'), margen + 3, y + 11);
        doc.text('Teléfono: ' + (c.telefono || '-'), margen + 95, y + 11);
        doc.text('Dirección: ' + (c.direccion || '-'), margen + 3, y + 16, { maxWidth: ancho - 6 });

        y += 32;
        doc.setFillColor(232, 234, 246); doc.rect(margen, y, ancho, 8, 'F');
        doc.setTextColor(40, 53, 147); doc.setFontSize(9);
        doc.text('#', margen + 2, y + 5.5);
        doc.text('Producto', margen + 10, y + 5.5);
        doc.text('Cant.', margen + 115, y + 5.5);
        doc.text('Precio', margen + 140, y + 5.5);
        doc.text('Subtotal', margen + 180, y + 5.5, { align: 'right' });
        y += 10;
        doc.setTextColor(40);

        (factura.items || []).forEach(function (it, idx) {
            if (y > 270) { doc.addPage(); y = 20; }
            doc.text(String(idx + 1), margen + 2, y);
            doc.text(String(it.producto || '').substring(0, 45), margen + 10, y);
            doc.text(String(it.cantidad || 0), margen + 118, y);
            doc.text(formatoMoneda(it.precio), margen + 150, y, { align: 'right' });
            doc.text(formatoMoneda(it.subtotal), margen + 180, y, { align: 'right' });
            y += 6;
        });

        y += 4;
        doc.setDrawColor(40, 53, 147); doc.line(margen + 120, y, margen + 180, y);
        y += 7;
        doc.setFontSize(12); doc.setTextColor(30);
        doc.text('Total:', margen + 140, y, { align: 'right' });
        doc.text(formatoMoneda(factura.total), margen + 180, y, { align: 'right' });
        doc.setFontSize(9); doc.setTextColor(120);
        doc.text('Gracias por su compra.', 105, 285, { align: 'center' });

        doc.save('factura-' + (factura.numero || factura.id || 'venta') + '.pdf');
    }

    // EVENTO: Click en botón "Procesar Venta" (#procesarVenta)
    // Valida el carrito y los datos del cliente, y envía la venta.
    // ================================================================
    $(document).on('click', '#procesarVenta', function () {
        if (posCart.length === 0) {
            EIS.toast('El carrito está vacío. Agrega al menos un producto.', 'red', 'error');
            return;
        }

        // Validación del lado del cliente: si hay errores, se muestran y no
        // se envía la petición (el servidor vuelve a validar por seguridad).
        var $form = $('#posClienteForm');
        EIS.limpiarErroresFormulario($form);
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

        if (!confirm('¿Procesar venta por $' + posTotal.toFixed(2) + '?')) return;

        var items = posCart.map(function (i) {
            return { id: i.id, cantidad: i.cantidad };
        });

        var $btn = $('#procesarVenta');
        $btn.prop('disabled', true);

        EIS.ajax.post(API + 'registrar', $form.serialize() + '&items=' + encodeURIComponent(JSON.stringify(items)), {
            form: $form,
            onSuccess: function (r) {
                var factura = r && r.data ? r.data.factura : null;
                posCart = [];
                posTotal = 0;
                actualizarPosUI();
                renderProductos();
                limpiarClienteForm();
                $('#posCartModal').modal('close');
                cargarProductos();
                cargarClientes();
                if (factura) {
                    facturaActual = factura;
                    renderFactura(factura);
                    $('#modalFactura').modal('open');
                } else {
                    EIS.toast('Venta registrada exitosamente.', 'green', 'paid');
                }
            },
            errorMessage: EIS.ERROR_CONEXION
        }).always(function () {
            $btn.prop('disabled', false);
        });
    });

    // ================================================================
    // EVENTO: Búsqueda en tiempo real de productos (#posSearch)
    // ================================================================
    $(document).on('input', '#posSearch', debounce(function () {
        renderProductos();
    }, 200));

    // ================================================================
    // INICIALIZACIÓN
    // ================================================================
        $(document).on('click', '#btnImprimirFactura', function () {
        imprimirFactura(facturaActual);
    });
    $(document).on('click', '#btnDescargarFactura', function () {
        descargarFacturaPDF(facturaActual);
    });

    $('#posCartModal').modal();
    $('#modalFactura').modal();
    cargarProductos();
    cargarClientes();
});
