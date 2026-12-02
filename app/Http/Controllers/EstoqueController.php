<?php

namespace App\Http\Controllers;

use App\Enums\TipoRequisicao;
use App\Models\Requisicao;
use App\Models\RequisicaoItem;
use App\Services\FilaDeBaixa;
use App\Services\FilaDeCompras;
use App\Services\FilaDeDevolucao;
use App\Services\FilaDeLiberacao;
use App\Services\FilaDeSeparacao;
use App\Services\RequisicaoWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Telas do setor Estoque: uma fila por etapa (separação, liberação, devolução,
 * baixa). Cada índice segue o mesmo formato de aprovacoes/index — lista + link pro detalhe,
 * onde ficam os botões de ação de verdade (a Policy é quem decide, aqui é só a lista).
 */
class EstoqueController extends Controller
{
    /**
     * Monta a query padrão de uma fila: primeiro item, contagem de itens, solicitante e setor.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<Requisicao>  $query
     */
    private function paginar($query, int $porPagina = 50)
    {
        return $query
            ->select('requisicoes.*')
            ->addSelect(['primeiro_item' => RequisicaoItem::query()
                ->select('descricao')
                ->whereColumn('requisicao_id', 'requisicoes.id')
                ->orderBy('id')
                ->limit(1)])
            ->withCount('itens')
            ->with(['solicitante', 'setor'])
            ->orderBy('id')
            ->paginate($porPagina);
    }

    public function separacao(Request $request, FilaDeSeparacao $fila): View
    {
        Gate::authorize('acessar-separacao');

        return view('estoque.separacao', ['requisicoes' => $this->paginar($fila->para($request->user()))]);
    }

    public function separar(Request $request, Requisicao $requisicao, RequisicaoWorkflow $workflow): RedirectResponse
    {
        // O Teste é separado e entregue na mesma tela; separar sozinho deixaria a requisição parada na retirada.
        abort_if($requisicao->tipo === TipoRequisicao::TESTE, 422, 'O Teste é separado e entregue na mesma tela.');

        $itens = collect($request->input('itens', []))
            ->filter(fn (mixed $valor, mixed $id) => is_numeric($id))
            ->all();

        $workflow->separar($requisicao, $request->user(), $itens, $this->texto($request, 'senha'), $this->texto($request, 'retirado_por_nome'));

        return $this->depoisDeAssinar($request, $requisicao, 'separacao.index')->with('sucesso', "Requisição {$requisicao->numero} separada.");
    }

    public function separarEntregar(Request $request, Requisicao $requisicao, RequisicaoWorkflow $workflow): RedirectResponse
    {
        $itens = collect($request->input('itens', []))
            ->filter(fn (mixed $valor, mixed $id) => is_numeric($id))
            ->all();

        $workflow->separarEntregar(
            $requisicao,
            $request->user(),
            $itens,
            $this->texto($request, 'retirado_por_nome') ?? '',
        );

        return $this->depoisDeAssinar($request, $requisicao, 'separacao.index')->with('sucesso', "Requisição {$requisicao->numero} separada e entregue.");
    }

    public function liberacao(Request $request, FilaDeLiberacao $fila): View
    {
        Gate::authorize('acessar-liberacao');

        return view('estoque.liberacao', ['requisicoes' => $this->paginar($fila->para($request->user()))]);
    }

    public function liberar(Request $request, Requisicao $requisicao, RequisicaoWorkflow $workflow): RedirectResponse
    {
        $workflow->liberar($requisicao, $request->user(), $this->texto($request, 'senha'));

        return $this->depoisDeAssinar($request, $requisicao, 'liberacao.index')->with('sucesso', "Requisição {$requisicao->numero} liberada.");
    }

    public function reprovarEstoque(Request $request, Requisicao $requisicao, RequisicaoWorkflow $workflow): RedirectResponse
    {
        $workflow->reprovarEstoque($requisicao, $request->user(), $this->texto($request, 'motivo'), $this->texto($request, 'senha'));

        return $this->depoisDeAssinar($request, $requisicao, 'separacao.index')->with('sucesso', "Requisição {$requisicao->numero} não aceita. Quem pediu vai ver o motivo.");
    }

    public function devolucao(Request $request, FilaDeDevolucao $fila): View
    {
        Gate::authorize('acessar-devolucao');

        return view('estoque.devolucao', ['requisicoes' => $this->paginar($fila->para($request->user()))]);
    }

    public function devolver(Request $request, Requisicao $requisicao, RequisicaoWorkflow $workflow): RedirectResponse
    {
        $itens = collect($request->input('itens', []))
            ->filter(fn (mixed $valor, mixed $id) => is_numeric($id))
            ->all();

        $workflow->devolver(
            $requisicao,
            $request->user(),
            $itens,
            $this->texto($request, 'devolvido_por_nome') ?? '',
        );

        return $this->depoisDeAssinar($request, $requisicao, 'devolucao.index')->with('sucesso', "Devolução da requisição {$requisicao->numero} conferida.");
    }

    public function compras(Request $request, FilaDeCompras $fila): View
    {
        Gate::authorize('acessar-compras');

        return view('estoque.compras', ['requisicoes' => $this->paginar($fila->para($request->user()))]);
    }

    public function decidirCompra(Request $request, Requisicao $requisicao, RequisicaoWorkflow $workflow): RedirectResponse
    {
        $aprova = $request->input('decisao') === 'aprovar';

        $workflow->decidirCompra(
            $requisicao, $request->user(), $aprova, $this->texto($request, 'observacao'),
            $aprova ? $this->texto($request, 'forma_pagamento') : null,
            $aprova ? $this->texto($request, 'parcelas') : null,
            $aprova ? $this->recusasDoFormulario($request) : [],
            $aprova ? $request->file('comprovante') : null,
        );

        return $this->depoisDeAssinar($request, $requisicao, 'compras.index')->with('sucesso', $aprova
            ? "Compra da requisição {$requisicao->numero} aprovada."
            : "Compra da requisição {$requisicao->numero} reprovada.");
    }

    public function baixa(Request $request, FilaDeBaixa $fila): View
    {
        Gate::authorize('acessar-baixa');

        return view('estoque.baixa', ['requisicoes' => $this->paginar($fila->para($request->user()))]);
    }

    public function darBaixa(Request $request, Requisicao $requisicao, RequisicaoWorkflow $workflow): RedirectResponse
    {
        $workflow->darBaixa(
            $requisicao,
            $request->user(),
            $this->texto($request, 'observacao'),
            $this->texto($request, 'senha'),
        );

        return $this->depoisDeAssinar($request, $requisicao, 'baixa.index')->with('sucesso', "Baixa da requisição {$requisicao->numero} registrada.");
    }
}
