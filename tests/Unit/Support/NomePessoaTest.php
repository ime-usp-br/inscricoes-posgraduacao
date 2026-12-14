<?php

namespace Tests\Unit\Support;

use App\Support\NomePessoa;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class NomePessoaTest extends TestCase
{
    #[Test]
    public function normaliza_nomes_todos_em_maiusculas_com_particulas(): void
    {
        $this->assertSame('Maria da Silva', NomePessoa::normalizar('MARIA DA SILVA'));
        $this->assertSame('José de Fátima', NomePessoa::normalizar('JOSÉ DE FÁTIMA'));
        $this->assertSame('Maria e Silva', NomePessoa::normalizar('MARIA E SILVA'));
        $this->assertSame('Das Neves', NomePessoa::normalizar('DAS NEVES'));
        $this->assertSame('De Souza', NomePessoa::normalizar('DE SOUZA'));
    }

    #[Test]
    public function normaliza_apostrofos_hifens_e_espacos_extras(): void
    {
        $this->assertSame("José D'Ávila", NomePessoa::normalizar("JOSÉ D'ÁVILA"));
        $this->assertSame('José D’Ávila', NomePessoa::normalizar('JOSÉ D’ÁVILA'));
        $this->assertSame('Ana-Maria de Souza', NomePessoa::normalizar('ANA-MARIA DE SOUZA'));
        $this->assertSame('Maria da Silva', NomePessoa::normalizar('  MARIA   DA   SILVA  '));
        $this->assertSame('O’Connor', NomePessoa::normalizar('O’CONNOR'));
    }

    #[Test]
    public function preserva_nomes_com_capitalizacao_intencional(): void
    {
        $this->assertSame('McDonald', NomePessoa::normalizar('McDonald'));
        $this->assertSame('Maria da Silva', NomePessoa::normalizar('Maria da Silva'));
        $this->assertSame('', NomePessoa::normalizar('   '));
    }

    #[Test]
    public function normalizacao_e_idempotente(): void
    {
        $normalizado = NomePessoa::normalizar('MARIA DA SILVA');

        $this->assertSame($normalizado, NomePessoa::normalizar($normalizado));
    }
}
