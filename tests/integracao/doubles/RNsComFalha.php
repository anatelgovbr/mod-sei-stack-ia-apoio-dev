<?php

/**
 * Test doubles das RNs do Peticionamento: cada um faz o trabalho real da etapa e falha no ponto pedido, dentro da
 * transação real. O módulo não muda: a falha entra pela herança, no método que a InfraRN chama.
 */
trait FalhaForcada
{
    /** @var list<string> */
    private array $arrPontosDaFalha = [];

    /**
     * @param list<string> $arrPontosDaFalha pontos em que a RN falha
     */
    public function __construct(array $arrPontosDaFalha = [])
    {
        parent::__construct();
        $this->arrPontosDaFalha = $arrPontosDaFalha;
    }

    private function falharNoPonto(string $strPonto): void
    {
        if (in_array($strPonto, $this->arrPontosDaFalha, true)) {
            throw new InfraException('Falha forcada em ' . $strPonto);
        }
    }
}

final class MdPetVinculoUsuExtRNComFalha extends MdPetVinculoUsuExtRN
{
    use FalhaForcada;

    protected function incluirDocumentosGeracaoProcedimentoVinculoControlado($dadosCadastro)
    {
        $this->falharNoPonto('etapa 2 inicio');
        $arrRetorno = parent::incluirDocumentosGeracaoProcedimentoVinculoControlado($dadosCadastro);
        $this->falharNoPonto('etapa 2 fim');
        return $arrRetorno;
    }

    protected function finalizarGeracaoProcedimentoVinculoControlado($dadosCadastro)
    {
        $this->falharNoPonto('etapa 3 inicio');
        $arrRetorno = parent::finalizarGeracaoProcedimentoVinculoControlado($dadosCadastro);
        $this->falharNoPonto('etapa 3 fim');
        return $arrRetorno;
    }

    protected function realizarRollbackGeracaoProcedimentoVinculoControlado($dadosCadastro)
    {
        parent::realizarRollbackGeracaoProcedimentoVinculoControlado($dadosCadastro);
        $this->falharNoPonto('desfazimento fim');
    }

    protected function incluirDocumentosGeracaoProcedimentoAlteracaoResponsavelLegalControlado($dadosCadastro)
    {
        $this->falharNoPonto('etapa 2 inicio');
        $arrRetorno = parent::incluirDocumentosGeracaoProcedimentoAlteracaoResponsavelLegalControlado($dadosCadastro);
        $this->falharNoPonto('etapa 2 fim');
        return $arrRetorno;
    }

    protected function finalizarGeracaoProcedimentoAlteracaoResponsavelLegalControlado($dadosCadastro)
    {
        $this->falharNoPonto('etapa 3 inicio');
        $arrRetorno = parent::finalizarGeracaoProcedimentoAlteracaoResponsavelLegalControlado($dadosCadastro);
        $this->falharNoPonto('etapa 3 fim');
        return $arrRetorno;
    }

    protected function realizarRollbackGeracaoProcedimentoAlteracaoResponsavelLegalControlado($dadosCadastro)
    {
        parent::realizarRollbackGeracaoProcedimentoAlteracaoResponsavelLegalControlado($dadosCadastro);
        $this->falharNoPonto('desfazimento fim');
    }
}

final class MdPetProcessoRNComFalha extends MdPetProcessoRN
{
    use FalhaForcada;

    protected function incluirDocumentosNoProcedimentoControlado($arrParametrosDocumentos)
    {
        $this->falharNoPonto('etapa 2 inicio');
        parent::incluirDocumentosNoProcedimentoControlado($arrParametrosDocumentos);
        $this->falharNoPonto('etapa 2 fim');
    }

    protected function reverterProcedimentoPeticionamentoControlado($dblIdProcedimento)
    {
        $bolRetorno = parent::reverterProcedimentoPeticionamentoControlado($dblIdProcedimento);
        $this->falharNoPonto('desfazimento fim');
        return $bolRetorno;
    }
}

final class MdPetIntercorrenteProcessoRNComFalha extends MdPetIntercorrenteProcessoRN
{
    use FalhaForcada;

    protected function incluirDocumentosCadastroIntercorrenteControlado($dadosCadastro)
    {
        $this->falharNoPonto('etapa 2 inicio');
        $arrRetorno = parent::incluirDocumentosCadastroIntercorrenteControlado($dadosCadastro);
        $this->falharNoPonto('etapa 2 fim');
        return $arrRetorno;
    }

    protected function finalizarCadastroIntercorrenteControlado($dadosCadastro)
    {
        $this->falharNoPonto('etapa 3 inicio');
        $arrRetorno = parent::finalizarCadastroIntercorrenteControlado($dadosCadastro);
        $this->falharNoPonto('etapa 3 fim');
        return $arrRetorno;
    }

    protected function realizarRollbackCadastroIntercorrenteControlado($dadosCadastro)
    {
        parent::realizarRollbackCadastroIntercorrenteControlado($dadosCadastro);
        $this->falharNoPonto('desfazimento fim');
    }
}

final class MdPetVinUsuExtProcRNComFalha extends MdPetVinUsuExtProcRN
{
    use FalhaForcada;

    protected function gravarProcedimentoVinculoProcuracaoControlado($dados)
    {
        $this->falharNoPonto('gravacao inicio');
        $arrRetorno = parent::gravarProcedimentoVinculoProcuracaoControlado($dados);
        $this->falharNoPonto('gravacao fim');
        return $arrRetorno;
    }

    protected function gravarProcedimentoVinculoProcuracaoMotivoControlado(array $dados): array
    {
        $this->falharNoPonto('gravacao inicio');
        $arrRetorno = parent::gravarProcedimentoVinculoProcuracaoMotivoControlado($dados);
        $this->falharNoPonto('gravacao fim');
        return $arrRetorno;
    }
}

/**
 * Agendamento de consulta de CNPJ com a Receita Federal trocada pelo retorno do cenario. A suspensao, o documento, o
 * andamento e os e-mails sao os reais, e a falha entra no fim da transacao da suspensao, depois do documento gerado.
 */
final class MdPetAgendamentoAutomaticoRNComFalha extends MdPetAgendamentoAutomaticoRN
{
    use FalhaForcada;

    /** @var array<string, mixed> retorno da consulta, no formato da MdPetIntegracaoRN */
    public array $arrRetornoReceita = [];

    protected function consultarReceitaCnpj(MdPetIntegracaoRN $objMdPetIntegracaoRN, string $cnpj): array
    {
        return $this->arrRetornoReceita;
    }

    protected function consultarReceitaCpf(MdPetIntegracaoRN $objMdPetIntegracaoRN, string $cpf): array
    {
        return $this->arrRetornoReceita;
    }

    protected function suspenderVinculosCpfControlado(array $arrParametros): array
    {
        $arrRetorno = parent::suspenderVinculosCpfControlado($arrParametros);
        $this->falharNoPonto('suspensao fim');
        return $arrRetorno;
    }

    protected function suspenderVinculosCnpjControlado(array $arrParametros): array
    {
        $arrRetorno = parent::suspenderVinculosCnpjControlado($arrParametros);
        $this->falharNoPonto('suspensao fim');
        return $arrRetorno;
    }
}
