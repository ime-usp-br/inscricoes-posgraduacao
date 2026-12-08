<?php

namespace App\Http\Requests;

use App\Models\Inscricao;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AprovarDisciplinaSecretariaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canAccessSecretaria() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'disciplina' => ['nullable', 'string', Rule::in(['obrigatoria', 'opcional_1', 'opcional_2'])],
            'grupo' => [
                'nullable',
                'string',
                Rule::in([Inscricao::GRUPO_DISCIPLINAS_SEM_TAXA, Inscricao::GRUPO_DISCIPLINAS_COM_TAXA]),
            ],
        ];
    }
}
