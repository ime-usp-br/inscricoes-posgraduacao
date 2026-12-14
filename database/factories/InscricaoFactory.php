<?php

namespace Database\Factories;

use App\Enums\InscricaoStatus;
use App\Enums\PerfilCandidato;
use App\Models\DisciplinaOfertada;
use App\Models\Inscricao;
use App\Models\Periodo;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Inscricao>
 */
class InscricaoFactory extends Factory
{
    protected $model = Inscricao::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'periodo_id' => Periodo::factory(),
            'nome_completo' => $this->faker->name(),
            'email' => $this->faker->safeEmail(),
            'aluno_usp' => false,
            'numero_usp' => null,
            'dados_etapa_2' => null,
            'etapa_concluida' => 0,
            'concluido_em' => null,
            'disciplina_obrigatoria_id' => null,
            'justificativa_disciplina_obrigatoria' => null,
            'disciplina_opcional_1_id' => null,
            'justificativa_disciplina_opcional_1' => null,
            'disciplina_opcional_2_id' => null,
            'justificativa_disciplina_opcional_2' => null,
            'status' => InscricaoStatus::Inscrito,
            'aprovacao_obrigatoria_secretaria' => null,
            'aprovacao_opcional_1_secretaria' => null,
            'aprovacao_opcional_2_secretaria' => null,
            'aprovacao_obrigatoria_professor' => null,
            'aprovacao_opcional_1_professor' => null,
            'aprovacao_opcional_2_professor' => null,
        ];
    }

    public function alunoUspRegular(): static
    {
        return $this->state(fn (): array => [
            'perfil' => PerfilCandidato::AlunoUspRegular,
            'aluno_usp' => true,
        ]);
    }

    public function exAlunoUspRegular(): static
    {
        return $this->state(fn (): array => [
            'perfil' => PerfilCandidato::ExAlunoUspRegular,
            'aluno_usp' => false,
        ]);
    }

    public function publicoExterno(): static
    {
        return $this->state(fn (): array => [
            'perfil' => PerfilCandidato::PublicoExterno,
            'aluno_usp' => false,
        ]);
    }

    public function concluida(): static
    {
        return $this->state(fn (array $attributes): array => [
            'etapa_concluida' => 3,
            'concluido_em' => now(),
            'status' => InscricaoStatus::Inscrito,
        ]);
    }

    public function comTresDisciplinas(?Periodo $periodo = null): static
    {
        return $this->state(function (array $attributes) use ($periodo): array {
            if ($periodo === null && isset($attributes['periodo_id']) && is_int($attributes['periodo_id'])) {
                $periodo = Periodo::query()->find($attributes['periodo_id']);
            }

            $periodo ??= Periodo::factory()->create();

            $departamentos = ['MAC', 'MAE', 'MAC'];
            $disciplinas = [];

            foreach ($departamentos as $departamento) {
                $disciplinas[] = DisciplinaOfertada::factory()->create([
                    'periodo_id' => $periodo->id,
                    'departamento' => $departamento,
                ]);
            }

            return [
                'periodo_id' => $periodo->id,
                'disciplina_obrigatoria_id' => $disciplinas[0]->id,
                'justificativa_disciplina_obrigatoria' => 'Justificativa da disciplina obrigatória.',
                'disciplina_opcional_1_id' => $disciplinas[1]->id,
                'justificativa_disciplina_opcional_1' => 'Justificativa da disciplina opcional 1.',
                'disciplina_opcional_2_id' => $disciplinas[2]->id,
                'justificativa_disciplina_opcional_2' => 'Justificativa da disciplina opcional 2.',
            ];
        });
    }
}
