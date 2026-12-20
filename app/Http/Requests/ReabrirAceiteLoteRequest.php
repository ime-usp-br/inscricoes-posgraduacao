<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReabrirAceiteLoteRequest extends FormRequest
{
    protected $errorBag = 'reabrir-aceite-lote';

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
            'periodo_id' => ['required', 'integer', 'exists:periodos,id'],
            'novo_prazo' => ['required', 'date', 'after_or_equal:today'],
            'motivo' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
