<?php

namespace App\Http\Requests;

use App\Enums\PeriodoTipo;
use App\Http\Requests\Concerns\ValidaSobreposicaoPeriodo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdatePeriodoRequest extends FormRequest
{
    use ValidaSobreposicaoPeriodo;

    public function authorize(): bool
    {
        return true;
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $periodo = $this->route('periodo');
            $chave = $periodo instanceof Model ? $periodo->getKey() : null;
            $periodoId = is_int($chave) ? $chave : (is_string($chave) && ctype_digit($chave) ? (int) $chave : null);

            $this->validarSobreposicaoPeriodo($validator, $periodoId);
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $periodo = $this->route('periodo');
        $periodoId = $periodo instanceof Model ? $periodo->getKey() : null;
        $semestre = $this->integer('semestre');
        $tipo = $this->string('tipo')->toString();

        return [
            'ano' => [
                'required',
                'integer',
                Rule::unique('periodos', 'ano')
                    ->where(fn (Builder $query) => $query
                        ->where('semestre', $semestre)
                        ->where('tipo', $tipo))
                    ->ignore($periodoId),
            ],
            'semestre' => 'required|integer|in:1,2',
            'tipo' => ['required', Rule::in(array_map(
                fn (PeriodoTipo $tipo): string => $tipo->value,
                PeriodoTipo::cases()
            ))],
            'nome' => 'nullable|string|max:100',
            'data_inicio_inscricao' => ['required', 'date', 'before_or_equal:data_fim_inscricao'],
            'data_fim_inscricao' => [
                'required',
                'date',
                'after_or_equal:data_inicio_inscricao',
                'before_or_equal:data_fim_analise_secretaria',
                'before_or_equal:data_fim_analise_professor',
            ],
            'data_inicio_analise_secretaria' => [
                'required',
                'date',
                'after_or_equal:data_inicio_inscricao',
                'before_or_equal:data_fim_analise_secretaria',
            ],
            'data_fim_analise_secretaria' => [
                'required',
                'date',
                'after_or_equal:data_inicio_analise_secretaria',
                'after_or_equal:data_fim_inscricao',
                'before_or_equal:data_fim_aceite',
            ],
            'data_inicio_analise_professor' => [
                'required',
                'date',
                'after_or_equal:data_inicio_inscricao',
                'before_or_equal:data_fim_analise_professor',
            ],
            'data_fim_analise_professor' => [
                'required',
                'date',
                'after_or_equal:data_inicio_analise_professor',
                'after_or_equal:data_fim_inscricao',
                'before_or_equal:data_fim_aceite',
            ],
            'data_inicio_aceite' => [
                'required',
                'date',
                'after_or_equal:data_inicio_analise_secretaria',
                'after_or_equal:data_inicio_analise_professor',
                'before_or_equal:data_fim_aceite',
            ],
            'data_fim_aceite' => [
                'required',
                'date',
                'after_or_equal:data_inicio_aceite',
                'after_or_equal:data_fim_analise_secretaria',
                'after_or_equal:data_fim_analise_professor',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ano.required' => 'O campo ano é obrigatório.',
            'ano.integer' => 'O campo ano deve ser um número inteiro.',
            'ano.unique' => 'Já existe um período cadastrado para esse ano, semestre e tipo.',
            'semestre.required' => 'O campo semestre é obrigatório.',
            'semestre.integer' => 'O campo semestre deve ser um número inteiro.',
            'semestre.in' => 'O campo semestre deve ser 1 ou 2.',
            'tipo.required' => 'O tipo do período é obrigatório.',
            'tipo.in' => 'O tipo do período é inválido.',
            'nome.max' => 'O nome do período deve ter no máximo 100 caracteres.',
            'data_inicio_inscricao.required' => 'O campo data de início das inscrições é obrigatório.',
            'data_inicio_inscricao.date' => 'O campo data de início das inscrições deve ser uma data válida.',
            'data_inicio_inscricao.before_or_equal' => 'A data de início das inscrições deve ser anterior ou igual à data de fim das inscrições.',
            'data_fim_inscricao.required' => 'O campo data de fim das inscrições é obrigatório.',
            'data_fim_inscricao.date' => 'O campo data de fim das inscrições deve ser uma data válida.',
            'data_fim_inscricao.after_or_equal' => 'A data de fim das inscrições deve ser posterior ou igual à data de início das inscrições.',
            'data_fim_inscricao.before_or_equal' => 'A data de fim das inscrições deve ser anterior ou igual à data de fim das análises.',
            'data_inicio_analise_secretaria.required' => 'O campo data de início da análise da secretaria é obrigatório.',
            'data_inicio_analise_secretaria.date' => 'O campo data de início da análise da secretaria deve ser uma data válida.',
            'data_inicio_analise_secretaria.after_or_equal' => 'A data de início da análise da secretaria deve ser posterior ou igual à data de início das inscrições.',
            'data_inicio_analise_secretaria.before_or_equal' => 'A data de início da análise da secretaria deve ser anterior ou igual à data de fim da análise da secretaria.',
            'data_fim_analise_secretaria.required' => 'O campo data de fim da análise da secretaria é obrigatório.',
            'data_fim_analise_secretaria.date' => 'O campo data de fim da análise da secretaria deve ser uma data válida.',
            'data_fim_analise_secretaria.after_or_equal' => 'A data de fim da análise da secretaria deve ser posterior ou igual às datas de início da análise da secretaria e de fim das inscrições.',
            'data_fim_analise_secretaria.before_or_equal' => 'A data de fim da análise da secretaria deve ser anterior ou igual à data de fim do aceite.',
            'data_inicio_analise_professor.required' => 'O campo data de início da análise dos professores é obrigatório.',
            'data_inicio_analise_professor.date' => 'O campo data de início da análise dos professores deve ser uma data válida.',
            'data_inicio_analise_professor.after_or_equal' => 'A data de início da análise dos professores deve ser posterior ou igual à data de início das inscrições.',
            'data_inicio_analise_professor.before_or_equal' => 'A data de início da análise dos professores deve ser anterior ou igual à data de fim da análise dos professores.',
            'data_fim_analise_professor.required' => 'O campo data de fim da análise dos professores é obrigatório.',
            'data_fim_analise_professor.date' => 'O campo data de fim da análise dos professores deve ser uma data válida.',
            'data_fim_analise_professor.after_or_equal' => 'A data de fim da análise dos professores deve ser posterior ou igual às datas de início da análise dos professores e de fim das inscrições.',
            'data_fim_analise_professor.before_or_equal' => 'A data de fim da análise dos professores deve ser anterior ou igual à data de fim do aceite.',
            'data_inicio_aceite.required' => 'O campo data de início do aceite é obrigatório.',
            'data_inicio_aceite.date' => 'O campo data de início do aceite deve ser uma data válida.',
            'data_inicio_aceite.after_or_equal' => 'A data de início do aceite deve ser posterior ou igual às datas de início das análises da secretaria e dos professores.',
            'data_inicio_aceite.before_or_equal' => 'A data de início do aceite deve ser anterior ou igual à data de fim do aceite.',
            'data_fim_aceite.required' => 'O campo data de fim do aceite é obrigatório.',
            'data_fim_aceite.date' => 'O campo data de fim do aceite deve ser uma data válida.',
            'data_fim_aceite.after_or_equal' => 'A data de fim do aceite deve ser posterior ou igual às datas de início do aceite e de fim das análises.',
        ];
    }
}
