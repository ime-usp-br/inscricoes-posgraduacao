<?php

namespace App\Http\Requests\Concerns;

use App\Models\Periodo;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;
use Throwable;

trait ValidaSobreposicaoPeriodo
{
    protected function validarSobreposicaoPeriodo(Validator $validator, ?int $ignorarId = null): void
    {
        $inicio = $this->input('data_inicio_inscricao');
        $fim = $this->input('data_fim_inscricao');

        if (! is_string($inicio) || ! is_string($fim)) {
            return;
        }

        try {
            $inicioCarbon = Carbon::parse($inicio, Periodo::BRASILIA_TIMEZONE)->startOfDay();
            $fimCarbon = Carbon::parse($fim, Periodo::BRASILIA_TIMEZONE)->endOfDay();
        } catch (Throwable) {
            return;
        }

        if ($inicioCarbon->greaterThan($fimCarbon)) {
            return;
        }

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
}
