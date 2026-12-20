<?php

namespace App\Http\Requests;

use App\Models\AceiteInscricao;
use Illuminate\Foundation\Http\FormRequest;

class CancelarAceiteRequest extends FormRequest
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
            $this->errorBag = 'cancelar-aceite-'.$id;
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'motivo' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
