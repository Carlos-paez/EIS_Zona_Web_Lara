<?php

namespace App\Core;

/**
 * Factura / recibo de venta generado en el servidor con FPDF.
 *
 * Reemplaza la generación anterior en el navegador (jsPDF): el documento se
 * construye siempre desde los datos de la base de datos, con la misma
 * identidad visual que el resto de los PDF del sistema.
 */
final class FacturaPdf extends FpdfDocument
{
    /** @param array<string,mixed> $factura */
    public function __construct(private readonly array $factura)
    {
        parent::__construct(
            'Factura ' . $this->texto($factura['numero'] ?? ''),
            'Factura / Recibo de venta'
        );
    }

    public function generar(): void
    {
        $this->AddPage();

        $numero = $this->texto($this->factura['numero'] ?? '');
        $fecha  = $this->formatearFecha($this->texto($this->factura['fecha'] ?? ''));
        $cajero = $this->texto($this->factura['cajero'] ?? '');

        $y = $this->GetY();
        $this->caja(14, $y, 182, 26, self::FONDO);
        $this->caja(14, $y, 1.6, 26, self::PRIMARY);

        $this->escribir(19, $y + 4.2, 'FACTURA', 17, self::PRIMARY_DARK, 'B');
        $this->escribir(19, $y + 13, 'Recibo de venta · EIS System', 9, self::MUTED);
        $this->escribir(19, $y + 18.6, 'Zona Web Lara', 8, self::MUTED);

        $this->escribir(196, $y + 5, 'N° ' . ($numero !== '' ? $numero : '-'), 10, self::TINTA, 'B', 'R');
        $this->escribir(196, $y + 11.5, 'Fecha: ' . ($fecha !== '' ? $fecha : '-'), 8.2, self::MUTED, '', 'R');
        $this->escribir(196, $y + 17, 'Cajero: ' . ($cajero !== '' ? $cajero : '-'), 8.2, self::MUTED, '', 'R');

        $this->SetY($y + 30);
        $this->datosCliente();
        $this->espacio(4);
        $this->detalleItems();
        $this->totales();
        $this->agradecimiento();
    }

    private function datosCliente(): void
    {
        $cliente = $this->factura['cliente'] ?? [];
        if (!is_array($cliente)) {
            $cliente = [];
        }

        $nombre    = $this->texto($cliente['nombre'] ?? '');
        $cedula    = $this->texto($cliente['cedula'] ?? '');
        $telefono  = $this->texto($cliente['telefono'] ?? '');
        $direccion = $this->texto($cliente['direccion'] ?? '');

        $dirTexto = 'Dirección: ' . ($direccion !== '' ? $direccion : '-');
        $this->SetFont('Helvetica', '', 8.2);
        $lineasDir = $this->numeroLineas($dirTexto, 84);
        $altoCaja  = max(24.0, 16.5 + $lineasDir * 3.8);

        $this->garantizar($altoCaja + 2);
        $y = $this->GetY();
        $this->caja(14, $y, 182, $altoCaja, self::BLANCO, self::LINEA);

        $this->escribir(17, $y + 3.2, 'CLIENTE', 7.5, self::PRIMARY, 'B');
        $this->separador($y + 8.4, 17, 193);

        $this->escribir(17, $y + 10, 'Nombre: ' . ($nombre !== '' ? $nombre : '-'), 8.5, self::TINTA, 'B');
        $this->escribir(107, $y + 10, 'Cédula: ' . ($cedula !== '' ? $cedula : '-'), 8.5, self::TINTA);
        $this->escribir(17, $y + 15.4, 'Teléfono: ' . ($telefono !== '' ? $telefono : '-'), 8.5, self::TINTA);

        $this->SetXY(107, $y + 15.4);
        $this->multilinea(84, 3.8, $dirTexto, 8.2, self::TINTA);

        $this->SetY($y + $altoCaja);
    }

    private function detalleItems(): void
    {
        $columnas = ['#', 'Producto', 'Cant.', 'Precio', 'Subtotal'];
        $anchos   = [12, 78, 20, 34, 38];
        $alineaciones = ['C', 'L', 'C', 'R', 'R'];

        $filas = [];
        $_items = $this->factura['items'] ?? [];
        if (!is_array($_items)) {
            $_items = [];
        }
        foreach ($_items as $indice => $item) {
            if (!is_array($item)) {
                continue;
            }
            $filas[] = [
                (string)($indice + 1),
                $this->texto($item['producto'] ?? ''),
                (string)(int)($item['cantidad'] ?? 0),
                $this->money($item['precio'] ?? 0),
                $this->money($item['subtotal'] ?? 0),
            ];
        }

        if ($filas === []) {
            $filas[] = ['-', 'Sin productos registrados', '-', '-', '-'];
        }

        $this->tabla($columnas, $filas, $anchos, $alineaciones, 8.2);
    }

    private function totales(): void
    {
        $total = $this->money($this->factura['total'] ?? 0);

        $this->SetFont('Helvetica', 'B', 11);
        $this->garantizar(20);
        $y = $this->GetY() + 3;

        $this->caja(126, $y, 70, 13, self::PRIMARY_DARK);
        $this->escribir(130, $y + 3.8, 'TOTAL', 9.5, [214, 222, 255], 'B');
        $this->escribir(192, $y + 3.2, $total, 13, self::BLANCO, 'B', 'R');

        $this->SetY($y + 16);
    }

    private function agradecimiento(): void
    {
        $this->garantizar(12);
        $this->separador($this->GetY() + 2, 14, 196);
        $this->escribir(14, $this->GetY() + 4, 'Gracias por su compra.', 9, self::MUTED, 'I', 'C', 182);
    }

    private function texto(mixed $valor): string
    {
        return trim((string)$valor);
    }

    private function money(mixed $valor): string
    {
        return '$ ' . number_format((float)$valor, 2, ',', '.');
    }

    private function formatearFecha(string $fecha): string
    {
        if ($fecha === '') {
            return '';
        }
        $timestamp = strtotime($fecha);
        return $timestamp === false ? $fecha : date('d/m/Y H:i', $timestamp);
    }
}
