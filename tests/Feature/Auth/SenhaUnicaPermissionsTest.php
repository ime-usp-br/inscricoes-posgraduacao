<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SenhaUnicaPermissionsTest extends TestCase
{
    #[Test]
    public function aplicar_permissoes_executa_implementacao_original_da_trait(): void
    {
        config()->set('senhaunica.permission', true);

        $user = new class extends User
        {
            /** @var list<string> */
            public array $permissoesSincronizadas = [];

            public function criarPermissoesPadrao(): void
            {
                // Não precisa criar registros para testar a delegação da trait.
            }

            /** @return list<string> */
            public function listarPermissoesHierarquicas(): array
            {
                return ['permissao-hierarquica'];
            }

            /** @return list<string> */
            public function listarPermissoesApp(): array
            {
                return ['permissao-app'];
            }

            /** @return list<string> */
            public static function listarPermissoesVinculo($vinculos, $codpes = null): array
            {
                return ['permissao-vinculo'];
            }

            public function syncPermissions(...$permissions)
            {
                $this->permissoesSincronizadas = $permissions[0] ?? [];

                return $this;
            }
        };

        $user->aplicarPermissoes((object) [
            'codpes' => 123456,
            'vinculo' => [],
        ]);

        $this->assertSame([
            'permissao-hierarquica',
            'permissao-app',
            'permissao-vinculo',
        ], $user->permissoesSincronizadas);
    }
}
