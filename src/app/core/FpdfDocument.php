<?php

namespace App\Core;

use Fpdf\Fpdf;

/**
 * Base de todos los documentos PDF del sistema.
 *
 * Toda generación de PDF se hace en PHP con FPDF. Esta clase centraliza la
 * identidad visual (cabecera, pie, paleta), la conversión UTF-8 -> WinAnsi y
 * las primitive de dibujo usadas por los distintos reportes.
 *
 * Todas las medidas están en milímetros y las fuentes en puntos.
 */
abstract class FpdfDocument extends Fpdf
{
    protected const PRIMARY      = [57, 73, 171];
    protected const PRIMARY_DARK = [40, 53, 147];
    protected const ACCENT       = [124, 77, 255];
    protected const TINTA        = [32, 38, 58];
    protected const MUTED        = [107, 114, 128];
    protected const LINEA        = [217, 222, 234];
    protected const FONDO        = [244, 246, 252];
    protected const CEBRA        = [250, 251, 254];
    protected const BLANCO       = [255, 255, 255];
    protected const ALERTA       = [180, 83, 9];
    protected const ALERTA_FONDO = [255, 247, 237];
    protected const OK           = [21, 128, 61];

    protected string $tituloDocumento = '';
    protected string $subtituloDocumento = '';
    protected string $periodoDocumento = '';
    protected string $generadoDocumento = '';

    /** Contexto de la tabla activa: permite repetir su cabecera al cambiar de página. */
    protected ?array $tablaContexto = null;

    protected function __construct(string $titulo, string $subtitulo = '')
    {
        parent::__construct('P', 'mm', 'A4');

        $this->tituloDocumento    = trim($titulo);
        $this->subtituloDocumento = trim($subtitulo);
        $this->generadoDocumento  = date('d/m/Y H:i');

        $this->SetMargins(14, 24, 14);
        $this->SetAutoPageBreak(true, 22);
        $this->SetCompression(true);
        $this->AliasNbPages('{nb}');

        $this->SetTitle($this->tituloDocumento, true);
        $this->SetSubject($this->subtituloDocumento !== '' ? $this->subtituloDocumento : 'Documento generado por EIS System', true);
        $this->SetAuthor('EIS System · Zona Web Lara', true);
        $this->SetCreator('FPDF · EIS System', true);
        $this->SetKeywords('EIS System, Zona Web Lara, reportes', true);
    }

    /** Cabecera corporativa repeativa en todas las páginas. */
    public function Header(): void
    {
        $this->SetFillColor(...self::PRIMARY_DARK);
        $this->Rect(0, 0, 210, 9, 'F');

        $this->SetFillColor(...self::ACCENT);
        $this->Rect(0, 9, 210, 0.8, 'F');

        $this->SetFont('Helvetica', 'B', 9);
        $this->SetTextColor(...self::BLANCO);
        $this->SetXY(14, 2.9);
        $this->Cell(90, 4.5, $this->txt('EIS SYSTEM'), 0, 0, 'L');

        $this->SetFont('Helvetica', '', 7.5);
        $this->Cell(92, 4.5, $this->txt('ZONA WEB LARA'), 0, 0, 'R');

        $this->SetFont('Helvetica', '', 7);
        $this->SetTextColor(...self::MUTED);
        $this->SetXY(14, 12.5);
        $this->Cell(182, 4, $this->txt($this->tituloDocumento), 0, 0, 'L');

        $this->SetDrawColor(...self::LINEA);
        $this->SetLineWidth(0.2);
        $this->Line(14, 18, 196, 18);

        $this->SetY(21);

        if ($this->tablaContexto !== null) {
            $this->dibujarCabeceraTabla(
                $this->tablaContexto['columnas'],
                $this->tablaContexto['anchos'],
                $this->tablaContexto['alineaciones']
            );
        }
    }

    /** Pie con identificación y numeración de páginas. */
    public function Footer(): void
    {
        $this->SetDrawColor(...self::LINEA);
        $this->SetLineWidth(0.2);
        $this->Line(14, 283, 196, 283);

        $this->SetFont('Helvetica', '', 7);
        $this->SetTextColor(...self::MUTED);
        $this->SetXY(14, 286);
        $this->Cell(120, 4, $this->txt('EIS System · Zona Web Lara · Documento generado automáticamente'), 0, 0, 'L');
        $this->Cell(62, 4, $this->txt('Página ' . $this->PageNo() . ' de {nb}'), 0, 0, 'R');
    }

    /** Devuelve el PDF como cadena binaria. */
    public function contenidoPdf(): string
    {
        return $this->Output('', 'S');
    }

    /**
     * Convierte texto UTF-8 a Windows-1252 (WinAnsi), codificación usada por
     * las fuentes Helvetica incluidas en FPDF. Los caracteres no representables
     * se transliteran en lugar de imprimirse como basura.
     */
    protected function txt(mixed $valor): string
    {
        $texto = (string)$valor;
        if ($texto === '') {
            return '';
        }

        $texto = str_replace(["\r\n", "\r", "\xc2\xa0"], ["\n", "\n", ' '], $texto);
        $texto = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $texto) ?? $texto;

        $convertido = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $texto);
        if ($convertido === false || $convertido === '') {
            $convertido = @mb_convert_encoding($texto, 'Windows-1252', 'UTF-8');
        }
        if ($convertido === false) {
            return '';
        }

        return str_replace("\xa0", ' ', $convertido);
    }

    /** Ancho del texto con la fuente y tamaño actuales, en milímetros. */
    protected function ancho(string $texto): float
    {
        return (float)$this->GetStringWidth($this->txt($texto));
    }

    protected function color(int $r, int $g, int $b): array
    {
        return [$r, $g, $b];
    }

    /** Escribe una línea simple en una posición absoluta. */
    protected function escribir(
        float $x,
        float $y,
        string $texto,
        float $size = 9,
        array $color = self::TINTA,
        string $style = '',
        string $align = 'L',
        float $ancho = 0
    ): void {
        $this->SetXY($x, $y);
        $this->SetFont('Helvetica', $style, $size);
        $this->SetTextColor(...$color);
        $this->Cell($ancho, $size * 0.42 + 1.8, $this->txt($texto), 0, 0, $align);
    }

    /** Escribe texto con salto de línea automático dentro de un ancho dado. */
    protected function multilinea(
        float $ancho,
        float $altoLinea,
        string $texto,
        float $size = 9,
        array $color = self::TINTA,
        string $style = '',
        string $align = 'L',
        bool $relleno = false
    ): void {
        $this->SetFont('Helvetica', $style, $size);
        $this->SetTextColor(...$color);
        $this->MultiCell($ancho, $altoLinea, $this->txt($texto), 0, $align, $relleno);
    }

    /** Dibuja una caja con relleno y borde opcional. */
    protected function caja(
        float $x,
        float $y,
        float $w,
        float $h,
        array $relleno,
        ?array $borde = null,
        float $grosor = 0.2
    ): void {
        $this->SetFillColor(...$relleno);
        $this->SetLineWidth($grosor);
        if ($borde !== null) {
            $this->SetDrawColor(...$borde);
            $this->Rect($x, $y, $w, $h, 'DF');
            return;
        }
        $this->Rect($x, $y, $w, $h, 'F');
    }

    protected function separador(float $y, float $desde = 14, float $hasta = 196, ?array $color = null): void
    {
        $this->SetDrawColor(...($color ?? self::LINEA));
        $this->SetLineWidth(0.2);
        $this->Line($desde, $y, $hasta, $y);
    }

    protected function espacio(float $alto): void
    {
        $this->Ln($alto);
    }

    /** Cuenta las líneas que FPDF produciría para un texto en el ancho dado. */
    protected function numeroLineas(string $texto, float $ancho): int
    {
        $texto = $this->txt($texto);
        if ($texto === '') {
            return 1;
        }

        $cw   = $this->CurrentFont['cw'];
        $wmax = ($ancho - 2 * $this->cMargin) * 1000 / $this->FontSize;
        $s    = str_replace("\r", '', $texto);
        $nb   = strlen($s);
        if ($nb > 0 && $s[$nb - 1] === "\n") {
            $nb--;
        }

        $sep = -1;
        $i = 0;
        $j = 0;
        $l = 0;
        $nl = 1;

        while ($i < $nb) {
            $c = $s[$i];
            if ($c === "\n") {
                $i++;
                $sep = -1;
                $j = $i;
                $l = 0;
                $nl++;
                continue;
            }
            if ($c === ' ') {
                $sep = $i;
            }
            $l += $cw[$c] ?? 500;
            if ($l > $wmax) {
                if ($sep === -1) {
                    if ($i === $j) {
                        $i++;
                    }
                } else {
                    $i = $sep + 1;
                }
                $sep = -1;
                $j = $i;
                $l = 0;
                $nl++;
            } else {
                $i++;
            }
        }

        return $nl;
    }

    /** Garantiza que el bloque cabe en la página; si no, abre una nueva. */
    protected function garantizar(float $alto): void
    {
        if ($this->GetY() + $alto > $this->PageBreakTrigger) {
            $this->AddPage();
        }
    }

    /** Alineación derecha para valores numéricos, izquierda para texto. */
    protected function alineacionValor(mixed $valor): string
    {
        $limpio = trim(str_replace(['$', ' ', '%', ',', '.', 'Bs', 'US'], '', (string)$valor));
        return $limpio !== '' && is_numeric($limpio) ? 'R' : 'L';
    }

    /**
     * Tabla con cabecera repetida por página, filas en cebra y celdas con
     * ajuste de línea. El alto de cada fila se calcula antes de dibujarla,
     * de modo que el texto nunca se superpone con la fila siguiente.
     *
     * @param string[] $columnas
     * @param array<int,array<int,mixed>> $filas
     * @param float[]  $anchos
     * @param string[] $alineaciones L, C o R por columna
     */
    protected function tabla(
        array $columnas,
        array $filas,
        array $anchos,
        array $alineaciones,
        float $size = 8.2
    ): void {
        $n = count($columnas);
        if ($n === 0) {
            return;
        }

        $this->tablaContexto = [
            'columnas'     => array_values($columnas),
            'anchos'       => array_values($anchos),
            'alineaciones' => array_values($alineaciones),
            'size'         => $size,
        ];

        $this->dibujarCabeceraTabla($columnas, $anchos, $alineaciones, $size);

        $altoLinea = 4.3;
        $x0        = $this->lMargin;
        $total     = array_sum($anchos);
        $fila      = 0;

        foreach ($filas as $filaDatos) {
            $celdas = [];
            for ($i = 0; $i < $n; $i++) {
                $celdas[$i] = (string)($filaDatos[$i] ?? '');
            }

            $this->SetFont('Helvetica', '', $size);
            $lineas = 1;
            for ($i = 0; $i < $n; $i++) {
                $lineas = max($lineas, $this->numeroLineas($celdas[$i], $anchos[$i]));
            }
            $altoFila = $lineas * $altoLinea + 2.4;

            $this->garantizar($altoFila + 0.4);
            $y = $this->GetY();

            $colorFondo = $fila % 2 === 0 ? self::CEBRA : self::BLANCO;
            $this->caja($x0, $y, $total, $altoFila, $colorFondo);

            $x = $x0;
            for ($i = 0; $i < $n; $i++) {
                $this->SetXY($x + 1.2, $y + 1.1);
                $this->multilinea(
                    $anchos[$i] - 2.4,
                    $altoLinea,
                    $celdas[$i],
                    $size,
                    self::TINTA,
                    '',
                    $alineaciones[$i] ?? 'L'
                );
                $x += $anchos[$i];
            }

            $this->separador($y + $altoFila, $x0, $x0 + $total);
            $this->SetXY($x0, $y + $altoFila);
            $fila++;
        }

        $this->tablaContexto = null;
    }

    /** Cabecera de la tabla; la invoca también Header() tras un salto de página. */
    protected function dibujarCabeceraTabla(array $columnas, array $anchos, array $alineaciones, float $size = 8.2): void
    {
        $n = count($columnas);
        if ($n === 0) {
            return;
        }

        $this->SetFont('Helvetica', '', $size);
        $altoLinea = 4.3;
        $lineas = 1;
        for ($i = 0; $i < $n; $i++) {
            $lineas = max($lineas, $this->numeroLineas((string)$columnas[$i], $anchos[$i]));
        }
        $alto = $lineas * $altoLinea + 2.4;

        $this->garantizar($alto + 0.4);
        $y = $this->GetY();
        $x0 = $this->lMargin;

        $this->caja($x0, $y, array_sum($anchos), $alto, self::PRIMARY);

        $x = $x0;
        for ($i = 0; $i < $n; $i++) {
            $this->SetXY($x + 1.2, $y + 1.1);
            $this->multilinea(
                $anchos[$i] - 2.4,
                $altoLinea,
                (string)$columnas[$i],
                $size,
                self::BLANCO,
                'B',
                $alineaciones[$i] ?? 'L'
            );
            $x += $anchos[$i];
        }

        $this->SetXY($x0, $y + $alto);
    }

    /**
     * Calcula anchos proporcionales al contenido de las columnas, con mínimos
     * y máximos para evitar celdas ilegibles o desbordadas.
     *
     * @return array{0:float[],1:string[]}
     */
    protected function calcularColumnas(array $columnas, array $filas): array
    {
        $n = count($columnas);
        if ($n === 0) {
            return [[], []];
        }

        $disponible = $this->w - $this->lMargin - $this->rMargin;
        $pesos      = [];
        $alineaciones = [];

        $muestra = array_slice($filas, 0, 60);
        for ($i = 0; $i < $n; $i++) {
            $maximo = $this->ancho((string)$columnas[$i]);
            foreach ($muestra as $fila) {
                $valor = $fila[$i] ?? '';
                $maximo = max($maximo, $this->ancho(is_array($valor) ? json_encode($valor, JSON_UNESCAPED_UNICODE) : (string)$valor));
            }
            $pesos[$i]        = max(16.0, min(70.0, $maximo + 5));
            $alineaciones[$i] = $this->alineacionValor($columnas[$i]) === 'R' ? 'R' : 'L';
        }

        foreach ($muestra as $fila) {
            for ($i = 0; $i < $n; $i++) {
                if ($alineaciones[$i] === 'L' && $this->alineacionValor($fila[$i] ?? '') === 'R') {
                    $alineaciones[$i] = 'R';
                }
            }
        }

        $suma = array_sum($pesos);
        $anchos = [];
        foreach ($pesos as $peso) {
            $anchos[] = $disponible * $peso / $suma;
        }

        // Segunda pasada: respeta el mínimo absoluto de 13 mm.
        $ajuste = 0.0;
        foreach ($anchos as $i => $ancho) {
            if ($ancho < 13) {
                $ajuste += 13 - $ancho;
                $anchos[$i] = 13;
            }
        }
        if ($ajuste > 0) {
            $restantes = [];
            foreach ($anchos as $i => $ancho) {
                if ($ancho > 13) {
                    $restantes[] = $i;
                }
            }
            $totalRestante = 0.0;
            foreach ($restantes as $i) {
                $totalRestante += $anchos[$i] - 13;
            }
            foreach ($restantes as $i) {
                $anchos[$i] -= $ajuste * ($anchos[$i] - 13) / max(0.001, $totalRestante);
            }
        }

        return [$anchos, $alineaciones];
    }

    /** Convierte valores anidados en texto plano, igual que el exportador CSV. */
    protected function valorPlano(mixed $valor): string
    {
        if (is_array($valor)) {
            return (string)json_encode($valor, JSON_UNESCAPED_UNICODE);
        }
        if (is_bool($valor)) {
            return $valor ? 'Sí' : 'No';
        }
        return (string)$valor;
    }
}
