<?php

namespace App\Enums;

enum PeriodoStatus: string
{
    case Inscricoes = 'inscricoes';
    case Analise = 'analise';
    case Aceite = 'aceite';
    case Fechado = 'fechado';

    public function label(): string
    {
        return match ($this) {
            self::Inscricoes => 'Inscrições',
            self::Analise => 'Análise',
            self::Aceite => 'Aceite',
            self::Fechado => 'Fechado',
        };
    }
}
