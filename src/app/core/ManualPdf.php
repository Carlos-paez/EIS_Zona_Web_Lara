<?php

namespace App\Core;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

/**
 * Manual de usuario en PDF, generado con FPDF a partir del propio HTML de la
 * vista. El contenido no se duplica: se lee el marcado del manual, se extraen
 * módulos, pasos, avisos y tablas y se maqueta en páginas A4.
 *
 * Las capturas SVG no se incrustan (FPDF no las soporta); el PDF incluye sus
 * leyendas para que la referencia siga siendo completa y buscable.
 */
final class ManualPdf extends FpdfDocument
{
    private const VERSION_MANUAL = '1.2 · Nov 2026';

    private DOMXPath $xpath;

    public function __construct()
    {
        parent::__construct('Manual de Usuario · EIS System', 'Guía visual del Sistema de Gestión Integral');

        $rutaVista = __DIR__ . '/../Views/manual_usuario.php';
        if (!is_file($rutaVista)) {
            throw new \RuntimeException('No se encontró la vista del manual de usuario.');
        }

        $html = (string)file_get_contents($rutaVista);
        $html = (string)preg_replace('/<script\b[^>]*>.*?<\/script>/is', '', $html);
        $html = (string)preg_replace('/<style\b[^>]*>.*?<\/style>/is', '', $html);

        $dom = new DOMDocument();
        $anterior = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8"?>' . $html);
        libxml_clear_errors();
        libxml_use_internal_errors($anterior);

        $this->xpath = new DOMXPath($dom);
    }

    public function generar(): void
    {
        $this->portada();
        $this->indice();

        $secciones = $this->xpath->query('//div[contains(concat(" ", normalize-space(@class), " "), " manual-section ")]') ?: [];
        $primera = true;

        foreach ($secciones as $seccion) {
            if (!$seccion instanceof DOMElement) {
                continue;
            }
            if (!$primera) {
                $this->AddPage();
            }
            $primera = false;

            $this->cabeceraModulo($seccion);

            $contenido = $this->xpath->query('.//div[contains(concat(" ", normalize-space(@class), " "), " card-content ")]', $seccion)->item(0);
            if ($contenido instanceof DOMElement) {
                foreach ($contenido->childNodes as $hijo) {
                    if ($hijo instanceof DOMElement) {
                        $this->renderNodo($hijo);
                    }
                }
            }
        }
    }

    private function portada(): void
    {
        $this->AddPage();
        $y = $this->GetY();

        $this->caja(14, $y, 182, 66, self::PRIMARY_DARK);
        $this->caja(14, $y, 2, 66, self::ACCENT);

        $this->escribir(22, $y + 9, 'EIS SYSTEM', 10, [196, 205, 245], 'B');
        $this->escribir(22, $y + 21, 'Manual de', 20, self::BLANCO);
        $this->escribir(22, $y + 31, 'Usuario', 28, self::BLANCO, 'B');
        $this->escribir(22, $y + 45, 'Guía visual del Sistema de Gestión Integral', 10, [214, 222, 255]);
        $this->escribir(22, $y + 52, 'Zona Web Lara · Uso interno', 9, [196, 205, 245]);

        $this->SetY($y + 72);
        $this->escribir(14, $this->GetY(), 'DATOS DEL DOCUMENTO', 8, self::MUTED, 'B');
        $this->espacio(6);

        $datos = [
            ['Versión', self::VERSION_MANUAL],
            ['Módulos documentados', '14'],
            ['Ilustraciones de referencia', '29 (disponibles en la versión web)'],
            ['Fecha de generación', date('d/m/Y H:i')],
            ['Elaborado por', 'EIS System · Zona Web Lara'],
        ];

        foreach ($datos as [$etiqueta, $valor]) {
            $filaY = $this->GetY();
            $this->caja(14, $filaY, 182, 9, self::FONDO);
            $this->escribir(17, $filaY + 2.4, $etiqueta, 8, self::MUTED, 'B');
            $this->escribir(75, $filaY + 2.4, $valor, 8, self::TINTA);
            $this->SetY($filaY + 11);
        }

        $this->espacio(6);
        $this->SetXY(14, $this->GetY());
        $this->multilinea(
            182,
            4.2,
            'Este documento se genera automáticamente con FPDF a partir del manual publicado en el sistema. '
            . 'Las figuras se muestran en la versión web; aquí se conservan sus leyendas.',
            8,
            self::MUTED,
            '',
            'J'
        );
    }

    private function indice(): void
    {
        $this->AddPage();
        $this->escribir(14, $this->GetY(), 'CONTENIDO', 16, self::PRIMARY_DARK, 'B');
        $this->espacio(3);
        $this->separador($this->GetY() + 1);
        $this->espacio(5);

        $items = $this->xpath->query('//a[contains(concat(" ", normalize-space(@class), " "), " manual-toc-item ")]') ?: [];
        $numero = 1;

        foreach ($items as $item) {
            if (!$item instanceof DOMElement) {
                continue;
            }

            $titulo = $this->texto($this->xpath->query('.//strong', $item)->item(0));
            $detalle = $this->texto($this->xpath->query('.//small', $item)->item(0));
            if ($titulo === '') {
                continue;
            }

            $this->garantizar(13);
            $y = $this->GetY();
            $this->caja(14, $y, 182, 10.5, $numero % 2 === 1 ? self::CEBRA : self::BLANCO);
            $this->caja(14, $y, 10, 10.5, self::PRIMARY);
            $this->escribir(14, $y + 3, str_pad((string)$numero, 2, '0', STR_PAD_LEFT), 8, self::BLANCO, 'B', 'C', 10);
            $this->escribir(28, $y + 2.7, $titulo, 9, self::TINTA, 'B');
            if ($detalle !== '') {
                $this->escribir(28, $y + 6.2, $detalle, 7.3, self::MUTED);
            }
            $this->SetY($y + 12.5);
            $numero++;
        }
    }

    private function cabeceraModulo(DOMElement $seccion): void
    {
        $titulo = $this->texto($this->xpath->query('.//div[contains(@class,"manual-section-head")]//h3', $seccion)->item(0));
        $kicker = $this->texto($this->xpath->query('.//span[contains(@class,"manual-kicker")]', $seccion)->item(0));
        if ($titulo === '') {
            $titulo = 'Módulo';
        }

        $y = $this->GetY();
        $this->caja(14, $y, 182, 17, self::FONDO);
        $this->caja(14, $y, 1.6, 17, self::PRIMARY);

        $this->escribir(20, $y + 3, $kicker !== '' ? mb_strtoupper($kicker, 'UTF-8') : 'MÓDULO', 7.5, self::PRIMARY, 'B');
        $this->escribir(20, $y + 8.4, $titulo, 13, self::PRIMARY_DARK, 'B');

        $this->SetY($y + 21);
    }

    private function renderNodo(DOMElement $nodo): void
    {
        $clases = $this->clases($nodo);

        if (str_contains($clases, 'manual-section-head')) {
            return;
        }
        if (str_contains($clases, 'manual-back') || str_contains($clases, 'print-')) {
            return;
        }
        if (str_contains($clases, 'manual-subtitle')) {
            $this->subtitulo($this->texto($nodo));
            return;
        }
        if (str_contains($clases, 'manual-step')) {
            $this->paso($nodo);
            return;
        }
        if (str_contains($clases, 'manual-tip') || str_contains($clases, 'manual-warn')) {
            $this->callout($nodo, str_contains($clases, 'manual-warn'));
            return;
        }
        if (str_contains($clases, 'manual-box')) {
            $this->cajaInformativa($nodo);
            return;
        }
        if (str_contains($clases, 'manual-table') || $nodo->tagName === 'table') {
            $this->tablaHtml($nodo);
            return;
        }
        if ($nodo->tagName === 'figure' || str_contains($clases, 'manual-figure')) {
            $this->figura($nodo);
            return;
        }
        if (str_contains($clases, 'manual-lead') || $nodo->tagName === 'p') {
            $this->parrafo($this->texto($nodo));
            return;
        }

        foreach ($nodo->childNodes as $hijo) {
            if ($hijo instanceof DOMElement) {
                $this->renderNodo($hijo);
            }
        }
    }

    private function subtitulo(string $texto): void
    {
        if ($texto === '') {
            return;
        }
        $this->garantizar(11);
        $y = $this->GetY();
        $this->caja(14, $y, 1.4, 6.5, self::ACCENT);
        $this->escribir(19, $y + 0.6, $texto, 10, self::PRIMARY_DARK, 'B');
        $this->SetY($y + 9);
    }

    private function parrafo(string $texto): void
    {
        if ($texto === '') {
            return;
        }
        $this->SetFont('Helvetica', '', 8.6);
        $alto = $this->numeroLineas($texto, 182) * 4.1 + 2;
        $this->garantizar($alto);

        $this->SetXY(14, $this->GetY());
        $this->multilinea(182, 4.1, $texto, 8.6, self::TINTA, '', 'J');
        $this->espacio(2.4);
    }

    private function paso(DOMElement $nodo): void
    {
        $texto = $this->texto($nodo);
        if ($texto === '') {
            return;
        }

        $numeroNodo = $this->xpath->query('./*[contains(@class,"step-num")]', $nodo)->item(0);
        $numero = $numeroNodo ? $this->texto($numeroNodo) : '•';

        $this->SetFont('Helvetica', '', 8.4);
        $alto = $this->numeroLineas($texto, 165) * 3.9 + 3.4;
        $this->garantizar($alto);

        $y = $this->GetY();
        $this->caja(14, $y, 6.5, 6.5, self::PRIMARY);
        $this->escribir(14, $y + 1.5, $numero, 8, self::BLANCO, 'B', 'C', 6.5);
        $this->SetXY(23, $y + 1);
        $this->multilinea(165, 3.9, $texto, 8.4, self::TINTA);
        $this->SetY(max($y + $alto, $this->GetY()));
        $this->espacio(1.2);
    }

    private function callout(DOMElement $nodo, bool $advertencia): void
    {
        $strong = $this->xpath->query('.//strong', $nodo)->item(0);
        $span   = $this->xpath->query('.//span', $nodo)->item(0);
        $etiqueta = $strong ? $this->texto($strong) : ($advertencia ? 'Cuidado' : 'Tip');
        $cuerpo   = $span ? $this->texto($span) : $this->texto($nodo);
        if ($cuerpo === '') {
            return;
        }

        $texto = $etiqueta . ': ' . $cuerpo;
        $this->SetFont('Helvetica', '', 8.2);
        $alto = $this->numeroLineas($texto, 166) * 3.8 + 5;
        $this->garantizar($alto);

        $y = $this->GetY();
        $color = $advertencia ? self::ALERTA : self::PRIMARY;
        $fondo = $advertencia ? self::ALERTA_FONDO : self::FONDO;
        $this->caja(14, $y, 182, $alto, $fondo, self::LINEA);
        $this->caja(14, $y, 1.4, $alto, $color);
        $this->SetXY(19, $y + 2.4);
        $this->multilinea(172, 3.8, $texto, 8.2, $advertencia ? self::ALERTA : self::TINTA, '', 'L');
        $this->SetY($y + $alto + 2);
    }

    private function cajaInformativa(DOMElement $nodo): void
    {
        $strong = $this->xpath->query('.//strong', $nodo)->item(0);
        $span   = $this->xpath->query('.//span', $nodo)->item(0);
        $titulo = $strong ? $this->texto($strong) : $this->texto($nodo);
        $detalle = $span ? $this->texto($span) : '';

        $texto = $detalle !== '' ? $titulo . ' — ' . $detalle : $titulo;
        if ($texto === '') {
            return;
        }

        $this->SetFont('Helvetica', '', 8.2);
        $alto = $this->numeroLineas($texto, 168) * 3.8 + 2.6;
        $this->garantizar($alto);

        $y = $this->GetY();
        $this->caja(14, $y, 182, $alto, self::CEBRA);
        $this->SetXY(19, $y + 1.3);
        $this->multilinea(172, 3.8, $texto, 8.2, self::TINTA);
        $this->SetY($y + $alto + 1.4);
    }

    private function figura(DOMElement $nodo): void
    {
        $figcaption = $this->xpath->query('.//figcaption', $nodo)->item(0);
        $texto = $figcaption ? $this->texto($figcaption) : '';
        if ($texto === '') {
            return;
        }
        $texto = str_replace(' Ampliar', '', $texto);

        $this->SetFont('Helvetica', 'I', 7.8);
        $alto = $this->numeroLineas($texto, 172) * 3.6 + 4;
        $this->garantizar($alto);

        $y = $this->GetY();
        $this->caja(14, $y, 182, $alto, self::BLANCO, self::LINEA);
        $this->SetXY(19, $y + 2);
        $this->multilinea(172, 3.6, $texto, 7.8, self::MUTED, 'I');
        $this->SetY($y + $alto + 2);
    }

    private function tablaHtml(DOMElement $nodo): void
    {
        $tabla = $nodo->tagName === 'table' ? $nodo : $this->xpath->query('.//table', $nodo)->item(0);
        if (!$tabla instanceof DOMElement) {
            return;
        }

        $thNodos = $this->xpath->query('.//thead//th', $tabla) ?: [];
        $columnas = [];
        foreach ($thNodos as $th) {
            $columnas[] = $this->texto($th);
        }
        if ($columnas === []) {
            return;
        }

        $filas = [];
        $trNodos = $this->xpath->query('.//tbody//tr', $tabla) ?: [];
        foreach ($trNodos as $tr) {
            $celdas = [];
            foreach ($this->xpath->query('./td', $tr) ?: [] as $td) {
                $celdas[] = $this->texto($td);
            }
            if ($celdas !== []) {
                $filas[] = $celdas;
            }
        }

        [$anchos, $alineaciones] = $this->calcularColumnas($columnas, $filas);
        $this->tabla($columnas, $filas, $anchos, $alineaciones, 7.8);
        $this->espacio(3);
    }

    private function clases(DOMElement $nodo): string
    {
        return ' ' . trim((string)$nodo->getAttribute('class')) . ' ';
    }

    private function texto(?DOMNode $nodo): string
    {
        if ($nodo === null) {
            return '';
        }

        $clon = $nodo->cloneNode(true);
        $documento = $clon->ownerDocument;
        if ($documento !== null) {
            $xpath = new DOMXPath($documento);
            $ruido = $xpath->query('.//i | .//*[contains(@class,"step-num")] | .//*[contains(@class,"fig-num")] | .//*[contains(@class,"toc-num")]', $clon) ?: [];
            foreach ($ruido as $elemento) {
                $elemento->parentNode?->removeChild($elemento);
            }
        }

        return (string)preg_replace('/\s+/', ' ', trim($clon->textContent ?? ''));
    }
}
