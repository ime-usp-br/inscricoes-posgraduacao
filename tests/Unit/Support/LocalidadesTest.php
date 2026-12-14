<?php

namespace Tests\Unit\Support;

use App\Support\Localidades;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class LocalidadesTest extends TestCase
{
    #[Test]
    public function lista_de_paises_e_estados_tem_os_valores_esperados(): void
    {
        $paises = Localidades::paises();
        $estados = Localidades::estadosBrasileiros();

        $this->assertContains('Brasil', $paises);
        $this->assertContains('Argentina', $paises);
        $this->assertContains('Estados Unidos', $paises);
        $this->assertCount(count(array_unique($paises)), $paises);

        $this->assertCount(27, $estados);
        $this->assertContains('São Paulo', $estados);
        $this->assertContains('Distrito Federal', $estados);
    }

    #[Test]
    public function identifica_brasil_sem_diferenciar_maiusculas(): void
    {
        $this->assertTrue(Localidades::ehBrasil('Brasil'));
        $this->assertTrue(Localidades::ehBrasil(' brasil '));
        $this->assertFalse(Localidades::ehBrasil('Argentina'));
        $this->assertFalse(Localidades::ehBrasil(null));
    }
}
