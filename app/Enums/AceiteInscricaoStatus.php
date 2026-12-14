<?php

namespace App\Enums;

enum AceiteInscricaoStatus: string
{
    case Pendente = 'pendente';
    case Respondido = 'respondido';
    case Expirado = 'expirado';
    case Cancelado = 'cancelado';

    public function label(): string
    {
        return match ($this) {
            self::Pendente => 'Aguardando aceite',
            self::Respondido => 'Respondido',
            self::Expirado => 'Expirado',
            self::Cancelado => 'Cancelado',
        };
    }
}
