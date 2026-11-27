<?php

namespace App\Core;

/**
 * Generador de PDF en PHP puro (sin librerías externas).
 *
 * Produce documentos A4 con identidad visual del sistema: cabecera corporativa,
 * resumen ejecutivo, tablas con encabezado repetido por página, filas en cebra,
 * alineación numérica y pie con paginación "Página X de Y".
 *
 * Coordenadas lógicas: origen arriba-izquierda, medidas en milímetros.
 * Internamente se translate a las coordenadas ascendentes del PDF.
 * Los tamaños de fuente se expresan en puntos (11 = 11 pt).
 */
class PdfBuilder
{
    private const UNITS = 0.352778; // 1 punto = 0.352778 mm aprox.

    private const PRIMARY      = '#3949AB';
    private const PRIMARY_DARK = '#283593';
    private const ACCENT       = '#7C4DFF';
    private const TINTA        = '#20263A';
    private const MUTED        = '#6B7280';
    private const LINEA        = '#D9DEEA';
    private const FONDO        = '#F4F6FC';
    private const CEBRA        = '#FAFBFE';
    private const BLANCO       = '#FFFFFF';
    private const CLARO        = '#E4E9FF';

    private float $pageWidth  = 210;
    private float $pageHeight = 297;
    private float $marginLeft = 16;
    private float $marginTop  = 36;
    private float $maxWidth;
    private float $cursorY;
    private float $fontSize = 9.5;

    /** @var string[] Stream del cuerpo de cada página (sin cabecera ni pie). */
    private array $pages;

    private string $titulo = '';
    private string $subtitulo = '';
    private string $periodo = '';
    private string $generado = '';

    /** @var array{columnas:array,anchos:array,alineaciones:array}|null */
    private ?array $tablaActual = null;

    public function __construct()
    {
        $this->maxWidth = $this->pageWidth - $this->marginLeft * 2;
        $this->cursorY  = $this->marginTop;
        $this->generado = date('d/m/Y H:i');
        $this->pages    = [''];
    }

    public function setTitulo(string $titulo): void
    {
        $this->titulo = trim($titulo);
    }

    public function setSubtitulo(string $subtitulo): void
    {
        $this->subtitulo = trim($subtitulo);
    }

    public function setPeriodo(string $desde, string $hasta = ''): void
    {
        $desde = trim($desde);
        $hasta = trim($hasta);
        $this->periodo = ($desde === '' && $hasta === '')
            ? ''
            : trim('Periodo: ' . $desde . ($hasta !== '' && $hasta !== $desde ? ' al ' . $hasta : ''));
    }

    public function setGenerado(string $generado): void
    {
        $this->generado = trim($generado);
    }

    /**
     * Añade una línea de texto.
     *
     * @param string $texto
     * @param float  $size       Tamaño en puntos.
     * @param bool   $bold
     * @param string $alineacion I (izquierda), D (derecha) o C (centrada).
     * @param string $color      Color hexadecimal.
     */
    public function addText(
        string $texto,
        float $size = 11,
        bool $bold = false,
        string $alineacion = 'I',
        string $color = self::TINTA
    ): void {
        $size = max(5.0, min(28.0, $size));
        $alto = $size * self::UNITS * 1.5;
        $this->asegurarEspacio($alto);

        $x = $this->xParaTexto($texto, $size, $alineacion, $bold);
        $y = $this->cursorY + $size * self::UNITS * 0.9;
        $this->c($this->textoCmd($texto, $x, $y, $size, $bold, $color));
        $this->cursorY += $alto;
    }

    public function addEspacio(float $alto = 3): void
    {
        $this->asegurarEspacio($alto);
        $this->cursorY += $alto;
    }

    /**
     * Bloque de métricas: una fila de hasta tres tarjetas por línea.
     *
     * @param array<string,mixed> $items
     */
    public function addResumen(array $items): void
    {
        $items = array_filter($items, static fn($v) => $v !== null && $v !== '');
        if ($items === []) {
            return;
        }

        $this->addText('RESUMEN EJECUTIVO', 8, true, 'I', self::MUTED);
        $this->addEspacio(1.5);

        $porFila = 3;
        $gap     = 3;
        $alto    = 19;
        $chunks  = array_chunk($items, $porFila, true);

        foreach ($chunks as $chunk) {
            $this->asegurarEspacio($alto + $gap);

            $n = count($chunk);
            $anchoFila = ($this->maxWidth - $gap * ($n - 1)) / $n;
            $x = $this->marginLeft;
            foreach ($chunk as $clave => $valor) {
                $top = $this->cursorY;
                $this->c($this->cajaCmd($x, $top, $anchoFila, $alto, self::FONDO, self::LINEA, 0.2));
                $this->c($this->cajaCmd($x, $top, $anchoFila, 1.1, self::PRIMARY));

                $label = $this->etiquetaResumen((string)$clave);
                $label = $this->recortar($label, $anchoFila - 5, 7.5, true);
                $this->c($this->textoCmd($label, $x + 2.6, $top + 6.2, 7.5, true, self::MUTED));

                $valorTexto = $this->formatearResumen((string)$clave, $valor);
                $valorTexto = $this->recortar($valorTexto, $anchoFila - 5, 13, true);
                $this->c($this->textoCmd($valorTexto, $x + 2.6, $top + 13.6, 13, true, self::PRIMARY_DARK));

                $x += $anchoFila + $gap;
            }
            $this->cursorY += $alto + $gap;
        }

        $this->addEspacio(2);
    }

    /**
     * Nota al pie del contenido, separada por una línea sutil.
     */
    public function addNota(string $texto): void
    {
        if (trim($texto) === '') {
            return;
        }
        $this->asegurarEspacio(10);
        $this->c($this->lineaCmd($this->marginLeft, $this->cursorY, $this->maxWidth, self::LINEA, 0.25));
        $this->cursorY += 2.5;

        $size = 7.5;
        $lineas = $this->envolverPorAncho($texto, $this->maxWidth, $size, 3);
        foreach ($lineas as $linea) {
            $this->asegurarEspacio($size * self::UNITS * 1.4);
            $this->c($this->textoCmd($linea, $this->marginLeft, $this->cursorY + $size * self::UNITS * 0.9, $size, false, self::MUTED));
            $this->cursorY += $size * self::UNITS * 1.4;
        }
    }

    /**
     * Estado vacío con aspecto de tarjeta, para que el PDF nunca quede en blanco.
     */
    public function addMensajeVacio(string $mensaje = 'No se encontraron registros para los criterios seleccionados.'): void
    {
        $alto = 24;
        $this->asegurarEspacio($alto + 2);
        $top = $this->cursorY;
        $this->c($this->cajaCmd($this->marginLeft, $top, $this->maxWidth, $alto, self::FONDO, self::LINEA, 0.25));
        $this->c($this->cajaCmd($this->marginLeft, $top, 1.2, $alto, self::ACCENT));

        $texto = $this->recortar($mensaje, $this->maxWidth - 12, 10);
        $this->c($this->textoCmd(
            $texto,
            $this->marginLeft + ($this->maxWidth - $this->anchoTexto($texto, 10)) / 2,
            $top + 14,
            10,
            false,
            self::MUTED
        ));
        $this->cursorY += $alto + 2;
    }

    /**
     * Añade una tabla con encabezado corporativo y filas alternadas.
     *
     * @param array $columnas
     * @param array $filas
     */
    public function addTable(array $columnas, array $filas): void
    {
        $columnas = array_values($columnas);
        if ($columnas === []) {
            return;
        }

        $planas = [];
        foreach ($filas as $fila) {
            $plana = Exporter::filaPlana((array)$fila);
            $planas[] = array_slice(array_pad($plana, count($columnas), ''), 0, count($columnas));
        }

        $anchos = $this->calcularAnchos($columnas, $planas);
        $this->tablaActual = [
            'columnas'     => $columnas,
            'anchos'       => $anchos,
            'alineaciones' => $this->detectarAlineaciones($planas, count($columnas)),
        ];

        $this->dibujarEncabezadoTabla();
        foreach ($planas as $indice => $fila) {
            $this->dibujarFilaTabla($fila, $indice);
        }

        $this->tablaActual = null;
        $this->cursorY += 3;
    }

    // -----------------------------------------------------------------
    // Tabla
    // -----------------------------------------------------------------

    private function dibujarEncabezadoTabla(): void
    {
        if ($this->tablaActual === null) {
            return;
        }
        $alto = 9;
        if (!$this->cabeEnPagina($alto + 3)) {
            $this->nuevaPagina();
        }

        $top = $this->cursorY;
        $this->c($this->cajaCmd($this->marginLeft, $top, $this->maxWidth, $alto, self::PRIMARY));
        $this->c($this->cajaCmd($this->marginLeft, $top + $alto - 0.9, $this->maxWidth, 0.9, self::ACCENT));

        $x = $this->marginLeft;
        foreach ($this->tablaActual['columnas'] as $i => $columna) {
            $ancho = $this->tablaActual['anchos'][$i];
            $texto = $this->recortar((string)$columna, $ancho - 4.4, 8, true);
            $derecha = $this->tablaActual['alineaciones'][$i] ?? false;
            $tx = $derecha
                ? $x + $ancho - 2.2 - $this->anchoTexto($texto, 8, true)
                : $x + 2.2;
            $this->c($this->textoCmd($texto, $tx, $top + 5.6, 8, true, self::BLANCO));
            $x += $ancho;
        }

        $this->cursorY += $alto;
    }

    private function dibujarFilaTabla(array $valores, int $indice): void
    {
        if ($this->tablaActual === null) {
            return;
        }

        $pad   = 2.2;
        $size  = $this->fontSize;
        $inter = $size * self::UNITS * 1.35;
        $lineas = [];
        $maxLineas = 1;
        foreach ($valores as $i => $valor) {
            $ancho = $this->tablaActual['anchos'][$i] ?? $this->maxWidth / count($valores);
            $negrita = $i === 0;
            $lineas[$i] = $this->envolverPorAncho((string)$valor, $ancho - $pad * 2, $size, 5, $negrita);
            $maxLineas = max($maxLineas, count($lineas[$i]));
        }

        $altura = $maxLineas * $inter + $pad * 2;
        if (!$this->cabeEnPagina($altura + 1)) {
            $this->nuevaPagina();
            $this->dibujarEncabezadoTabla();
        }

        $top = $this->cursorY;
        if ($indice % 2 === 1) {
            $this->c($this->cajaCmd($this->marginLeft, $top, $this->maxWidth, $altura, self::CEBRA));
        }
        $this->c($this->lineaCmd($this->marginLeft, $top + $altura, $this->maxWidth, self::LINEA, 0.15));

        $x = $this->marginLeft;
        foreach ($valores as $i => $valor) {
            $ancho = $this->tablaActual['anchos'][$i] ?? $this->maxWidth / count($valores);
            $derecha = $this->tablaActual['alineaciones'][$i] ?? false;
            $negrita = $i === 0;
            $ty = $top + $pad + $size * self::UNITS * 0.85;
            foreach ($lineas[$i] as $linea) {
                $tx = $derecha
                    ? $x + $ancho - $pad - $this->anchoTexto($linea, $size, $negrita)
                    : $x + $pad;
                $this->c($this->textoCmd($linea, $tx, $ty, $size, $negrita, self::TINTA));
                $ty += $inter;
            }
            $x += $ancho;
        }

        $this->cursorY = $top + $altura;
    }

    /**
     * @return array<int,float>
     */
    private function calcularAnchos(array $columnas, array $filas): array
    {
        $n = count($columnas);
        $pesos = [];
        for ($i = 0; $i < $n; $i++) {
            $maxLen = mb_strlen((string)$columnas[$i]);
            foreach ($filas as $fila) {
                $maxLen = max($maxLen, mb_strlen((string)($fila[$i] ?? '')));
            }
            $pesos[$i] = min(32, max(6, (int)ceil($maxLen * 0.9)));
        }

        $suma = array_sum($pesos);
        if ($suma <= 0) {
            return array_fill(0, $n, $this->maxWidth / $n);
        }

        $minimo = 13;
        $libre  = $this->maxWidth;
        $anchos = [];
        $restantes = [];
        foreach ($pesos as $i => $peso) {
            $ancho = $peso / $suma * $this->maxWidth;
            if ($ancho < $minimo) {
                $anchos[$i] = $minimo;
                $libre -= $minimo;
            } else {
                $restantes[$i] = $peso;
            }
        }
        $sumaRestante = array_sum($restantes);
        foreach ($restantes as $i => $peso) {
            $anchos[$i] = $sumaRestante > 0
                ? $libre * $peso / $sumaRestante
                : $libre / max(1, count($restantes));
        }
        ksort($anchos);
        return array_values($anchos);
    }

    /**
     * Detecta columnas numéricas para alinearlas a la derecha.
     *
     * @return array<int,bool>
     */
    private function detectarAlineaciones(array $filas, int $columnas): array
    {
        $numericos = array_fill(0, $columnas, true);
        $vistos = array_fill(0, $columnas, false);

        foreach ($filas as $fila) {
            for ($i = 0; $i < $columnas; $i++) {
                $valor = trim((string)($fila[$i] ?? ''));
                if ($valor === '') {
                    continue;
                }
                $vistos[$i] = true;
                if (!preg_match('/^[$]?\s*-?\d[\d.,\s]*\s*%?$/u', $valor)) {
                    $numericos[$i] = false;
                }
            }
        }

        for ($i = 0; $i < $columnas; $i++) {
            if (!$vistos[$i]) {
                $numericos[$i] = false;
            }
        }
        return $numericos;
    }

    // -----------------------------------------------------------------
    // Composición de página
    // -----------------------------------------------------------------

    private function nuevaPagina(): void
    {
        $this->pages[] = '';
        $this->cursorY = $this->marginTop;
    }

    private function asegurarEspacio(float $alto): void
    {
        if (!$this->cabeEnPagina($alto)) {
            $this->nuevaPagina();
        }
    }

    private function cabeEnPagina(float $alto): bool
    {
        return $this->cursorY + $alto <= $this->pageHeight - 20;
    }

    private function headerCmd(bool $primera): string
    {
        $s = '';
        if ($primera) {
            $s .= $this->cajaCmd(0, 0, $this->pageWidth, 31, self::PRIMARY);
            $s .= $this->cajaCmd(0, 30.2, $this->pageWidth, 0.8, self::ACCENT);
            $s .= $this->textoCmd('EIS SYSTEM  ·  ZONA WEB LARA', $this->marginLeft, 8, 7.5, true, self::CLARO);
            $s .= $this->textoCmd('DOCUMENTO OFICIAL', $this->pageWidth - $this->marginLeft, 8, 7.5, true, self::CLARO, 'D');

            $titulo = $this->recortar($this->titulo !== '' ? $this->titulo : 'Reporte', $this->maxWidth, 16, true);
            $s .= $this->textoCmd($titulo, $this->marginLeft, 18, 16, true, self::BLANCO);

            $detalle = $this->periodo !== '' ? $this->periodo : $this->subtitulo;
            if ($detalle !== '') {
                $s .= $this->textoCmd($this->recortar($detalle, $this->maxWidth, 8.5), $this->marginLeft, 26, 8.5, false, self::CLARO);
            }
            return $s;
        }

        $s .= $this->cajaCmd(0, 0, $this->pageWidth, 14, self::PRIMARY_DARK);
        $s .= $this->cajaCmd(0, 13.3, $this->pageWidth, 0.7, self::ACCENT);
        $s .= $this->textoCmd('EIS SYSTEM  ·  ZONA WEB LARA', $this->marginLeft, 9, 7, true, self::CLARO);
        $titulo = $this->recortar($this->titulo !== '' ? $this->titulo : 'Reporte', $this->maxWidth / 2, 8, true);
        $s .= $this->textoCmd($titulo, $this->pageWidth - $this->marginLeft, 9, 8, true, self::BLANCO, 'D');
        return $s;
    }

    private function footerCmd(int $pagina, int $total): string
    {
        $y = $this->pageHeight - 15;
        $s = $this->lineaCmd($this->marginLeft, $y, $this->maxWidth, self::LINEA, 0.3);
        $s .= $this->textoCmd(
            'Generado: ' . $this->generado . '  ·  EIS Zona Web Lara',
            $this->marginLeft,
            $y + 5,
            7,
            false,
            self::MUTED
        );
        $s .= $this->textoCmd(
            'Página ' . $pagina . ' de ' . $total,
            $this->pageWidth - $this->marginLeft,
            $y + 5,
            7,
            true,
            self::MUTED,
            'D'
        );
        return $s;
    }

    // -----------------------------------------------------------------
    // Primitivas de dibujo
    // -----------------------------------------------------------------

    private function cajaCmd(
        float $x,
        float $top,
        float $w,
        float $h,
        string $relleno,
        ?string $borde = null,
        float $grosor = 0.2
    ): string {
        $y = $this->pageHeight - ($top + $h);
        $s = $this->colorCmd($relleno) . sprintf(
            "%s %s %s %s re f\n",
            $this->num($x),
            $this->num($y),
            $this->num($w),
            $this->num($h)
        );
        if ($borde !== null) {
            $s .= $this->colorCmd($borde, true) . sprintf("%s w\n", $this->num($grosor));
            $s .= sprintf("%s %s %s %s re S\n", $this->num($x), $this->num($y), $this->num($w), $this->num($h));
        }
        return $s;
    }

    private function lineaCmd(float $x, float $top, float $ancho, string $color, float $grosor = 0.2): string
    {
        $y = $this->pageHeight - $top;
        return $this->colorCmd($color, true)
            . sprintf("%s w\n%s %s m %s %s l S\n", $this->num($grosor), $this->num($x), $this->num($y), $this->num($x + $ancho), $this->num($y));
    }

    private function textoCmd(
        string $texto,
        float $x,
        float $top,
        float $size,
        bool $bold,
        string $color,
        string $alineacion = 'I'
    ): string {
        $size = max(5.0, min(28.0, $size));
        if ($alineacion === 'D') {
            $x -= $this->anchoTexto($texto, $size, $bold);
        } elseif ($alineacion === 'C') {
            $x -= $this->anchoTexto($texto, $size, $bold) / 2;
        }
        $y = $this->pageHeight - $top;
        return $this->colorCmd($color)
            . sprintf(
                "BT /F%d %s Tf %s %s Td (%s) Tj ET\n",
                $bold ? 2 : 1,
                $this->num($size),
                $this->num($x),
                $this->num($y),
                $this->escape($texto)
            );
    }

    private function colorCmd(string $hex, bool $stroke = false): string
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) !== 6 || !ctype_xdigit($hex)) {
            $hex = '000000';
        }
        $r = hexdec(substr($hex, 0, 2)) / 255;
        $g = hexdec(substr($hex, 2, 2)) / 255;
        $b = hexdec(substr($hex, 4, 2)) / 255;
        return sprintf('%s %s %s %s', $this->num($r), $this->num($g), $this->num($b), $stroke ? 'RG' : 'rg') . "\n";
    }

    private function c(string $linea): void
    {
        $this->pages[count($this->pages) - 1] .= $linea;
    }

    // -----------------------------------------------------------------
    // Utilidades de texto
    // -----------------------------------------------------------------

    private function xParaTexto(string $texto, float $size, string $alineacion, bool $bold = false): float
    {
        $ancho = $this->anchoTexto($texto, $size, $bold);
        return match ($alineacion) {
            'D' => $this->marginLeft + $this->maxWidth - $ancho,
            'C' => $this->marginLeft + ($this->maxWidth - $ancho) / 2,
            default => $this->marginLeft,
        };
    }

    private function anchoTexto(string $texto, float $size, bool $bold = false): float
    {
        // Estimación conservadora para Helvetica/Helvetica-Bold en WinAnsi.
        $factor = $bold ? 0.56 : 0.52;
        return mb_strlen($texto) * $size * self::UNITS * $factor;
    }

    private function recortar(string $texto, float $anchoMm, float $size, bool $bold = false): string
    {
        if ($this->anchoTexto($texto, $size, $bold) <= $anchoMm) {
            return $texto;
        }
        $factor = $bold ? 0.56 : 0.52;
        $maxChars = max(4, (int)floor($anchoMm / max(0.1, $size * self::UNITS * $factor)));
        return mb_substr($texto, 0, max(1, $maxChars - 3)) . '...';
    }

    private function envolverPorAncho(string $texto, float $anchoMm, float $size, int $maxLineas = 5, bool $bold = false): array
    {
        $factor = $bold ? 0.56 : 0.52;
        $maxChars = max(1, (int)floor($anchoMm / max(0.1, $size * self::UNITS * $factor)));
        $lineas = $this->envolver($texto, $maxChars);
        if (count($lineas) <= $maxLineas) {
            return $lineas;
        }
        $lineas = array_slice($lineas, 0, $maxLineas);
        $ultima = count($lineas) - 1;
        $lineas[$ultima] = $this->recortar($lineas[$ultima], $anchoMm, $size, $bold);
        return $lineas;
    }

    private function envolver(string $texto, int $maxChars): array
    {
        $maxChars = max(1, $maxChars);
        $texto = trim($texto);
        if ($texto === '') {
            return [''];
        }
        if (mb_strlen($texto) <= $maxChars) {
            return [$texto];
        }

        $partes = [];
        while (mb_strlen($texto) > 0) {
            if (mb_strlen($texto) <= $maxChars) {
                $partes[] = $texto;
                break;
            }
            $slice = mb_substr($texto, 0, $maxChars);
            $ultimoEspacio = mb_strrpos($slice, ' ');
            if ($ultimoEspacio !== false && $ultimoEspacio > 0) {
                $partes[] = mb_substr($slice, 0, $ultimoEspacio);
                $texto = ltrim(mb_substr($texto, $ultimoEspacio));
            } else {
                $partes[] = $slice;
                $texto = ltrim(mb_substr($texto, $maxChars));
            }
            if ($texto === '') {
                break;
            }
        }
        return $partes;
    }

    private function escape(string $texto): string
    {
        $texto = self::utf8ToLatin1($texto);
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $texto);
    }

    private static function utf8ToLatin1(string $texto): string
    {
        $texto = (string)$texto;
        if (!mb_check_encoding($texto, 'UTF-8')) {
            $texto = mb_convert_encoding($texto, 'UTF-8');
        }
        $converted = @mb_convert_encoding($texto, 'ISO-8859-1', 'UTF-8');
        if ($converted === false || mb_check_encoding($converted, 'UTF-8')) {
            $converted = iconv('UTF-8', 'ISO-8859-1//TRANSLIT//IGNORE', $texto) ?: $texto;
        }
        return $converted;
    }

    private function num(float $valor): string
    {
        return rtrim(rtrim(sprintf('%.3F', $valor), '0'), '.');
    }

    // -----------------------------------------------------------------
    // Etiquetas del resumen
    // -----------------------------------------------------------------

    private function etiquetaResumen(string $clave): string
    {
        $etiquetas = [
            'total_filas'         => 'Registros',
            'total_monto'         => 'Monto total',
            'ticket_promedio'     => 'Ticket promedio',
            'total_articulos'     => 'Artículos',
            'total_unidades'      => 'Unidades',
            'total_ordenes'       => 'Órdenes',
            'total_productos'     => 'Productos',
            'unidades_stock'      => 'Unidades en stock',
            'valor_costo'         => 'Valor costo',
            'valor_venta'         => 'Valor venta',
            'margen_potencial'    => 'Margen potencial',
            'productos_criticos'  => 'Productos críticos',
            'unidades_faltantes'  => 'Unidades faltantes',
            'costo_reposicion'    => 'Costo de reposición',
            'monto_total'         => 'Monto total',
            'total_compras'       => 'Compras',
            'total_dias'          => 'Días',
            'total_recaudado'     => 'Total recaudado',
            'promedio_diario'     => 'Promedio diario',
            'total_sesiones'      => 'Total sesiones',
            'sesiones_activas'    => 'Sesiones activas',
            'sesiones_finalizadas'=> 'Sesiones finalizadas',
            'ingresos_totales'    => 'Ingresos totales',
            'utilidad_neta'       => 'Utilidad neta',
            'margen_global'       => 'Margen global',
            'total_asesorias'     => 'Asesorías',
        ];
        return $etiquetas[$clave] ?? ucwords(str_replace('_', ' ', $clave));
    }

    private function formatearResumen(string $clave, mixed $valor): string
    {
        if (!is_numeric($valor)) {
            return (string)$valor;
        }
        $numero = (float)$valor;

        if (in_array($clave, ['margen_global'], true)) {
            return number_format($numero, 1, ',', '.') . '%';
        }

        $monetarios = [
            'total_monto', 'ticket_promedio', 'valor_costo', 'valor_venta',
            'margen_potencial', 'costo_reposicion', 'monto_total',
            'total_recaudado', 'promedio_diario', 'ingresos_totales', 'utilidad_neta',
        ];
        if (in_array($clave, $monetarios, true)) {
            return '$ ' . number_format($numero, 2, ',', '.');
        }

        return number_format($numero, $numero == floor($numero) ? 0 : 2, ',', '.');
    }

    // -----------------------------------------------------------------
    // Ensamblado del PDF
    // -----------------------------------------------------------------

    /**
     * Devuelve el contenido binario del PDF.
     */
    public function output(): string
    {
        $total = count($this->pages);
        $streams = [];
        for ($i = 0; $i < $total; $i++) {
            $streams[$i] = $this->headerCmd($i === 0)
                . $this->pages[$i]
                . $this->footerCmd($i + 1, $total);
        }

        // Estructura de objetos:
        //   1 = Catalog, 2 = Pages
        //   páginas: 2*i+1, streams: 2*i+2  (i = 1..n)
        //   fuentes y metadatos: después de todos los streams
        $fontReg  = 2 + 2 * $total + 1;
        $fontBold = $fontReg + 1;
        $infoId   = $fontBold + 1;

        $objects = [];
        $objects[1] = "<< /Type /Catalog /Pages 2 0 R >>";

        $kids = [];
        for ($i = 1; $i <= $total; $i++) {
            $kids[] = (2 + 2 * $i - 1) . ' 0 R';
        }
        $objects[2] = sprintf("<< /Type /Pages /Kids [%s] /Count %d >>", implode(' ', $kids), $total);

        for ($i = 1; $i <= $total; $i++) {
            $pageId = 2 + 2 * $i - 1;
            $contId = 2 + 2 * $i;
            $objects[$pageId] = sprintf(
                "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %s %s] /Resources << /Font << /F1 %d 0 R /F2 %d 0 R >> >> /Contents %d 0 R >>",
                $this->num($this->pageWidth),
                $this->num($this->pageHeight),
                $fontReg,
                $fontBold,
                $contId
            );
            $objects[$contId] = "<< /Length " . strlen($streams[$i - 1]) . " >>\nstream\n" . $streams[$i - 1] . "endstream";
        }

        $objects[$fontReg]  = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>";
        $objects[$fontBold] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>";
        $objects[$infoId] = sprintf(
            "<< /Title (%s) /Author (EIS System - Zona Web Lara) /Creator (EIS Zona Web Lara) /Producer (PdfBuilder PHP) /CreationDate (D:%s) >>",
            $this->escape($this->titulo !== '' ? $this->titulo : 'Reporte'),
            date('YmdHis')
        );

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= $id . " 0 obj\n" . $body . "\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n";
        $pdf .= "0000000000 65535 f \n";
        foreach ($offsets as $off) {
            $pdf .= sprintf("%010d 00000 n \n", $off);
        }
        $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R /Info " . $infoId . " 0 R >>\nstartxref\n" . $xref . "\n%%EOF";

        return $pdf;
    }
}
