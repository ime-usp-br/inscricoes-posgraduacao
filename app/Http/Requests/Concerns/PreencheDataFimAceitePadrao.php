<?php

namespace App\Http\Requests\Concerns;

use App\Models\Periodo;
use Illuminate\Support\Carbon;
use Throwable;

trait PreencheDataFimAceitePadrao
{
    protected function prepareForValidation(): void
    {
        $inicioInput = $this->input('data_inicio_inscricao');

        if (
            filled($this->input('data_fim_aceite'))
            || (! is_string($inicioInput) && ! is_int($inicioInput) && ! is_float($inicioInput))
            || blank($inicioInput)
        ) {
            return;
        }

        try {
            $inicio = Carbon::parse((string) $inicioInput, Periodo::BRASILIA_TIMEZONE);

            $this->merge([
                'data_fim_aceite' => $inicio->addMonthNoOverflow()->toDateString(),
            ]);
        } catch (Throwable) {
            // A validação padrão da data de início reportará o erro.
        }
    }
}
