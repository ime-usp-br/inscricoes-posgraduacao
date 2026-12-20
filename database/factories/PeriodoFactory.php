<?php

namespace Database\Factories;

use App\Enums\PeriodoTipo;
use App\Models\Periodo;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Periodo>
 */
class PeriodoFactory extends Factory
{
    protected $model = Periodo::class;

    private static int $periodoFactoryCounter = 0;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $suffix = self::$periodoFactoryCounter++;

        return [
            'ano' => (int) date('Y') + intdiv($suffix, 2),
            'semestre' => ($suffix % 2) + 1,
            'tipo' => PeriodoTipo::Regular,
            'nome' => null,
            'data_inicio_inscricao' => now()->subWeek(),
            'data_fim_inscricao' => now()->addMonth(),
            'data_inicio_analise_secretaria' => now()->subWeek(),
            'data_fim_analise_secretaria' => now()->addMonth(),
            'data_inicio_analise_professor' => now()->subWeek(),
            'data_fim_analise_professor' => now()->addMonth(),
            'data_inicio_aceite' => now()->subWeek(),
            'data_fim_aceite' => now()->addMonth(),
        ];
    }

    public function verao(): static
    {
        return $this->state(fn (): array => [
            'tipo' => PeriodoTipo::Verao,
        ]);
    }

    public function inverno(): static
    {
        return $this->state(fn (): array => [
            'tipo' => PeriodoTipo::Inverno,
        ]);
    }

    public function especial(): static
    {
        return $this->state(fn (): array => [
            'tipo' => PeriodoTipo::Especial,
        ]);
    }

    public function comNome(string $nome): static
    {
        return $this->state(fn (): array => [
            'nome' => $nome,
        ]);
    }
}
