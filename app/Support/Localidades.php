<?php

namespace App\Support;

class Localidades
{
    /**
     * @return list<string>
     */
    public static function paises(): array
    {
        $paises = config('localidades.paises', []);

        if (! is_array($paises)) {
            return [];
        }

        return array_values(array_filter($paises, 'is_string'));
    }

    /**
     * @return list<string>
     */
    public static function estadosBrasileiros(): array
    {
        $estados = config('localidades.estados_brasileiros', []);

        if (! is_array($estados)) {
            return [];
        }

        return array_values(array_filter($estados, 'is_string'));
    }

    public static function ehBrasil(?string $pais): bool
    {
        return mb_strtolower(trim((string) $pais), 'UTF-8') === 'brasil';
    }
}
