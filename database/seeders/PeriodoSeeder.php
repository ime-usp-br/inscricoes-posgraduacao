<?php

namespace Database\Seeders;

use App\Enums\PeriodoTipo;
use App\Models\Periodo;
use Illuminate\Database\Seeder;

class PeriodoSeeder extends Seeder
{
    public function run(): void
    {
        $inicio = now()->subWeek();

        Periodo::query()->updateOrCreate(
            [
                'ano' => (int) date('Y'),
                'semestre' => 1,
                'tipo' => PeriodoTipo::Regular,
            ],
            [
                'nome' => null,
                'data_inicio_inscricao' => $inicio,
                'data_fim_inscricao' => now()->addMonth(),
                'data_inicio_analise_secretaria' => $inicio,
                'data_fim_analise_secretaria' => now()->addMonths(2),
                'data_inicio_analise_professor' => $inicio,
                'data_fim_analise_professor' => now()->addMonths(2),
                'data_inicio_aceite' => $inicio,
                'data_fim_aceite' => now()->addMonths(3),
            ],
        );
    }
}
