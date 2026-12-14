<?php

namespace Database\Factories;

use App\Enums\AceiteDisciplinaDecisao;
use App\Models\AceiteDisciplina;
use App\Models\AceiteInscricao;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AceiteDisciplina>
 */
class AceiteDisciplinaFactory extends Factory
{
    protected $model = AceiteDisciplina::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'aceite_inscricao_id' => AceiteInscricao::factory(),
            'slot' => 'obrigatoria',
            'disciplina_ofertada_id' => null,
            'decisao' => AceiteDisciplinaDecisao::Aceita,
        ];
    }

    public function paraSlot(string $slot): static
    {
        return $this->state(fn (): array => [
            'slot' => $slot,
        ]);
    }

    public function aceita(): static
    {
        return $this->state(fn (): array => [
            'decisao' => AceiteDisciplinaDecisao::Aceita,
        ]);
    }

    public function recusada(): static
    {
        return $this->state(fn (): array => [
            'decisao' => AceiteDisciplinaDecisao::Recusada,
        ]);
    }

    public function revogada(): static
    {
        return $this->state(fn (): array => [
            'decisao' => AceiteDisciplinaDecisao::Revogada,
        ]);
    }
}
