<?php

namespace App\Http\Requests;

use App\Models\AceiteInscricao;
use App\Models\Inscricao;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ResponderAceiteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'aceites' => ['nullable', 'array', 'max:'.AceiteInscricao::MAX_DISCIPLINAS_ACEITAS],
            'aceites.*' => ['string', Rule::in(Inscricao::SLOTS_DISCIPLINA)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'aceites.max' => 'Você pode aceitar no máximo '.AceiteInscricao::MAX_DISCIPLINAS_ACEITAS.' disciplinas.',
        ];
    }

    /**
     * @return list<string>
     */
    public function slotsSelecionados(): array
    {
        $slots = (array) $this->input('aceites', []);

        return array_values(array_unique(array_map(
            fn (mixed $slot): string => is_scalar($slot) ? (string) $slot : '',
            $slots
        )));
    }
}
