<?php

namespace App\Enums;

/**
 * Status da requisição e tabela de transições.
 *
 * Este enum é a única fonte da verdade sobre QUAIS transições existem.
 * QUEM pode executar cada uma fica na RequisicaoPolicy; QUANDO/COMO, no RequisicaoWorkflow.
 */
enum StatusRequisicao: string
{
    case AGUARDANDO_APROVACAO = 'AGUARDANDO_APROVACAO';
    case APROVADA = 'APROVADA';
    case REPROVADA = 'REPROVADA';
    case CANCELADA = 'CANCELADA';
    case EM_SEPARACAO = 'EM_SEPARACAO';
    case AGUARDANDO_LIBERACAO_ESTOQUE = 'AGUARDANDO_LIBERACAO_ESTOQUE';
    case LIBERADA = 'LIBERADA';
    case REPROVADA_ESTOQUE = 'REPROVADA_ESTOQUE';
    case PRONTA_PARA_RETIRADA = 'PRONTA_PARA_RETIRADA';
    case ENTREGUE = 'ENTREGUE';
    case EM_POSSE = 'EM_POSSE';
    case DEVOLVIDA = 'DEVOLVIDA';
    case DEVOLUCAO_COM_PENDENCIA = 'DEVOLUCAO_COM_PENDENCIA';
    case AGUARDANDO_BAIXA = 'AGUARDANDO_BAIXA';
    case BAIXADA = 'BAIXADA';
    case AGUARDANDO_COMPRA = 'AGUARDANDO_COMPRA';
    case COMPRA_APROVADA = 'COMPRA_APROVADA';
    case COMPRA_REPROVADA = 'COMPRA_REPROVADA';
    case AGUARDANDO_TRANSFERENCIA = 'AGUARDANDO_TRANSFERENCIA';
    case AGUARDANDO_ENVIO = 'AGUARDANDO_ENVIO';
    case AGUARDANDO_RECEBIMENTO = 'AGUARDANDO_RECEBIMENTO';
    case TRANSFERENCIA_RECEBIDA = 'TRANSFERENCIA_RECEBIDA';

    /**
     * Nome do status. Com o tipo, ajusta o texto onde o mesmo status quer dizer outra coisa
     * (na transferência, quem recusa o recebimento é quem pediu, não o estoque).
     */
    public function rotulo(?TipoRequisicao $tipo = null): string
    {
        if ($this === self::REPROVADA_ESTOQUE && $tipo === TipoRequisicao::TRANSFERENCIA_FILIAL) {
            return 'Recebimento recusado';
        }

        return match ($this) {
            self::AGUARDANDO_APROVACAO => 'Aguardando aprovação',
            self::APROVADA => 'Aprovada',
            self::REPROVADA => 'Reprovada',
            self::CANCELADA => 'Cancelada',
            self::EM_SEPARACAO => 'Em separação',
            self::AGUARDANDO_LIBERACAO_ESTOQUE => 'Aguardando liberação do estoque',
            self::LIBERADA => 'Liberada',
            self::REPROVADA_ESTOQUE => 'Não aceita pelo setor',
            self::PRONTA_PARA_RETIRADA => 'Pronta para retirada',
            self::ENTREGUE => 'Entregue',
            self::EM_POSSE => 'Em posse',
            self::DEVOLVIDA => 'Devolvida',
            self::DEVOLUCAO_COM_PENDENCIA => 'Devolução com pendência',
            self::AGUARDANDO_BAIXA => 'Aguardando baixa',
            self::BAIXADA => 'Baixada',
            self::AGUARDANDO_COMPRA => 'Aguardando compra',
            self::COMPRA_APROVADA => 'Compra aprovada',
            self::COMPRA_REPROVADA => 'Compra reprovada',
            self::AGUARDANDO_TRANSFERENCIA => 'Aguardando transferência',
            self::AGUARDANDO_ENVIO => 'Aguardando envio',
            self::AGUARDANDO_RECEBIMENTO => 'Aguardando recebimento',
            self::TRANSFERENCIA_RECEBIDA => 'Recebida na filial',
        };
    }

    /**
     * Agrupamento usado no selo de status: ícone e cor só onde há significado.
     */
    public function grupo(): string
    {
        return match ($this) {
            self::AGUARDANDO_APROVACAO, self::AGUARDANDO_LIBERACAO_ESTOQUE, self::AGUARDANDO_BAIXA, self::AGUARDANDO_COMPRA,
            self::AGUARDANDO_TRANSFERENCIA, self::AGUARDANDO_ENVIO, self::AGUARDANDO_RECEBIMENTO => 'aguardando',
            self::DEVOLVIDA, self::BAIXADA, self::COMPRA_APROVADA, self::TRANSFERENCIA_RECEBIDA => 'concluida',
            self::REPROVADA, self::REPROVADA_ESTOQUE, self::CANCELADA, self::COMPRA_REPROVADA => 'encerrada',
            self::DEVOLUCAO_COM_PENDENCIA => 'alerta',
            default => 'andamento',
        };
    }

    /**
     * @return list<self>
     */
    public function destinos(TipoRequisicao $tipo): array
    {
        $teste = $tipo === TipoRequisicao::TESTE;
        $transferencia = $tipo === TipoRequisicao::TRANSFERENCIA_FILIAL;

        return match ($this) {
            self::AGUARDANDO_APROVACAO => [self::APROVADA, self::REPROVADA, self::CANCELADA],
            // Uso e Consumo: aprovado pelo setor vai para a liberação do líder do estoque antes da separação;
            // aprovado por líder do estoque (liberação dispensada) vai direto para a separação.
            self::APROVADA => match ($tipo) {
                TipoRequisicao::COMPRA_FUNCIONARIO => [self::AGUARDANDO_COMPRA, self::CANCELADA],
                TipoRequisicao::TRANSFERENCIA_FILIAL => [self::AGUARDANDO_TRANSFERENCIA, self::CANCELADA],
                // Pedido para outro setor nasce aprovado e o setor pode não aceitar (02/12/2026).
                TipoRequisicao::USO_CONSUMO => [self::AGUARDANDO_LIBERACAO_ESTOQUE, self::EM_SEPARACAO, self::REPROVADA_ESTOQUE, self::CANCELADA],
                default => [self::EM_SEPARACAO, self::REPROVADA_ESTOQUE, self::CANCELADA],
            },
            self::AGUARDANDO_COMPRA => [self::COMPRA_APROVADA, self::COMPRA_REPROVADA, self::CANCELADA],
            // Transferência de filial: a responsável transfere no WinThor, o estoque envia (foto da saída)
            // e quem pediu confirma o recebimento (foto da chegada).
            // O estoque pode enviar antes de a transferência ser marcada no WinThor (18/11/2026): o envio
            // não muda o status (continua faltando a transferência) e, marcada depois, vai direto ao recebimento.
            self::AGUARDANDO_TRANSFERENCIA => $transferencia ? [self::AGUARDANDO_ENVIO, self::AGUARDANDO_TRANSFERENCIA, self::AGUARDANDO_RECEBIMENTO, self::CANCELADA] : [],
            self::AGUARDANDO_ENVIO => $transferencia ? [self::AGUARDANDO_RECEBIMENTO, self::CANCELADA] : [],
            self::AGUARDANDO_RECEBIMENTO => $transferencia ? [self::TRANSFERENCIA_RECEBIDA, self::REPROVADA_ESTOQUE] : [],
            self::EM_SEPARACAO => [$teste ? self::PRONTA_PARA_RETIRADA : self::AGUARDANDO_BAIXA, self::CANCELADA],
            self::AGUARDANDO_LIBERACAO_ESTOQUE => $teste ? [] : [self::LIBERADA, self::REPROVADA_ESTOQUE, self::CANCELADA],
            // Liberado pelo líder do estoque: espera a separação. Depois de separado vai direto para a baixa.
            self::LIBERADA => $teste ? [] : [self::EM_SEPARACAO, self::CANCELADA],
            self::PRONTA_PARA_RETIRADA => $teste ? [self::ENTREGUE, self::CANCELADA] : [],
            self::ENTREGUE => $teste ? [self::EM_POSSE] : [],
            self::EM_POSSE => $teste ? [self::DEVOLVIDA, self::DEVOLUCAO_COM_PENDENCIA] : [],
            self::AGUARDANDO_BAIXA => $teste ? [] : [self::BAIXADA],
            default => [],
        };
    }

    public function podeIrPara(self $para, TipoRequisicao $tipo): bool
    {
        return in_array($para, $this->destinos($tipo), true);
    }

    /**
     * Status de passagem: ficam gravados no histórico, mas a requisição segue na hora para o próximo.
     */
    public function proximoAutomatico(TipoRequisicao $tipo): ?self
    {
        return match ($this) {
            self::EM_SEPARACAO, self::ENTREGUE => $this->destinos($tipo)[0] ?? null,
            // Compra de funcionário não passa pelo estoque: depois do aprovador vai direto para a Erica.
            // Transferência de filial também: aprovada, vai direto para quem faz a transferência.
            self::APROVADA => match ($tipo) {
                TipoRequisicao::COMPRA_FUNCIONARIO => self::AGUARDANDO_COMPRA,
                TipoRequisicao::TRANSFERENCIA_FILIAL => self::AGUARDANDO_TRANSFERENCIA,
                default => null,
            },
            default => null,
        };
    }

    public function isFinal(): bool
    {
        return in_array($this, [
            self::REPROVADA,
            self::CANCELADA,
            self::REPROVADA_ESTOQUE,
            self::DEVOLVIDA,
            self::DEVOLUCAO_COM_PENDENCIA,
            self::BAIXADA,
            self::COMPRA_APROVADA,
            self::COMPRA_REPROVADA,
            self::TRANSFERENCIA_RECEBIDA,
        ], true);
    }

    /**
     * Esperando a separação: aprovada (Teste, ou Uso e Consumo aprovado por líder do estoque)
     * ou liberada pelo líder do estoque (Uso e Consumo).
     *
     * @return list<self>
     */
    public static function prontosParaSeparar(): array
    {
        return [self::APROVADA, self::LIBERADA];
    }

    public function visivelParaEstoque(): bool
    {
        return ! in_array($this, self::ocultosDoEstoque(), true);
    }

    /**
     * Status que o estoque nunca vê: o que não foi aprovado e as compras de funcionário.
     *
     * @return list<self>
     */
    public static function ocultosDoEstoque(): array
    {
        return [self::AGUARDANDO_APROVACAO, self::REPROVADA, self::CANCELADA, self::AGUARDANDO_COMPRA, self::COMPRA_APROVADA, self::COMPRA_REPROVADA];
    }
}
