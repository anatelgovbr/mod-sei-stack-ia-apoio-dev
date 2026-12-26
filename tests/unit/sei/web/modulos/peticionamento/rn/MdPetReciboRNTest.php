<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once '/opt/sei/web/modulos/peticionamento/PeticionamentoIntegracao.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetReciboRN.php';

/**
 * HTML do Recibo Eletrônico de Protocolo do Processo Novo. O texto que vem do usuário entra escapado (RT-PET-017),
 * porque o recibo é aberto pelo usuário interno e o nível B do filtro XSS não acusa marcação. O banco e a sessão são
 * test doubles.
 */
#[CoversClass(MdPetReciboRN::class)]
final class MdPetReciboRNTest extends BaseTest
{
    private const MARCACAO = '<img src=x onerror=alert(1)>';
    private const MARCACAO_ESCAPADA = '&lt;img src=x onerror=alert(1)&gt;';

    #[DataProvider('textosDoRecibo')]
    public function testGerarHtmlEscapaOTextoDoUsuario(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->programarBanco($preparar);

        // Act
        $strHtml = self::gerarHtml();

        // Assert
        self::assertStringContainsString($resultadoEsperado['trecho'], $strHtml);
        self::assertStringNotContainsString('<img', $strHtml);
    }

    /** @return iterable<string, array{preparar: array<string, mixed>, resultadoEsperado: array<string, string>}> */
    public static function textosDoRecibo(): iterable
    {
        $arrPadrao = ['nome_usuario' => 'Maria da Silva', 'nome_interessado' => 'Empresa Ltda', 'complemento' => 'Contrato', 'classificacao' => 'P'];

        yield 'complemento do Documento Principal com marcação' => [
            'preparar' => ['complemento' => self::MARCACAO] + $arrPadrao,
            'resultadoEsperado' => ['trecho' => 'Abaixo-Assinado ' . self::MARCACAO_ESCAPADA . ' Descrição 12'],
        ];
        yield 'complemento de Documento Essencial com marcação' => [
            'preparar' => ['complemento' => self::MARCACAO, 'classificacao' => 'E'] + $arrPadrao,
            'resultadoEsperado' => ['trecho' => 'Abaixo-Assinado ' . self::MARCACAO_ESCAPADA . ' Descrição 12'],
        ];
        yield 'complemento de Documento Complementar com marcação' => [
            'preparar' => ['complemento' => self::MARCACAO, 'classificacao' => 'C'] + $arrPadrao,
            'resultadoEsperado' => ['trecho' => 'Abaixo-Assinado ' . self::MARCACAO_ESCAPADA . ' Descrição 12'],
        ];
        yield 'nome do usuário externo com marcação' => [
            'preparar' => ['nome_usuario' => self::MARCACAO] + $arrPadrao,
            'resultadoEsperado' => ['trecho' => '<td>' . self::MARCACAO_ESCAPADA . '</td>'],
        ];
        yield 'nome do interessado com marcação' => [
            'preparar' => ['nome_interessado' => self::MARCACAO] + $arrPadrao,
            'resultadoEsperado' => ['trecho' => '&nbsp&nbsp&nbsp&nbsp ' . self::MARCACAO_ESCAPADA . '</td>'],
        ];
        yield 'texto comum com acento e sinal de &' => [
            'preparar' => ['complemento' => 'Aditivo nº 5 & Anexo'] + $arrPadrao,
            'resultadoEsperado' => ['trecho' => 'Abaixo-Assinado Aditivo nº 5 &amp; Anexo Descrição 12'],
        ];
    }

    #[DataProvider('documentosAusentes')]
    public function testGerarHtmlRecusaReciboSemODocumento(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->programarBanco($preparar);

        // Act
        $objInfraExceptionReciboRecusado = self::capturarInfraException(fn() => self::gerarHtml());

        // Assert
        self::assertSame($resultadoEsperado['validacoes'], self::listarValidacoes($objInfraExceptionReciboRecusado));
    }

    /** @return iterable<string, array{preparar: array<string, mixed>, resultadoEsperado: array<string, list<string>>}> */
    public static function documentosAusentes(): iterable
    {
        $arrPadrao = ['nome_usuario' => 'Maria da Silva', 'nome_interessado' => 'Empresa Ltda', 'complemento' => 'Contrato'];

        yield 'Documento Essencial sem anexo' => [
            'preparar' => ['classificacao' => 'E', 'sem_anexo' => true] + $arrPadrao,
            'resultadoEsperado' => ['validacoes' => ['Não foi possível gerar o Recibo do Peticionamento devido à ausência de:', ' - Documentos Essenciais.']],
        ];
        yield 'Documento Complementar sem anexo' => [
            'preparar' => ['classificacao' => 'C', 'sem_anexo' => true] + $arrPadrao,
            'resultadoEsperado' => ['validacoes' => ['Não foi possível gerar o Recibo do Peticionamento devido à ausência de:', ' - Documentos Complementares.']],
        ];
    }

    /** @param array<string, mixed> $preparar */
    private function programarBanco(array $preparar): void
    {
        $this->objBanco->responder('/ FROM usuario/', [['nome' => $preparar['nome_usuario']]]);
        $this->objBanco->responder('/ FROM participante/', [['idcontato' => 1]]);
        $this->objBanco->responder('/ FROM contato/', [['nome' => $preparar['nome_interessado']]]);
        $this->objBanco->responder('/ FROM md_pet_rel_recibo_docanexo/', [['classificacaodocumento' => $preparar['classificacao'], 'iddocumento' => 20]]);
        $this->objBanco->responder('/ FROM anexo/', ($preparar['sem_anexo'] ?? false) ? [] : [['nome' => 'contrato.pdf', 'idprotocolo' => 20, 'protocoloformatadoprotocolo' => '0000017']]);
        $this->objBanco->responder('/ FROM documento/', [['numero' => '12', 'nomeserie' => 'Abaixo-Assinado', 'descricaoprotocolo' => 'Descrição', 'protocolodocumentoformatado' => '0000017', 'nomearvore' => $preparar['complemento']]]);
        $this->objBanco->responder('/ FROM orgao/', [['descricao' => 'Órgão de teste']]);
    }

    /** Chama o método privado que monta o HTML, sem a inclusão do documento no processo, que é do core. */
    private static function gerarHtml(): string
    {
        $objUnidadeDTO = new UnidadeDTO();
        $objUnidadeDTO->setNumIdOrgao(1);

        $objProcedimentoDTO = new ProcedimentoDTO();
        $objProcedimentoDTO->setStrProtocoloProcedimentoFormatado('99990.000001/2026-11');

        $objMdPetReciboDTO = new MdPetReciboDTO();
        $objMdPetReciboDTO->setNumIdUsuario(1);
        $objMdPetReciboDTO->setNumIdProtocolo(10);
        $objMdPetReciboDTO->setNumIdReciboPeticionamento(1);
        $objMdPetReciboDTO->setDthDataHoraRecebimentoFinal('04/11/2026 10:00:00');
        $objMdPetReciboDTO->setStrStaTipoPeticionamento(MdPetReciboRN::$TP_RECIBO_NOVO);

        $objGerarHtml = new ReflectionMethod(MdPetReciboRN::class, 'gerarHTMLConteudoDocRecibo');

        return $objGerarHtml->invoke(new MdPetReciboRN(), [[], $objUnidadeDTO, $objProcedimentoDTO, [], $objMdPetReciboDTO]);
    }
}
