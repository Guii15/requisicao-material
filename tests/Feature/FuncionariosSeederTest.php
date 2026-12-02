<?php

namespace Tests\Feature;

use App\Models\Setor;
use App\Models\User;
use Database\Seeders\FuncionariosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class FuncionariosSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_carrega_os_funcionarios_com_setores_e_papeis(): void
    {
        $this->seed(FuncionariosSeeder::class);

        $this->assertSame(49, User::query()->where('ativo', true)->count());

        $kelber = User::where('login', 'kelber.vilela')->firstOrFail();
        $this->assertTrue($kelber->is_estoque && $kelber->is_lider_estoque && $kelber->aprova_compras);
        $this->assertTrue($kelber->deve_trocar_senha);
        $this->assertTrue(Hash::check('Bin@2026', $kelber->password));

        $this->assertTrue(User::where('login', 'guilherme.santana')->firstOrFail()->is_admin);
        $this->assertTrue(User::where('login', 'cesar.marcelino')->firstOrFail()->is_admin);
        $this->assertTrue(User::where('login', 'meire.vale')->firstOrFail()->is_responsavel_baixa);
        $this->assertTrue(User::where('login', 'isabelly.santos')->firstOrFail()->faz_transferencia);
        $this->assertTrue(User::where('login', 'paloma.nascimento')->firstOrFail()->faz_transferencia);
        $this->assertTrue(User::where('login', 'camila.martins')->firstOrFail()->faz_transferencia);

        $showroom = Setor::where('nome', 'SHOWROOM')->firstOrFail();
        $aprovadores = $showroom->aprovadores()->pluck('login')->sort()->values()->all();
        $this->assertContains('ana.oliveira', $aprovadores);
        $this->assertContains('nicole.assis', $aprovadores);
        $this->assertContains('miguel.araujo', $aprovadores);
    }

    public function test_rodar_de_novo_nao_duplica_nem_troca_senha(): void
    {
        $this->seed(FuncionariosSeeder::class);
        $kelber = User::where('login', 'kelber.vilela')->firstOrFail();
        $kelber->forceFill(['password' => 'OutraSenha#1', 'deve_trocar_senha' => false])->save();

        $this->seed(FuncionariosSeeder::class);

        $this->assertSame(49, User::query()->count());
        $this->assertTrue(Hash::check('OutraSenha#1', $kelber->fresh()->password));
    }

    public function test_rodar_de_novo_nao_tira_admin_de_ninguem(): void
    {
        $this->seed(FuncionariosSeeder::class);
        $hayla = User::where('login', 'hayla.souza')->firstOrFail();
        $hayla->forceFill(['is_admin' => true])->save();

        $this->seed(FuncionariosSeeder::class);

        $this->assertTrue($hayla->fresh()->is_admin);
        $this->assertTrue(User::where('login', 'cesar.marcelino')->firstOrFail()->is_admin);
        $this->assertTrue(User::where('login', 'guilherme.santana')->firstOrFail()->is_admin);
    }

    public function test_bruno_e_leticia_sao_do_rma_e_os_motoristas_nao_separam(): void
    {
        $this->seed(FuncionariosSeeder::class);

        $rma = Setor::where('nome', 'RMA')->firstOrFail();
        $this->assertTrue($rma->ativo);
        $this->assertSame(['bruno.silva', 'leticia.goncalves'], $rma->usuarios()->orderBy('login')->pluck('login')->all());
        $this->assertFalse(User::where('login', 'bruno.silva')->firstOrFail()->is_estoque);

        foreach (['israel.oliveira', 'washington.oliveira', 'wesley.santos', 'yuri.alves'] as $motorista) {
            $this->assertFalse(User::where('login', $motorista)->firstOrFail()->is_estoque, $motorista);
        }
    }

    public function test_a_migracao_de_02_12_arruma_um_banco_que_ja_estava_no_ar(): void
    {
        $this->seed(FuncionariosSeeder::class);
        $estoque = Setor::where('nome', 'ESTOQUE')->firstOrFail();
        Setor::where('nome', 'RMA')->firstOrFail()->usuarios()->update(['setor_id' => $estoque->id, 'is_estoque' => true]);
        Setor::where('nome', 'RMA')->delete();
        User::whereIn('login', ['israel.oliveira', 'yuri.alves'])->update(['is_estoque' => true]);

        (require database_path('migrations/2026_12_02_100000_cria_setor_rma_e_ajusta_motoristas.php'))->up();

        $rma = Setor::where('nome', 'RMA')->firstOrFail();
        $bruno = User::where('login', 'bruno.silva')->firstOrFail();
        $this->assertSame($rma->id, $bruno->setor_id);
        $this->assertFalse($bruno->is_estoque);
        $this->assertFalse(User::where('login', 'israel.oliveira')->firstOrFail()->is_estoque);
        $this->assertFalse(User::where('login', 'yuri.alves')->firstOrFail()->is_estoque);
        $this->assertTrue(User::where('login', 'kelber.vilela')->firstOrFail()->is_estoque);
    }
}
