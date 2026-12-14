<?php

namespace App\Enums;

enum AceiteDisciplinaDecisao: string
{
    case Aceita = 'aceita';
    case Recusada = 'recusada';
    case Revogada = 'revogada';

    public function label(): string
    {
        return match ($this) {
            self::Aceita => 'Aceita',
            self::Recusada => 'Recusada',
            self::Revogada => 'Revogada',
        };
    }
}
