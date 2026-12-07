<?php

namespace App\Enums;

enum SituacaoAtribuicaoDocente: string
{
    case Manual = 'manual';
    case Replicado = 'replicado';
    case MultiplosMinistrantes = 'multiplos_ministrantes';
    case SemMinistrantes = 'sem_ministrantes';
    case EmailPendente = 'email_pendente';
    case NaoSincronizado = 'nao_sincronizado';

    public function label(): string
    {
        return match ($this) {
            self::Manual => 'Manual',
            self::Replicado => 'Automática',
            self::MultiplosMinistrantes => 'Múltiplos ministrantes',
            self::SemMinistrantes => 'Sem ministrante',
            self::EmailPendente => 'E-mail pendente',
            self::NaoSincronizado => 'Não sincronizado',
        };
    }
}
