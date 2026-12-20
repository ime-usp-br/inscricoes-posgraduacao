<?php

namespace Tests\Feature;

use App\Models\FailedJob;
use App\Models\User;
use App\Services\FilaOperacionalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ObservabilidadeFilaAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'usp_user', 'guard_name' => 'web']);
    }

    #[Test]
    public function admin_ve_card_e_lista_de_jobs_falhados_com_resumo_da_fila(): void
    {
        config(['queue.default' => 'database']);

        $admin = User::factory()->create();
        $admin->assignRole('Admin');

        $uuid = (string) Str::uuid();
        $failedJobId = $this->criarJobFalhado(
            $uuid,
            'App\\Jobs\\EnviarConviteAceiteJob',
            'RuntimeException: Falha ao enviar convite.'."\n".'#0 stack trace',
        );

        DB::table('jobs')->insert([
            'queue' => 'default',
            'payload' => '{}',
            'attempts' => 0,
            'reserved_at' => null,
            'available_at' => now()->timestamp,
            'created_at' => now()->timestamp,
        ]);

        $this->actingAs($admin)
            ->get('/admin')
            ->assertOk()
            ->assertSee('Jobs Falhados')
            ->assertSee('Jobs aguardando processamento: 1.');

        $this->actingAs($admin)
            ->get('/admin/failed-jobs')
            ->assertOk()
            ->assertSee('EnviarConviteAceiteJob')
            ->assertSee($uuid)
            ->assertSee('default');

        $this->actingAs($admin)
            ->get('/admin/failed-jobs/'.$failedJobId)
            ->assertOk()
            ->assertSee('EnviarConviteAceiteJob')
            ->assertSee('RuntimeException: Falha ao enviar convite.')
            ->assertSee('Stack trace')
            ->assertSee('default');
    }

    #[Test]
    public function usuario_sem_role_admin_nao_acessa_jobs_falhados(): void
    {
        $usuario = User::factory()->create();
        $usuario->assignRole('usp_user');

        $admin = User::factory()->create();
        $admin->assignRole('Admin');

        $this->assertFalse($usuario->can('viewAny', FailedJob::class));
        $this->assertTrue($admin->can('viewAny', FailedJob::class));

        $this->actingAs($usuario)
            ->get('/admin/failed-jobs')
            ->assertForbidden();
    }

    #[Test]
    public function servico_reprocessa_job_falhado_e_remove_do_registro(): void
    {
        Queue::fake();

        $uuid = (string) Str::uuid();
        $this->criarJobFalhado($uuid, 'App\\Jobs\\EnviarConviteAceiteJob', 'RuntimeException: falha');

        app(FilaOperacionalService::class)->reprocessar($uuid);

        $this->assertDatabaseMissing('failed_jobs', ['uuid' => $uuid]);
    }

    #[Test]
    public function servico_reprocessa_todos_os_jobs_falhados(): void
    {
        Queue::fake();

        $uuidA = (string) Str::uuid();
        $uuidB = (string) Str::uuid();
        $this->criarJobFalhado($uuidA, 'App\\Jobs\\EnviarConviteAceiteJob', 'RuntimeException: falha A');
        $this->criarJobFalhado($uuidB, 'App\\Jobs\\EnviarLembreteAceiteJob', 'RuntimeException: falha B');

        app(FilaOperacionalService::class)->reprocessarTodos();

        $this->assertDatabaseCount('failed_jobs', 0);
    }

    #[Test]
    public function servico_reprocessar_job_inexistente_gera_erro(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Job falhado não encontrado.');

        app(FilaOperacionalService::class)->reprocessar((string) Str::uuid());
    }

    private function criarJobFalhado(string $uuid, string $displayName, string $exception): int
    {
        $payload = json_encode([
            'uuid' => $uuid,
            'displayName' => $displayName,
            'job' => 'CallQueuedHandler@call',
            'data' => [
                'commandName' => $displayName,
            ],
        ], JSON_THROW_ON_ERROR);

        return DB::table('failed_jobs')->insertGetId([
            'uuid' => $uuid,
            'connection' => 'database',
            'queue' => 'default',
            'payload' => $payload,
            'exception' => $exception,
            'failed_at' => now()->toDateTimeString(),
        ]);
    }
}
