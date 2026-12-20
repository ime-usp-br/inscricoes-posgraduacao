<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AtribuirDocenteDisciplinaRequest extends FormRequest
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
            'codpes' => ['required', 'integer', 'min:1'],
        ];
    }
}
