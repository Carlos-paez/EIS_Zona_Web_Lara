<?php

namespace App\Core;

/**
 * Reporte estratégico exportado a PDF con FPDF.
 *
 * Maqueta: banda de título, resumen ejecutivo en tarjetas, tabla de datos con
 * encabezado repetido por página, filas en cebra y nota final.
 */
final class ReportePdf extends FpdfDocument
{
    private const ETIQUETAS = [
        'total_ventas'      => 'Total ventas',
        'ventas'            => 'Ventas',
        'total'             => 'Total',
        'cantidad_ventas'   => 'Nº de ventas',
        'productos'         => 'Productos',
        'total_productos'   => 'Productos',
        'clientes'          => 'Clientes',
        'total_clientes'    => 'Clientes',
        'stock_bajo'        => 'Stock bajo',
        'stock'             => 'Stock disponible',
        'inventario'        => 'Inventario',
        'ganancia'          => 'Ganancia',
        'utilidad'          => 'Utilidad',
        'costo'             => 'Costo',
        'promedio'          => 'Promedio',
        'ticket_promedio'   => 'Ticket promedio',
        'pendientes'        => 'Pendientes',
        'sesiones'          => 'Sesiones',
        'ordenes'           => 'Órdenes',
        'porcentaje'        => 'Porcentaje',
        'rentabilidad'      => 'Rentabilidad',
        'total_filas'       => 'Registros',
        'total_monto'       => 'Monto total',
        'total_articulos'   => 'Artículos',
        'total_unidades'    => 'Unidades',
        'total_ordenes'     => 'Órdenes',
        'unidades_stock'    => 'Unidades en stock',
        'unidades_faltantes'=> 'Unidades faltantes',
        'valor_venta'       => 'Valor de venta',
        'valor_costo'       => 'Valor de costo',
        'margen_potencial'  => 'Margen potencial',
        'productos_criticos'=> 'Productos críticos',
        'costo_reposicion'  => 'Costo de reposición',
        'total_comprado'    => 'Total comprado',
    ];

    public function __construct(
        string $titulo,
        private readonly string $periodo = ''
    ) {
        parent::__construct($titulo, 'Reporte estratégico');
        $this->periodoDocumento = trim($periodo);
    }

    /**
     * @param string[] $columnas
     * @param array<int,array<int,mixed>> $filas
     * @param array<string,mixed> $resumen
     */
    public function generar(array $columnas, array $filas, array $resumen = []): void
    {
        $this->AddPage();
        $this->bandaTitulo();
        $this->espacio(3);

        if ($resumen !== []) {
            $this->resumen($resumen);
        }

        $filasPlanas = [];
        foreach ($filas as $fila) {
            $planas = [];
            foreach ($fila as $valor) {
                $planas[] = $this->valorPlano($valor);
            }
            $filasPlanas[] = $planas;
        }

        $columnas = array_values($columnas);
        if ($filasPlanas === []) {
            $this->mensajeVacio();
        } else {
            [$anchos, $alineaciones] = $this->calcularColumnas($columnas, $filasPlanas);
            $this->tabla($columnas, $filasPlanas, $anchos, $alineaciones);
        }

        $this->nota();
    }

    private function bandaTitulo(): void
    {
        $y = $this->GetY();
        $this->caja(14, $y, 182, 27, self::PRIMARY_DARK);

        $this->caja(14, $y, 1.6, 27, self::ACCENT);

        $titulo = $this->tituloDocumento;
        $size   = 16.0;
        $this->SetFont('Helvetica', 'B', $size);
        while ($this->ancho($titulo) > 168 && $size > 10) {
            $size -= 0.5;
            $this->SetFont('Helvetica', 'B', $size);
        }
        $this->escribir(19, $y + 5.2, $titulo, $size, self::BLANCO, 'B');

        $this->escribir(19, $y + 13.6, 'Reporte estratégico · EIS System', 9, [214, 222, 255]);
        $this->escribir(19, $y + 19.2, 'Generado: ' . $this->generadoDocumento, 7.6, [196, 205, 245]);

        if ($this->periodoDocumento !== '') {
            $periodo = 'Periodo: ' . $this->periodoDocumento;
            $this->SetFont('Helvetica', 'B', 7.6);
            $anchoPeriodo = max(38.0, $this->ancho($periodo) + 8);
            $this->caja(196 - $anchoPeriodo, $y + 17.6, $anchoPeriodo - 2, 6.4, [255, 255, 255]);
            $this->escribir(196 - $anchoPeriodo + 2, $y + 19.2, $periodo, 7.6, self::PRIMARY_DARK, 'B');
        }

        $this->SetY($y + 31);
    }

    /** @param array<string,mixed> $items */
    private function resumen(array $items): void
    {
        $items = array_filter($items, static fn($valor) => $valor !== null && $valor !== '');
        if ($items === []) {
            return;
        }

        $this->escribir(14, $this->GetY(), 'RESUMEN EJECUTIVO', 8, self::MUTED, 'B');
        $this->espacio(5.5);

        $gap  = 3;
        $alto = 18;
        $porFila = 3;
        $ancho = (182 - $gap * ($porFila - 1)) / $porFila;
        $chunk = array_chunk($items, $porFila, true);
        $x0 = $this->lMargin;

        foreach ($chunk as $fila) {
            $this->garantizar($alto + $gap);
            $y = $this->GetY();
            $n = count($fila);
            $anchoFila = (182 - $gap * ($n - 1)) / $n;
            $x = $x0;

            foreach ($fila as $clave => $valor) {
                $this->caja($x, $y, $anchoFila, $alto, self::FONDO, self::LINEA);
                $this->caja($x, $y, $anchoFila, 1, self::PRIMARY);

                $etiqueta = $this->etiqueta((string)$clave);
                $this->SetFont('Helvetica', 'B', 7.2);
                while ($this->ancho($etiqueta) > $anchoFila - 5 && strlen($etiqueta) > 8) {
                    $etiqueta = substr($etiqueta, 0, -1);
                }
                $this->escribir($x + 2.6, $y + 4.4, $etiqueta, 7.2, self::MUTED, 'B');

                $valorTexto = $this->formatoValor((string)$clave, $valor);
                $size = 12.5;
                $this->SetFont('Helvetica', 'B', $size);
                while ($this->ancho($valorTexto) > $anchoFila - 5 && $size > 7) {
                    $size -= 0.5;
                    $this->SetFont('Helvetica', 'B', $size);
                }
                $this->escribir($x + 2.6, $y + 9.6, $valorTexto, $size, self::PRIMARY_DARK, 'B');

                $x += $anchoFila + $gap;
            }

            $this->SetY($y + $alto + $gap);
        }

        $this->espacio(2);
    }

    private function etiqueta(string $clave): string
    {
        $clave = trim($clave);
        if (isset(self::ETIQUETAS[$clave])) {
            return self::ETIQUETAS[$clave];
        }

        $legible = preg_replace('/[_-]+/', ' ', $clave) ?? $clave;
        $legible = preg_replace('/\s+/', ' ', trim($legible)) ?? $legible;
        return ucwords(mb_strtolower($legible, 'UTF-8'));
    }

    private function formatoValor(string $clave, mixed $valor): string
    {
        if (is_string($valor) && !is_numeric($valor)) {
            return trim($valor);
        }

        $numero = (float)$valor;
        $clave  = mb_strtolower($clave, 'UTF-8');
        $prefijo = '';

        if (str_contains($clave, 'porcentaje') || str_contains($clave, 'rentabilidad')) {
            return number_format($numero, 1, ',', '.') . ' %';
        }

        $esConteo = str_contains($clave, 'filas') || str_contains($clave, 'unidades')
            || str_contains($clave, 'ordenes') || str_contains($clave, 'articulos')
            || str_contains($clave, 'productos') || str_contains($clave, 'clientes')
            || str_contains($clave, 'cantidad');

        if (!$esConteo && (str_contains($clave, 'ventas') || str_contains($clave, 'total') || str_contains($clave, 'monto')
            || str_contains($clave, 'ganancia') || str_contains($clave, 'utilidad') || str_contains($clave, 'costo')
            || str_contains($clave, 'promedio') || str_contains($clave, 'comprado') || str_contains($clave, 'valor')
            || str_contains($clave, 'margen'))) {
            $prefijo = '$ ';
        }

        $decimales = floor($numero) == $numero ? 0 : 2;
        return $prefijo . number_format($numero, $decimales, ',', '.');
    }

    private function mensajeVacio(): void
    {
        $this->garantizar(28);
        $y = $this->GetY();
        $this->caja(14, $y, 182, 22, self::FONDO, self::LINEA);
        $this->escribir(14, $y + 8.5, 'No hay datos para los filtros seleccionados.', 10, self::TINTA, 'B', 'C', 182);
        $this->escribir(14, $y + 14, 'Cambia el periodo o los filtros y vuelve a exportar.', 8, self::MUTED, '', 'C', 182);
        $this->SetY($y + 26);
    }

    private function nota(): void
    {
        $texto = 'Documento generado automáticamente por EIS System · Zona Web Lara. '
            . 'Los datos reflejan los filtros seleccionados al momento de la exportación.';

        $this->SetFont('Helvetica', '', 7.5);
        $lineas = $this->numeroLineas($texto, 182);
        $alto = $lineas * 3.6 + 5;
        $this->garantizar($alto);

        $y = $this->GetY();
        $this->separador($y, 14, 196);
        $this->SetXY(14, $y + 2.5);
        $this->multilinea(182, 3.6, $texto, 7.5, self::MUTED);
    }
}
