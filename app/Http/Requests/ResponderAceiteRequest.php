<?php

namespace App\Http\Requests;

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
            'aceites' => ['nullable', 'array'],
            'aceites.*' => ['string', Rule::in(Inscricao::SLOTS_DISCIPLINA)],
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
