<?php

namespace Database\Factories;

use App\Models\DisciplinaOfertada;
use App\Models\Periodo;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DisciplinaOfertada>
 */
class DisciplinaOfertadaFactory extends Factory
{
    protected $model = DisciplinaOfertada::class;

    private static int $proximoCodigo = 9000;

    public function definition(): array
    {
        return [
            'periodo_id' => Periodo::factory(),
            'departamento' => $this->faker->randomElement(['MAT', 'MAC', 'MAP', 'MAE', 'MPM']),
            'codigo' => str_pad((string) (self::$proximoCodigo++), 4, '0', STR_PAD_LEFT),
            'nome' => $this->faker->sentence(3),
            'professor_nome' => $this->faker->optional()->name(),
            'professor_email' => $this->faker->optional()->safeEmail(),
        ];
    }

    public function comPagamento(): static
    {
        return $this->state(fn (): array => [
            'departamento' => 'MAC',
        ]);
    }

    public function semPagamento(): static
    {
        return $this->state(fn (): array => [
            'departamento' => 'MAT',
        ]);
    }

    public function paraDepartamento(string $departamento): static
    {
        return $this->state(fn (): array => [
            'departamento' => $departamento,
        ]);
    }
}
