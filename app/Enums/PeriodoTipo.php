<?php

namespace App\Enums;

enum PeriodoTipo: string
{
    case Regular = 'regular';
    case Verao = 'verao';
    case Inverno = 'inverno';
    case Especial = 'especial';

    public function label(): string
    {
        return match ($this) {
            self::Regular => 'Regular',
            self::Verao => 'Verão',
            self::Inverno => 'Inverno',
            self::Especial => 'Especial',
        };
    }
}
