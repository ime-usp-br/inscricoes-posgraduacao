<?php

namespace App\Console\Commands;

use App\Enums\AceiteInscricaoStatus;
use App\Models\AceiteInscricao;
use App\Services\AceiteInscricaoService;
use Illuminate\Console\Command;

class ExpirarAceitesCommand extends Command
{
    protected $signature = 'aceites:expirar {--dry-run : Apenas exibe quantos convites expirariam}';

    protected $description = 'Marca como expirados os convites de aceite cujo prazo venceu sem resposta.';

    public function handle(AceiteInscricaoService $service): int
    {
        if ($this->option('dry-run')) {
            $quantidade = AceiteInscricao::query()
                ->where('status', AceiteInscricaoStatus::Pendente->value)
                ->whereNotNull('prazo_aceite_em')
                ->where('prazo_aceite_em', '<', now())
                ->count();

            $this->info("Convites que expirariam: {$quantidade}");

            return self::SUCCESS;
        }

        $quantidade = $service->expirarVencidos();

        $this->info("Convites marcados como expirados: {$quantidade}");

        return self::SUCCESS;
    }
}
