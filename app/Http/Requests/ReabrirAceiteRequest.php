<?php

namespace App\Http\Requests;

use App\Models\AceiteInscricao;
use Illuminate\Foundation\Http\FormRequest;

class ReabrirAceiteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    protected function prepareForValidation(): void
    {
        $aceite = $this->route('aceite');
        $id = $aceite instanceof AceiteInscricao
            ? $aceite->id
            : (is_scalar($aceite) ? (string) $aceite : null);

        if ($id !== null) {
            $this->errorBag = 'reabrir-aceite-'.$id;
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'novo_prazo' => ['required', 'date', 'after_or_equal:today'],
            'motivo' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
