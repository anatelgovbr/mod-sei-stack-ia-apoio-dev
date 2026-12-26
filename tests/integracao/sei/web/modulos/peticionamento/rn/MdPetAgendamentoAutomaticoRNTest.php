<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Agendamento de consulta de CPF e CNPJ na Receita Federal com banco real: a
 * Receita é trocada pelo retorno do cenário, e a suspensão, o documento, o andamento e os e-mails são os reais.
 */
#[CoversClass(MdPetAgendamentoAutomaticoRN::class)]
final class MdPetAgendamentoAutomaticoRNTest extends BaseIntegracaoTest
{
    private const PARAMETRO_SERIE_SUSPENSAO_AUTOMATICA = 'MODULO_PETICIONAMENTO_ID_SERIE_VINC_SUSPENSAO_AUTOMATICA';

    /**
     * Situação cadastral de suspensão: o responsável legal fica suspenso e contado no resultado, o documento é o da
     * suspensão automática, o CNPJ vai para o fim da fila e só a notificação ao responsável legal sai depois do commit.
     *
     * @param array{sufixo: int} $preparar
     * @param array{situacao: string, responsaveisSuspensos: int, procuracoesSuspensas: int, estados: string, sobras: string, emails: list<string>} $resultadoEsperado
     */
    #[DataProvider('suspensoes')]
    public function testSituacaoDeSuspensaoSuspendeComDocumentoAutomaticoEAvisa(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $arrVinculo = $this->vincularEmpresa($preparar['sufixo']);
        $strCnpj = $this->obterCnpjDoContato($arrVinculo['contato']);
        $strDataAntes = $this->obterDataDaUltimaConsulta($arrVinculo['vinculo']);
        $objRN = new MdPetAgendamentoAutomaticoRNComFalha();
        $objRN->arrRetornoReceita = self::retornoDaReceita($strCnpj, '08');
        $this->fotografar();

        // Act
        $arrResultado = $this->processar($objRN, $strCnpj);
        (new ReflectionMethod(MdPetAgendamentoAutomaticoRN::class, 'registrarResultadoConsultaCnpj'))->invoke($objRN, $arrResultado, InfraUtil::verificarTempoProcessamento(), 1);
        $this->garantirConexao();

        // Assert
        self::assertSame($resultadoEsperado['situacao'], $arrResultado[0]['situacao']);
        self::assertSame([], $arrResultado[0]['erros']);
        self::assertCount(1, $arrResultado[0]['documentos']);
        self::assertSame($resultadoEsperado['responsaveisSuspensos'], $arrResultado[0]['responsaveisSuspensos']);
        self::assertSame($resultadoEsperado['procuracoesSuspensas'], $arrResultado[0]['procuracoesSuspensas']);
        self::assertSame($resultadoEsperado['estados'], $this->listarEstados($arrVinculo['vinculo']));
        self::assertSame($this->obterSerieDoParametro(), $this->obterSerieDoUltimoDocumento($arrVinculo['processo']));
        self::assertNotSame($strDataAntes, $this->obterDataDaUltimaConsulta($arrVinculo['vinculo']));
        self::assertSame($resultadoEsperado['sobras'], $this->listarSobras());
        self::assertSame($resultadoEsperado['emails'], $this->listarEmailsNovos());
    }

    /** @return iterable<string, array{preparar: array{sufixo: int}, resultadoEsperado: array<string, mixed>}> */
    public static function suspensoes(): iterable
    {
        yield 'CNPJ baixado' => [
            'preparar' => ['sufixo' => 501],
            'resultadoEsperado' => [
                'situacao' => 'suspenso',
                'responsaveisSuspensos' => 1,
                'procuracoesSuspensas' => 0,
                'estados' => 'S',
                'sobras' => 'atividade+2 atributo_andamento+3 documento+1 documento_conteudo+1 protocolo+1 protocolo_idx+1 rel_protocolo_protocolo+1 secao_documento+2 versao_secao_documento+2',
                'emails' => ['SEI - Suspensão de Vinculação a Pessoa Jurídica no Processo nº <processo>'],
            ],
        ];
    }

    /**
     * Falha no fim da transação da suspensão, depois do documento gerado: nada fica gravado, nenhum e-mail sai, e a nova
     * tentativa, sem falha, suspende.
     *
     * @param array{sufixo: int} $preparar
     * @param array{situacao: string, fase: string, causa: string, estados: string, sobras: string, estadosNaNovaTentativa: string} $resultadoEsperado
     */
    #[DataProvider('falhas')]
    public function testFalhaNaSuspensaoDesfazTudoSemEmailENovaTentativaSuspende(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $arrVinculo = $this->vincularEmpresa($preparar['sufixo']);
        $strCnpj = $this->obterCnpjDoContato($arrVinculo['contato']);
        $objRN = new MdPetAgendamentoAutomaticoRNComFalha(['suspensao fim']);
        $objRN->arrRetornoReceita = self::retornoDaReceita($strCnpj, '08');
        $this->fotografar();

        // Act
        $arrResultado = $this->processar($objRN, $strCnpj);

        // Assert
        self::assertSame($resultadoEsperado['situacao'], $arrResultado[0]['situacao']);
        self::assertSame($resultadoEsperado['fase'], $arrResultado[0]['faseFalha']);
        self::assertSame([$resultadoEsperado['causa']], $arrResultado[0]['erros']);
        self::assertSame($resultadoEsperado['estados'], $this->listarEstados($arrVinculo['vinculo']));
        self::assertSame($resultadoEsperado['sobras'], $this->listarSobras());
        self::assertSame([], $this->listarEmailsNovos());

        // Act: nova tentativa, sem falha
        $objRNSemFalha = new MdPetAgendamentoAutomaticoRNComFalha();
        $objRNSemFalha->arrRetornoReceita = self::retornoDaReceita($strCnpj, '08');
        $arrNovaTentativa = $this->processar($objRNSemFalha, $strCnpj);

        // Assert
        self::assertSame('suspenso', $arrNovaTentativa[0]['situacao']);
        self::assertSame($resultadoEsperado['estadosNaNovaTentativa'], $this->listarEstados($arrVinculo['vinculo']));
    }

    /** @return iterable<string, array{preparar: array{sufixo: int}, resultadoEsperado: array<string, mixed>}> */
    public static function falhas(): iterable
    {
        yield 'falha depois do documento gerado' => [
            'preparar' => ['sufixo' => 502],
            'resultadoEsperado' => [
                'situacao' => 'erro_suspensao',
                'fase' => 'transacao',
                'causa' => 'Falha ao gravar a suspensão dos vínculos, gerar o documento ou registrar o andamento.',
                'estados' => 'A',
                'sobras' => 'NADA',
                'estadosNaNovaTentativa' => 'S',
            ],
        ];
    }

    /**
     * O contato da empresa recebe os dados da Receita sem escape de HTML, e o índice de pesquisa passa a ter a razão social.
     *
     * @param array{sufixo: int, razaoSocial: string} $preparar
     * @param array{nome: string, indice: string} $resultadoEsperado
     */
    #[DataProvider('contatos')]
    public function testContatoRecebeOsDadosDaReceitaSemEscape(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $arrVinculo = $this->vincularEmpresa($preparar['sufixo']);
        $strCnpj = $this->obterCnpjDoContato($arrVinculo['contato']);
        $arrRetorno = self::retornoDaReceita($strCnpj, '02', $preparar['razaoSocial'], (string) $this->linhas('select codigo_ibge as c from cidade where codigo_ibge is not null order by id_cidade limit 1')[0]['c']);
        $arrSaida = [
            'cnpjEmpresa' => 'pessoaJuridica - cnpj', 'razaoSocial' => 'pessoaJuridica - nomeEmpresarial',
            'logradouro' => 'pessoaJuridica - endereco - logradouro', 'numero' => 'pessoaJuridica - endereco - numero',
            'bairro' => 'pessoaJuridica - endereco - bairro', 'cep' => 'pessoaJuridica - endereco - cep',
            'complemento' => 'pessoaJuridica - endereco - complemento', 'codIbgeMunicipio' => 'pessoaJuridica - endereco - codigoMunicipio',
            'cpfRespLegal' => 'pessoaJuridica - responsavel - cpf',
        ];
        $objMdPetIntegracaoRN = new MdPetIntegracaoRN();
        (new ReflectionProperty(MdPetIntegracaoRN::class, 'objCliente'))->setValue($objMdPetIntegracaoRN, new MdPetIntegSoapRN(null, null));

        // Act
        (new MdPetIntUsuarioRN())->executarSuspensaoAutomatica(static fn() => (new ReflectionMethod(MdPetIntegracaoRN::class, 'atualizaContatoCNPJMedianteConsultaReceitaWSConectado'))->invoke($objMdPetIntegracaoRN, $arrRetorno['RetornoConsultaReceitaWS'], $arrSaida));

        // Assert
        $arrContato = $this->linhas('select nome, idx_contato from contato where id_contato=' . $arrVinculo['contato'])[0];
        self::assertSame($resultadoEsperado['nome'], $arrContato['nome']);
        self::assertStringContainsString($resultadoEsperado['indice'], (string) $arrContato['idx_contato']);
    }

    /** @return iterable<string, array{preparar: array{sufixo: int, razaoSocial: string}, resultadoEsperado: array{nome: string, indice: string}}> */
    public static function contatos(): iterable
    {
        yield 'razão social com &' => [
            'preparar' => ['sufixo' => 503, 'razaoSocial' => 'SILVA & SOUZA 503 LTDA'],
            'resultadoEsperado' => ['nome' => 'SILVA & SOUZA 503 LTDA', 'indice' => 'silva'],
        ];
    }

    #[DataProvider('suspensoesCpf')]
    public function testSuspensaoDeCpfDesfazVinculoDocumentoEUsuarioSeFalhar(string $strCpf, string $strEmail, int $numSufixo, bool $bolAutorrepresentacaoAtiva): void
    {
        semearUsuarioExterno($strEmail, 'E2E Suspensão PF', $strCpf, 'teste2026');
        (new MdPetAgendamentoAutomaticoRN())->atualizarAutorrepresentacaoUsuarioExterno();
        $numIdContato = $this->obterIdContatoDoUsuario($strEmail);
        $numIdUsuario = (int) $this->linhas('select id_usuario from usuario where id_contato=' . $numIdContato)[0]['id_usuario'];
        $numIdOutroContato = $this->obterIdContatoDoUsuario(self::USUARIO_B);
        $arrVinculoProprio = $this->prepararVinculoFisicoComProcesso($numIdContato);
        $arrVinculoDeTerceiro = $this->prepararVinculoFisicoComProcesso($numIdOutroContato);
        if (!$bolAutorrepresentacaoAtiva) {
            $this->executar("update md_pet_vinculo_represent set sta_estado='S' where id_md_pet_vinculo=" . $arrVinculoProprio['vinculo']);
        }
        $this->cadastrarProcuracaoParaSuspensao($arrVinculoProprio['vinculo'], $numIdContato, $arrVinculoProprio['processo'], $numIdOutroContato);
        $numIdRecebida = $this->cadastrarProcuracaoParaSuspensao($arrVinculoDeTerceiro['vinculo'], $numIdOutroContato, $arrVinculoDeTerceiro['processo'], $numIdContato);
        $arrVinculoEmpresa = $this->vincularEmpresa($numSufixo);
        $this->executar('update md_pet_vinculo_represent set id_contato=' . $numIdContato . ' where id_md_pet_vinculo=' . $arrVinculoEmpresa['vinculo']);
        $this->cadastrarProcuracaoParaSuspensao($arrVinculoEmpresa['vinculo'], $this->obterIdContatoDoUsuario(self::USUARIO_A), $arrVinculoEmpresa['processo'], $numIdContato);
        $strConsultaContato = 'select sin_ativo, observacao from contato where id_contato=' . $numIdContato;
        $arrContatoAntes = $this->linhas($strConsultaContato)[0];
        $this->fotografar();
        $objAgendamento = new MdPetAgendamentoAutomaticoRNComFalha(['suspensao fim']);
        $objAgendamento->arrRetornoReceita = ['suspender' => true, 'CodigoSituacaoCadastral' => '3', 'DescricaoSituacaoCadastral' => 'Titular Falecido'];
        $objProcessar = new ReflectionMethod(MdPetAgendamentoAutomaticoRN::class, 'consultarAtualizarVinculoPF');
        $strCpf = InfraUtil::retirarFormatacao($strCpf);

        $arrFalha = (new MdPetIntUsuarioRN())->executarSuspensaoAutomatica(static fn(): array => $objProcessar->invoke($objAgendamento, [$strCpf]));

        self::assertSame('erro_suspensao', $arrFalha[0]['situacao']);
        self::assertSame('transacao', $arrFalha[0]['faseFalha']);
        self::assertSame($bolAutorrepresentacaoAtiva ? 'A A' : 'S A', $this->listarEstados($arrVinculoProprio['vinculo']));
        self::assertSame('A', $this->obterEstadoRepresentacao($numIdRecebida));
        self::assertSame('A A', $this->listarEstados($arrVinculoEmpresa['vinculo']));
        self::assertSame('NADA', $this->listarSobras());
        self::assertSame([], $this->listarEmailsNovos());
        self::assertSame('S', $this->obterAtividadeDoUsuario($numIdContato));
        self::assertSame($arrContatoAntes, $this->linhas($strConsultaContato)[0]);

        $this->trocarParametro('SEI_EMAIL_ADMINISTRADOR', 'admin@example.test');
        $objRegistrar = new ReflectionMethod(MdPetAgendamentoAutomaticoRN::class, 'registrarResultadoConsultaCpf');
        (new MdPetIntUsuarioRN())->executarSuspensaoAutomatica(static fn() => $objRegistrar->invoke($objAgendamento, $arrFalha, InfraUtil::verificarTempoProcessamento(), 1));
        $strLog = $this->linhas("select texto_log from infra_log where texto_log like '%POR CONSULTA DE CPF%' order by id_infra_log desc limit 1")[0]['texto_log'];
        self::assertStringContainsString('Item 1 - Falha na suspensão; ID do usuário externo: ' . $numIdUsuario, $strLog);
        self::assertStringContainsString('0 usuários externos desativados', $strLog);

        $objAgendamentoSemFalha = new MdPetAgendamentoAutomaticoRNComFalha();
        $objAgendamentoSemFalha->arrRetornoReceita = $objAgendamento->arrRetornoReceita;
        $arrSucesso = (new MdPetIntUsuarioRN())->executarSuspensaoAutomatica(static fn(): array => $objProcessar->invoke($objAgendamentoSemFalha, [$strCpf]));

        self::assertSame('suspenso', $arrSucesso[0]['situacao'], implode(' ', $arrSucesso[0]['erros']));
        self::assertSame($bolAutorrepresentacaoAtiva ? 1 : 0, $arrSucesso[0]['autorrepresentacoesSuspensas']);
        self::assertSame(1, $arrSucesso[0]['responsaveisSuspensos']);
        self::assertSame(3, $arrSucesso[0]['procuracoesSuspensas']);
        self::assertCount(3, $arrSucesso[0]['documentos']);
        $strHtmlProcuracao = $this->linhas('select dc.conteudo from documento_conteudo dc join documento d on d.id_documento=dc.id_documento where d.id_procedimento=' . $arrVinculoDeTerceiro['processo'] . ' order by d.id_documento desc limit 1')[0]['conteudo'];
        self::assertMatchesRegularExpression(
            '~Data e Hor&aacute;rio:.*N&uacute;mero do Processo:.*Representado:.*Procura&ccedil;&atilde;o:.*Justificativa:~s',
            $strHtmlProcuracao
        );
        self::assertStringContainsString(
            'Suspens&atilde;o ocorrida automaticamente em raz&atilde;o da situa&ccedil;&atilde;o cadastral do CPF na Receita Federal como <strong style="font-weight: bold;">Titular Falecido</strong> (c&oacute;digo 03), diferente de &quot;Ativa&quot;.',
            $strHtmlProcuracao
        );
        self::assertSame([$numIdUsuario], $arrSucesso[0]['idsUsuariosExternosDesativados'] ?? []);
        self::assertSame([], $arrFalha[0]['idsUsuariosExternosDesativados']);
        self::assertSame('S S', $this->listarEstados($arrVinculoProprio['vinculo']));
        self::assertSame('S', $this->obterEstadoRepresentacao($numIdRecebida));
        self::assertSame('S S', $this->listarEstados($arrVinculoEmpresa['vinculo']));
        self::assertSame('N', $this->obterAtividadeDoUsuario($numIdContato));
        self::assertSame('S', $this->obterAtividadeDoUsuario($numIdOutroContato));
        $arrContato = $this->linhas($strConsultaContato)[0];
        self::assertSame('S', $arrContato['sin_ativo']);
        self::assertStringContainsString('Situação Cadastral de seu CPF', $arrContato['observacao']);
        self::assertSame([], $arrSucesso[0]['emailsNaoEnviados']);
        self::assertNotEmpty($this->listarEmailsNovos());
    }

    public static function suspensoesCpf(): iterable
    {
        yield 'autorrepresentação ativa e demais vínculos' => ['153.509.460-56', 'e2e.suspensao.pf@example.test', 504, true];
        yield 'autorrepresentação já suspensa com usuário externo ativo' => ['714.907.680-76', 'e2e.suspensao.sem.auto@example.test', 505, false];
    }

    /** @return array{vinculo: int, processo: float} */
    private function prepararVinculoFisicoComProcesso(int $numIdContato): array
    {
        $arrProcesso = $this->abrirProcessoNovo('Senado Federal');
        $numIdVinculo = (int) $this->linhas("select id_md_pet_vinculo as v from md_pet_vinculo where tp_vinculo='F' and id_contato=" . $numIdContato)[0]['v'];
        $objVinculo = new MdPetVinculoDTO();
        $objVinculo->setNumIdMdPetVinculo($numIdVinculo);
        $objVinculo->setDblIdProtocolo($arrProcesso['id']);
        (new MdPetVinculoRN())->alterar($objVinculo);

        return ['vinculo' => $numIdVinculo, 'processo' => $arrProcesso['id']];
    }

    private function cadastrarProcuracaoParaSuspensao(int $numIdVinculo, int $numIdContato, float $dblIdProcesso, int $numIdContatoProcurador): int
    {
        $objProcuracao = new MdPetVincRepresentantDTO();
        $objProcuracao->setNumIdMdPetVinculo($numIdVinculo);
        $objProcuracao->setNumIdContato($numIdContatoProcurador);
        $objProcuracao->setNumIdContatoOutorg($numIdContato);
        $objProcuracao->setStrTipoRepresentante(MdPetVincRepresentantRN::$PE_PROCURADOR_SIMPLES);
        $objProcuracao->setStrStaEstado(MdPetVincRepresentantRN::$RP_ATIVO);
        $objProcuracao->setDthDataCadastro(InfraData::getStrDataHoraAtual());
        $objProcuracao = (new MdPetVincRepresentantRN())->cadastrar($objProcuracao);

        $arrDocumento = $this->linhas('select id_documento from documento where id_procedimento=' . $dblIdProcesso . ' order by id_documento limit 1')[0];
        $objDocumento = new MdPetVincDocumentoDTO();
        $objDocumento->setDblIdDocumento($arrDocumento['id_documento']);
        $objDocumento->setNumIdMdPetVinculoRepresent($objProcuracao->getNumIdMdPetVinculoRepresent());
        $objDocumento->setDthDataCadastro(InfraData::getStrDataHoraAtual());
        $objDocumento->setStrTipoDocumento(MdPetVincDocumentoRN::$TP_PROTOCOLO_PROCURACAO);
        (new MdPetVincDocumentoRN())->cadastrar($objDocumento);

        return $objProcuracao->getNumIdMdPetVinculoRepresent();
    }

    private function obterEstadoRepresentacao(int $numIdRepresentacao): string
    {
        return $this->linhas('select sta_estado from md_pet_vinculo_represent where id_md_pet_vinculo_represent=' . $numIdRepresentacao)[0]['sta_estado'];
    }

    private function obterAtividadeDoUsuario(int $numIdContato): string
    {
        return $this->linhas('select sin_ativo from usuario where id_contato=' . $numIdContato)[0]['sin_ativo'];
    }

    /**
     * Roda o processamento da fila com a identidade técnica do agendamento.
     *
     * @return list<array<string, mixed>> um item por CNPJ, com o resultado da consulta e da suspensão
     */
    private function processar(MdPetAgendamentoAutomaticoRN $objRN, string $strCnpj): array
    {
        $arrResultado = (new MdPetIntUsuarioRN())->executarSuspensaoAutomatica(static fn(): array => (new ReflectionMethod(MdPetAgendamentoAutomaticoRN::class, 'consultarAtualizarVinculoPJ'))->invoke($objRN, [$strCnpj]));
        $this->garantirConexao();

        return $arrResultado;
    }

    /** @return array<string, mixed> */
    private static function retornoDaReceita(string $strCnpj, string $strCodigo, string $strRazaoSocial = 'EMPRESA INTEGRACAO LTDA', string $strCodigoIbge = ''): array
    {
        return [
            'IntegracaoCodigosParaSuspensao' => ['01', '03', '04', '08'],
            'RetornoConsultaReceitaWS' => ['PessoaJuridica' => [
                'cnpj' => $strCnpj,
                'nomeEmpresarial' => $strRazaoSocial,
                'situacaoCadastral' => ['codigo' => $strCodigo],
                'endereco' => ['logradouro' => 'RUA A & B', 'numero' => '10', 'bairro' => 'CENTRO', 'cep' => '70000000', 'complemento' => 'SALA 1', 'codigoMunicipio' => $strCodigoIbge],
                'responsavel' => ['cpf' => '11144477735'],
            ]],
            'CodigoSituacaoCadastral' => $strCodigo,
            'DescricaoSituacaoCadastral' => null,
            'CpfResponsavelLegal' => '11144477735',
        ];
    }

    private function obterCnpjDoContato(int $numIdContato): string
    {
        return (string) $this->linhas('select cnpj as c from contato where id_contato=' . $numIdContato)[0]['c'];
    }

    private function obterDataDaUltimaConsulta(int $numIdVinculo): string
    {
        return (string) $this->linhas('select dth_ultima_consulta_rfb as d from md_pet_vinculo where id_md_pet_vinculo=' . $numIdVinculo)[0]['d'];
    }

    /** Estados dos representantes do vínculo, em ordem de id, separados por espaço. */
    private function listarEstados(int $numIdVinculo): string
    {
        return implode(' ', array_column($this->linhas('select sta_estado as e from md_pet_vinculo_represent where id_md_pet_vinculo=' . $numIdVinculo . ' order by id_md_pet_vinculo_represent'), 'e'));
    }

    private function obterSerieDoParametro(): string
    {
        return (string) $this->linhas("select valor as v from infra_parametro where nome='" . self::PARAMETRO_SERIE_SUSPENSAO_AUTOMATICA . "'")[0]['v'];
    }

    private function obterSerieDoUltimoDocumento(float $dblIdProcesso): string
    {
        return (string) $this->linhas('select id_serie as s from documento where id_procedimento=' . $dblIdProcesso . ' order by id_documento desc limit 1')[0]['s'];
    }
}
