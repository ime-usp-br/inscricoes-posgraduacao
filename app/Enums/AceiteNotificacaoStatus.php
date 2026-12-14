<?php

namespace App\Enums;

enum AceiteNotificacaoStatus: string
{
    case NaoEnviada = 'nao_enviada';
    case Agendada = 'agendada';
    case Enviada = 'enviada';
    case Falhou = 'falhou';

    public function label(): string
    {
        return match ($this) {
            self::NaoEnviada => 'Não enviada',
            self::Agendada => 'Agendada',
            self::Enviada => 'Enviada',
            self::Falhou => 'Falhou',
        };
    }
}
