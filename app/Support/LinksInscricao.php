<?php

namespace App\Support;

use App\Models\Inscricao;
use DateTimeInterface;
use Illuminate\Support\Facades\URL;

class LinksInscricao
{
    public const DEFAULT_VALIDADE_DIAS = 90;

    public static function acompanhamento(Inscricao $inscricao, ?DateTimeInterface $expiraEm = null): string
    {
        return URL::temporarySignedRoute(
            'inscricao.acompanhar',
            $expiraEm ?? now()->addDays(self::validadeDias()),
            ['inscricao' => $inscricao->id],
        );
    }

    public static function retomar(Inscricao $inscricao, ?DateTimeInterface $expiraEm = null): string
    {
        return URL::temporarySignedRoute(
            'inscricao.acompanhar.retomar',
            $expiraEm ?? now()->addDays(self::validadeDias()),
            ['inscricao' => $inscricao->id],
        );
    }

    public static function validadeDias(): int
    {
        $valor = config('inscricoes.link_validade_dias', self::DEFAULT_VALIDADE_DIAS);

        return is_numeric($valor) ? max(1, (int) $valor) : self::DEFAULT_VALIDADE_DIAS;
    }
}
