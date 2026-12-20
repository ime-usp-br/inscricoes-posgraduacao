<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReenviarConvitesAceiteLoteRequest extends FormRequest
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
            'periodo_id' => ['required', 'integer', 'exists:periodos,id'],
        ];
    }
}
