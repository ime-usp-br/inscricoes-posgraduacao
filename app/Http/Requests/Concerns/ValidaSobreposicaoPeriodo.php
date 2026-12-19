<?php

namespace App\Http\Requests\Concerns;

use App\Models\Periodo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;
use Throwable;

trait ValidaSobreposicaoPeriodo
{
    protected function validarSobreposicaoPeriodo(Validator $validator, ?int $ignorarId = null): void
    {
        $this->validarSobreposicaoInscricoes($validator, $ignorarId);
        $this->validarSobreposicaoAnalises($validator, $ignorarId);
    }

    private function validarSobreposicaoInscricoes(Validator $validator, ?int $ignorarId): void
    {
        $intervalo = $this->intervaloDatas(
            $this->input('data_inicio_inscricao'),
            $this->input('data_fim_inscricao'),
        );

        if ($intervalo === null) {
            return;
        }

        [$inicioCarbon, $fimCarbon] = $intervalo;

        $conflito = Periodo::query()
            ->when($ignorarId !== null, fn ($query) => $query->where('id', '!=', $ignorarId))
            ->where('data_inicio_inscricao', '<=', $fimCarbon)
            ->where('data_fim_inscricao', '>=', $inicioCarbon)
            ->exists();

        if ($conflito) {
            $validator->errors()->add(
                'data_inicio_inscricao',
                'Já existe um período com inscrições nesse intervalo. Dois períodos não podem ficar abertos simultaneamente.'
            );
        }
    }

    private function validarSobreposicaoAnalises(Validator $validator, ?int $ignorarId): void
    {
        $intervaloSecretaria = $this->intervaloDatas(
            $this->input('data_inicio_analise_secretaria'),
            $this->input('data_fim_analise_secretaria'),
        );
        $intervaloProfessor = $this->intervaloDatas(
            $this->input('data_inicio_analise_professor'),
            $this->input('data_fim_analise_professor'),
        );

        if ($intervaloSecretaria === null || $intervaloProfessor === null) {
            return;
        }

        $janelas = [$intervaloSecretaria, $intervaloProfessor];

        $conflito = Periodo::query()
            ->when($ignorarId !== null, fn ($query) => $query->where('id', '!=', $ignorarId))
            ->where(function (Builder $query) use ($janelas): void {
                foreach ($janelas as [$inicio, $fim]) {
                    foreach (['secretaria', 'professor'] as $perfil) {
                        $query->orWhere(function (Builder $periodo) use ($inicio, $fim, $perfil): void {
                            $periodo->whereNotNull("data_inicio_analise_{$perfil}")
                                ->whereNotNull("data_fim_analise_{$perfil}")
                                ->where("data_inicio_analise_{$perfil}", '<=', $fim)
                                ->where("data_fim_analise_{$perfil}", '>=', $inicio);
                        });
                    }
                }
            })
            ->exists();

        if ($conflito) {
            $mensagem = 'Já existe outro período com análise nesse intervalo. Os períodos não podem ter análises simultâneas.';
            $validator->errors()->add('data_inicio_analise_secretaria', $mensagem);
            $validator->errors()->add('data_inicio_analise_professor', $mensagem);
        }
    }

    /**
     * @return array{0: Carbon, 1: Carbon}|null
     */
    private function intervaloDatas(mixed $inicio, mixed $fim): ?array
    {
        if (! is_string($inicio) || ! is_string($fim)) {
            return null;
        }

        try {
            $inicioCarbon = Carbon::parse($inicio, Periodo::BRASILIA_TIMEZONE)->startOfDay();
            $fimCarbon = Carbon::parse($fim, Periodo::BRASILIA_TIMEZONE)->endOfDay();
        } catch (Throwable) {
            return null;
        }

        if ($inicioCarbon->greaterThan($fimCarbon)) {
            return null;
        }

        return [$inicioCarbon, $fimCarbon];
    }
}
