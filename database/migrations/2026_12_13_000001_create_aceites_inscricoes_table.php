<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aceites_inscricoes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inscricao_id')->unique()->constrained('inscricaos')->cascadeOnDelete();
            $table->foreignId('periodo_id')->nullable()->constrained('periodos')->cascadeOnDelete();
            $table->string('status', 20)->default('pendente');
            $table->timestamp('prazo_aceite_em')->nullable();

            $table->string('notificacao_status', 20)->default('nao_enviada');
            $table->timestamp('notificacao_agendada_em')->nullable();
            $table->timestamp('notificacao_enviada_em')->nullable();
            $table->timestamp('notificacao_falhou_em')->nullable();
            $table->text('notificacao_erro')->nullable();
            $table->unsignedSmallInteger('notificacao_tentativas')->default(0);

            $table->string('lembrete_status', 20)->default('nao_enviada');
            $table->timestamp('lembrete_agendado_em')->nullable();
            $table->timestamp('lembrete_enviado_em')->nullable();
            $table->timestamp('lembrete_falhou_em')->nullable();
            $table->text('lembrete_erro')->nullable();
            $table->unsignedSmallInteger('lembrete_tentativas')->default(0);

            $table->timestamp('respondido_em')->nullable();
            $table->string('ip_origem', 45)->nullable();
            $table->string('user_agent', 255)->nullable();

            $table->timestamp('cancelado_em')->nullable();
            $table->text('motivo_cancelamento')->nullable();
            $table->timestamps();

            $table->index(['periodo_id', 'status']);
            $table->index('notificacao_status');
            $table->index('prazo_aceite_em');
            $table->index('respondido_em');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aceites_inscricoes');
    }
};
