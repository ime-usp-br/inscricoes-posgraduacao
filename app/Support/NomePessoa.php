<?php

namespace App\Support;

class NomePessoa
{
    /** @var list<string> */
    private const PARTICULAS = ['de', 'da', 'do', 'das', 'dos', 'e'];

    /**
     * Normaliza nomes digitados totalmente em maiúsculas ou minúsculas,
     * preservando nomes que já possuem capitalização intencional.
     */
    public static function normalizar(?string $nome): string
    {
        $nome = preg_replace('/\s+/u', ' ', trim((string) $nome)) ?? trim((string) $nome);

        if ($nome === '') {
            return '';
        }

        $minusculo = mb_strtolower($nome, 'UTF-8');
        $maiusculo = mb_strtoupper($nome, 'UTF-8');

        if ($nome !== $minusculo && $nome !== $maiusculo) {
            return $nome;
        }

        $titulo = preg_replace_callback(
            '/(^|[\s\-\'’])([\p{L}])/u',
            fn (array $partes): string => $partes[1].mb_strtoupper($partes[2], 'UTF-8'),
            $minusculo
        );

        if (! is_string($titulo)) {
            return $nome;
        }

        $palavras = explode(' ', $titulo);

        foreach ($palavras as $indice => &$palavra) {
            if ($indice === 0) {
                continue;
            }

            if (in_array(mb_strtolower($palavra, 'UTF-8'), self::PARTICULAS, true)) {
                $palavra = mb_strtolower($palavra, 'UTF-8');
            }
        }

        unset($palavra);

        return implode(' ', $palavras);
    }
}
