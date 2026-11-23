<?php

namespace App\Core;

/**
 * Fragmentos de validación reutilizados por los controladores.
 *
 * Centraliza las reglas que aparecen idénticas en varios módulos para que
 * un cambio de patrón o longitud se haga una sola vez, sin alterar el
 * significado de cada campo (etiqueta, mensaje y límites se mantienen).
 */
final class Reglas
{
    public static function id(string $label): array
    {
        return ['label' => $label, 'type' => 'id'];
    }

    public static function descripcion(int $max = 1000): array
    {
        return [
            'label'          => 'descripción',
            'type'           => 'texto',
            'required'       => false,
            'max'            => $max,
            'pattern'        => Validator::patron('aplicacion.descripcion'),
            'patternMessage' => 'La descripción contiene caracteres no permitidos',
        ];
    }

    public static function direccion(int $max = 500): array
    {
        return [
            'label'          => 'dirección',
            'type'           => 'texto',
            'required'       => false,
            'max'            => $max,
            'pattern'        => Validator::patron('aplicacion.direccion'),
            'patternMessage' => 'La dirección contiene caracteres no permitidos',
        ];
    }
}
