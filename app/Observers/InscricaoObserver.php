<?php

namespace App\Observers;

use App\Enums\InscricaoStatus;
use App\Models\Inscricao;
use App\Services\NotificacaoCandidatoService;

class InscricaoObserver
{
    public function __construct(
        private readonly NotificacaoCandidatoService $notificacoes,
    ) {}

    public function updated(Inscricao $inscricao): void
    {
        if (! $inscricao->wasChanged('status')) {
            return;
        }

        if (! in_array($inscricao->status, [
            InscricaoStatus::AprovadoSecretaria,
            InscricaoStatus::ReprovadoSecretaria,
            InscricaoStatus::AprovadoProfessor,
            InscricaoStatus::ReprovadoProfessor,
        ], true)) {
            return;
        }

        $this->notificacoes->analiseAtualizada($inscricao);
    }
}
