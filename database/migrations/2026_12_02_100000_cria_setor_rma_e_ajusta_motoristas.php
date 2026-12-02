<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Ajustes de cadastro de 02/12/2026, para o servidor não precisar de mexida à mão:
 * - Bruno e Letícia são do RMA: o RMA vira setor próprio (recebe pedidos em "Pedido para o setor")
 *   e eles deixam de separar pedidos do Estoque.
 * - Israel, Washington, Wesley e Yuri são motoristas: não separam pedidos do Estoque.
 * Quem não existir no banco é ignorado.
 */
return new class extends Migration
{
    private const RMA = ['bruno.silva', 'leticia.goncalves'];

    private const MOTORISTAS = ['israel.oliveira', 'washington.oliveira', 'wesley.santos', 'yuri.alves'];

    public function up(): void
    {
        $agora = now();

        DB::table('users')->whereIn('login', self::MOTORISTAS)->update([
            'is_estoque' => false,
            'is_lider_estoque' => false,
            'updated_at' => $agora,
        ]);

        // Banco novo (sem o Bruno e a Letícia ainda): o FuncionariosSeeder cria o RMA.
        if (! DB::table('users')->whereIn('login', self::RMA)->exists()) {
            return;
        }

        $rma = DB::table('setores')->where('nome', 'RMA')->value('id');
        if ($rma === null) {
            $rma = DB::table('setores')->insertGetId(['nome' => 'RMA', 'ativo' => true, 'created_at' => $agora, 'updated_at' => $agora]);
        } else {
            DB::table('setores')->where('id', $rma)->update(['ativo' => true, 'updated_at' => $agora]);
        }

        DB::table('users')->whereIn('login', self::RMA)->update([
            'setor_id' => $rma,
            'is_estoque' => false,
            'is_lider_estoque' => false,
            'updated_at' => $agora,
        ]);
    }

    public function down(): void
    {
        $estoque = DB::table('setores')->where('nome', 'ESTOQUE')->value('id');
        if ($estoque !== null) {
            DB::table('users')->whereIn('login', self::RMA)->update(['setor_id' => $estoque, 'is_estoque' => true]);
        }
        DB::table('users')->whereIn('login', self::MOTORISTAS)->update(['is_estoque' => true]);
    }
};
