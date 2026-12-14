<?php

namespace App\Http\Requests;

use App\Enums\PerfilCandidato;
use App\Support\NomePessoa;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InscricaoEtapa1Request extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $nome = $this->input('nome_completo');

        if (is_string($nome)) {
            $this->merge(['nome_completo' => NomePessoa::normalizar($nome)]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'nome_completo' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'perfil' => ['required', Rule::in(array_map(
                fn (PerfilCandidato $perfil): string => $perfil->value,
                PerfilCandidato::cases()
            ))],
            'numero_usp' => 'required_if:perfil,'.PerfilCandidato::AlunoUspRegular->value.'|nullable|string|max:32',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nome_completo.required' => 'Informe o nome completo.',
            'email.required' => 'Informe o e-mail.',
            'email.email' => 'Informe um e-mail válido.',
            'perfil.required' => 'Selecione o perfil do candidato.',
            'perfil.in' => 'Selecione um perfil de candidato válido.',
            'numero_usp.required_if' => 'Informe o número USP para aluno USP regular.',
        ];
    }
}
