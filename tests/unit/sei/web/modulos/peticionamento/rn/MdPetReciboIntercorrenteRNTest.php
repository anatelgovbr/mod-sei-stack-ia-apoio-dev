<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once '/opt/sei/web/modulos/peticionamento/PeticionamentoIntegracao.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetReciboRN.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetReciboIntercorrenteRN.php';

/**
 * HTML do Recibo Eletrônico de Protocolo do Intercorrente e da Resposta a Intimação. O texto que vem do usuário entra
 * escapado (RT-PET-017), porque o recibo é aberto pelo usuário interno e o nível B do filtro XSS não acusa marcação.
 * O banco e a sessão são test doubles.
 */
#[CoversClass(MdPetReciboIntercorrenteRN::class)]
final class MdPetReciboIntercorrenteRNTest extends BaseTest
{
    private const MARCACAO = '<img src=x onerror=alert(1)>';
    private const MARCACAO_ESCAPADA = '&lt;img src=x onerror=alert(1)&gt;';

    #[DataProvider('textosDoRecibo')]
    public function testGerarHtmlEscapaOTextoDoUsuario(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->objBanco->responder('/ FROM usuario/', [['nome' => $preparar['nome_usuario']]]);
        $this->objBanco->responder('/ FROM participante/', [['idcontato' => 1]]);
        $this->objBanco->responder('/ FROM contato/', [['nome' => $preparar['nome_interessado']]]);
        $this->objBanco->responder('/ FROM orgao/', [['descricao' => 'Órgão de teste']]);

        // Act
        $strHtml = self::gerarHtml($preparar['parametros'], $preparar['complemento']);

        // Assert
        self::assertStringContainsString($resultadoEsperado['trecho'], $strHtml);
        self::assertStringNotContainsString('<img', $strHtml);
    }

    /** @return iterable<string, array{preparar: array<string, mixed>, resultadoEsperado: array<string, string>}> */
    public static function textosDoRecibo(): iterable
    {
        $arrPadrao = ['nome_usuario' => 'Maria da Silva', 'nome_interessado' => 'Empresa Ltda', 'complemento' => 'Contrato', 'parametros' => ['sin_pessoa_juridica' => 'N']];

        yield 'complemento do documento com marcação' => [
            'preparar' => ['complemento' => self::MARCACAO] + $arrPadrao,
            'resultadoEsperado' => ['trecho' => 'Abaixo-Assinado ' . self::MARCACAO_ESCAPADA . ' 12'],
        ];
        yield 'nome do usuário externo com marcação' => [
            'preparar' => ['nome_usuario' => self::MARCACAO] + $arrPadrao,
            'resultadoEsperado' => ['trecho' => '<td>' . self::MARCACAO_ESCAPADA . '</td>'],
        ];
        yield 'nome do interessado com marcação' => [
            'preparar' => ['nome_interessado' => self::MARCACAO] + $arrPadrao,
            'resultadoEsperado' => ['trecho' => '&nbsp&nbsp&nbsp&nbsp ' . self::MARCACAO_ESCAPADA . '</td>'],
        ];
        yield 'nome e documento do contato com marcação' => [
            'preparar' => ['parametros' => ['sin_pessoa_juridica' => 'S', 'nome_contato' => self::MARCACAO, 'doc_contato' => self::MARCACAO, 'nome_usuario' => 'Maria da Silva']] + $arrPadrao,
            'resultadoEsperado' => ['trecho' => '<td>' . self::MARCACAO_ESCAPADA . ' - ' . self::MARCACAO_ESCAPADA . '</td>'],
        ];
        yield 'representante da pessoa jurídica com marcação' => [
            'preparar' => ['parametros' => ['sin_pessoa_juridica' => 'S', 'nome_contato' => 'Empresa Ltda', 'doc_contato' => '00.000.000/0001-00', 'nome_usuario' => self::MARCACAO]] + $arrPadrao,
            'resultadoEsperado' => ['trecho' => '<td>' . self::MARCACAO_ESCAPADA . '</td>'],
        ];
        yield 'texto comum com acento e sinal de &' => [
            'preparar' => ['complemento' => 'Aditivo nº 5 & Anexo'] + $arrPadrao,
            'resultadoEsperado' => ['trecho' => 'Abaixo-Assinado Aditivo nº 5 &amp; Anexo 12'],
        ];
    }

    #[DataProvider('falhasDoBanco')]
    public function testGerarHtmlRepassaAFalhaDoBanco(string $strMensagem): void
    {
        // Arrange
        $this->objBanco->falharCom(new Exception($strMensagem));

        // Assert
        $this->expectException(InfraException::class);

        // Act
        self::gerarHtml(['sin_pessoa_juridica' => 'N'], 'Contrato');
    }

    /** @return iterable<string, array{string}> */
    public static function falhasDoBanco(): iterable
    {
        yield 'banco recusa a consulta do usuário' => ['Falha na consulta'];
    }

    /**
     * Chama o método privado que monta o HTML, sem a inclusão do documento no processo, que é do core.
     *
     * @param array<string, mixed> $arrParametros parâmetros do formulário de peticionamento
     */
    private static function gerarHtml(array $arrParametros, string $strComplemento): string
    {
        $objUnidadeDTO = new UnidadeDTO();
        $objUnidadeDTO->setNumIdOrgao(1);

        $objProcedimentoDTO = new ProcedimentoDTO();
        $objProcedimentoDTO->setDblIdProcedimento(10);
        $objProcedimentoDTO->setStrProtocoloProcedimentoFormatado('99990.000001/2026-11');

        $objMdPetReciboDTO = new MdPetReciboDTO();
        $objMdPetReciboDTO->setNumIdUsuario(1);
        $objMdPetReciboDTO->setDthDataHoraRecebimentoFinal('04/11/2026 10:00:00');
        $objMdPetReciboDTO->setStrStaTipoPeticionamento(MdPetReciboRN::$TP_RECIBO_INTERCORRENTE);

        $objDocumentoDTO = new DocumentoDTO();
        $objDocumentoDTO->setStrNomeSerie('Abaixo-Assinado');
        $objDocumentoDTO->setStrDescricaoProtocolo($strComplemento);
        $objDocumentoDTO->setStrNumero('12');
        $objDocumentoDTO->setStrProtocoloDocumentoFormatado('0000017');

        $objGerarHtml = new ReflectionMethod(MdPetReciboIntercorrenteRN::class, 'gerarHTMLConteudoDocRecibo');

        return $objGerarHtml->invoke(new MdPetReciboIntercorrenteRN(), [$arrParametros, $objUnidadeDTO, $objProcedimentoDTO, [], $objMdPetReciboDTO, [$objDocumentoDTO]]);
    }
}
