<?php

namespace App\Enums;

enum PerfilCandidato: string
{
    case AlunoUspRegular = 'aluno_usp_regular';
    case ExAlunoUspRegular = 'ex_aluno_usp_regular';
    case PublicoExterno = 'publico_externo';

    public function label(): string
    {
        return match ($this) {
            self::AlunoUspRegular => 'Aluno USP regular',
            self::ExAlunoUspRegular => 'Ex-aluno USP regular',
            self::PublicoExterno => 'Público externo',
        };
    }

    public function pagaTaxa(): bool
    {
        return $this === self::PublicoExterno;
    }

    public function usaNumeroUsp(): bool
    {
        return $this !== self::PublicoExterno;
    }
}
