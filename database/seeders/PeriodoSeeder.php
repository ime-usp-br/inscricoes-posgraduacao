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
                'data_fim_inscricao' => now()->addMonths(2),
                'data_fim_aceite' => $inicio->copy()->addMonthNoOverflow()->endOfDay(),
            ],
        );
    }
}
