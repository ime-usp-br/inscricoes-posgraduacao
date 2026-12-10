<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Inscricao;
use Illuminate\Http\Request;

/**
 * Mantém o contexto da listagem (filtros e página) nos redirecionamentos
 * e nos links para o detalhe da inscrição, para que "Voltar à lista"
 * não perca o filtro em uso.
 *
 * Só parâmetros presentes na requisição são propagados, então a mesma
 * lista de chaves serve para a listagem da Secretaria e do professor.
 */
trait RedirecionaParaShowInscricao
{
    /**
     * @var list<string>
     */
    protected const PARAMS_LISTAGEM = [
        'q',
        'periodo_id',
        'disciplina_id',
        'aprovacao',
        'pagamento',
        'page',
    ];

    /**
     * Filtros e página da listagem presentes na requisição atual.
     *
     * @return array<string, mixed>
     */
    protected function contextoListagem(Request $request): array
    {
        /** @var array<string, mixed> $contexto */
        $contexto = $request->only(self::PARAMS_LISTAGEM);

        return $contexto;
    }

    /**
     * @return array<string, mixed>
     */
    protected function parametrosShowInscricao(Inscricao $inscricao, Request $request): array
    {
        return array_merge(['inscricao' => $inscricao], $this->contextoListagem($request));
    }
}
