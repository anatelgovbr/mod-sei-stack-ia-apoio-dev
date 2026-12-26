<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once '/opt/sei/web/modulos/peticionamento/PeticionamentoIntegracao.php';
require_once '/opt/sei/web/modulos/peticionamento/dto/MdPetPiPeticaoDTO.php';
require_once '/opt/sei/web/modulos/peticionamento/dto/MdPetPiRelPeticaoDocDTO.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetPiRelPeticaoDocRN.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetPiPeticaoRN.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetTamanhoArquivoRN.php';

/**
 * Conferência XSS da conclusão do Peticionamento Interno, antes de abrir o processo (ADR-PET-005), a partir da
 * especificação, do cargo e dos documentos montados pela tela. O banco e a sessão são test doubles; o nível XSS é o B.
 */
#[CoversClass(MdPetPiPeticaoRN::class)]
final class MdPetPiPeticaoRNTest extends BaseTest
{
    private const MSG_PRINCIPAL = 'A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança. Revise o que está inserindo e tente novamente.';
    private const PREFIXO_CAMPO = 'A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança no texto do campo ';
    private const SUFIXO_CAMPO = '. Revise o que está inserindo e tente novamente.';
    private const TEXTO_ACUSADO = '<p>Registro: document.cookie</p>';
    private const HTML_COMUM = '<!DOCTYPE html><html><head><title>Teste</title></head><body><p>Contrato social.</p></body></html>';
    private const HTML_ACUSADO = '<!DOCTYPE html><html><head><title>Teste</title></head><body><p>Registro: document.cookie</p></body></html>';

    private string $strDiretorio;

    protected function setUp(): void
    {
        parent::setUp();
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', 'B');
        $this->strDiretorio = sys_get_temp_dir() . '/md-pet-pi-xss-' . getmypid();
        if (!is_dir($this->strDiretorio)) {
            mkdir($this->strDiretorio);
        }
    }

    protected function tearDown(): void
    {
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', null);
        foreach (glob($this->strDiretorio . '/*') ?: [] as $strArquivo) {
            unlink($strArquivo);
        }
        rmdir($this->strDiretorio);
        parent::tearDown();
    }

    /**
     * @param list<array{string, string, string, mixed}> $arrDocumentos
     * @param list<string> $arrMensagens
     */
    #[DataProvider('documentosRecusados')]
    public function testConferenciaRecusaConteudoAcusadoAntesDeAbrirProcesso(array $arrDocumentos, array $arrMensagens): void
    {
        $objMdPetPiPeticaoDTO = $this->montarPeticao($arrDocumentos);

        $e = self::capturarInfraException(fn() => (new MdPetPiPeticaoRN())->validarXssPeticao($objMdPetPiPeticaoDTO, $this->strDiretorio));

        self::assertSame($arrMensagens, self::listarValidacoes($e));
        self::assertSame([], $this->objBanco->arrComandos);
    }

    /** @return iterable<string, array{list<array{string, string, string, mixed}>, list<string>}> */
    public static function documentosRecusados(): iterable
    {
        yield 'seção do editor completo acusada' => [
            [['P', 'secoes', '', ['Corpo do Texto' => '<p>Solicito.</p>', 'Fecho' => self::TEXTO_ACUSADO]]],
            [self::MSG_PRINCIPAL],
        ];
        yield 'texto do editor antigo acusado' => [
            [['P', 'texto', '', self::TEXTO_ACUSADO]],
            [self::MSG_PRINCIPAL],
        ];
        yield 'anexo HTML acusado e principal limpo' => [
            [['P', 'texto', '', '<p>Solicito.</p>'], ['O', 'arquivo', 'tmp-ato', ['Contrato social.html', self::HTML_ACUSADO]], ['M', 'arquivo', 'tmp-rg', ['Identidade.html', self::HTML_COMUM]]],
            ["A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança no arquivo 'Contrato social.html'. Revise o que está inserindo e tente novamente."],
        ];
        yield 'principal externo HTML acusado' => [
            [['P', 'arquivo', 'tmp-principal', ['Requerimento.html', self::HTML_ACUSADO]]],
            ["A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança no arquivo 'Requerimento.html'. Revise o que está inserindo e tente novamente."],
        ];
        yield 'campo do formulário acusado' => [
            [['P', 'formulario', '', ['Observacao' => 'Registro: document.cookie']]],
            [self::PREFIXO_CAMPO . '"Observacao" do Documento Principal' . self::SUFIXO_CAMPO],
        ];
        yield 'nome do arquivo acusado' => [
            [['P', 'texto', '', '<p>Solicito.</p>'], ['M', 'arquivo', 'tmp-nome', ['Registro document.cookie.txt', 'Contrato social.']]],
            [self::PREFIXO_CAMPO . 'Nome de arquivo enviado' . self::SUFIXO_CAMPO],
        ];
        yield 'complemento do tipo de documento acusado' => [
            [['P', 'texto', '', '<p>Solicito.</p>'], ['M', 'arquivo', 'tmp-complemento', ['Identidade.txt', 'Documento de identidade.', 'document.cookie']]],
            ['A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança no texto do campo Complemento do Tipo de Documento. Revise o que está inserindo e tente novamente.'],
        ];
    }

    /** @param list<string> $arrMensagens */
    #[DataProvider('textosDaPeticaoRecusados')]
    public function testConferenciaRecusaEspecificacaoOuCargoAcusadoAntesDeAbrirProcesso(string $strEspecificacao, string $strCargo, array $arrMensagens): void
    {
        $objMdPetPiPeticaoDTO = $this->montarPeticao([['P', 'texto', '', '<p>Solicito.</p>']], $strEspecificacao, $strCargo);

        $e = self::capturarInfraException(fn() => (new MdPetPiPeticaoRN())->validarXssPeticao($objMdPetPiPeticaoDTO, $this->strDiretorio));

        self::assertSame($arrMensagens, self::listarValidacoes($e));
        self::assertSame([], $this->objBanco->arrComandos);
    }

    /** @return iterable<string, array{string, string, list<string>}> */
    public static function textosDaPeticaoRecusados(): iterable
    {
        yield 'especificação acusada' => ['Registro: document.cookie', 'Analista', ['A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança no texto do campo Especificação. Revise o que está inserindo e tente novamente.']];
        yield 'cargo ou função acusado' => ['Pedido de outorga', 'Registro: innerHTML', [self::PREFIXO_CAMPO . 'Cargo/Função' . self::SUFIXO_CAMPO]];
    }

    /** @param list<array{string, string, string, mixed}> $arrDocumentos */
    #[DataProvider('documentosAceitos')]
    public function testConferenciaAceitaConteudoQueOFiltroNaoAcusa(array $arrDocumentos): void
    {
        // Arrange
        $objMdPetPiPeticaoDTO = $this->montarPeticao($arrDocumentos);
        $this->objBanco->responderAntes('/FROM\s+infra_parametro\b/', [['valor' => '200']]);

        // Act
        (new MdPetPiPeticaoRN())->validarXssPeticao($objMdPetPiPeticaoDTO, $this->strDiretorio);

        // Assert: chegar aqui sem exceção é o resultado esperado
        $this->addToAssertionCount(1);
    }

    /** @return iterable<string, array{list<array{string, string, string, mixed}>}> */
    public static function documentosAceitos(): iterable
    {
        yield 'seções e anexo comuns' => [[['P', 'secoes', '', ['Corpo do Texto' => '<p>Solicito.</p>']], ['M', 'arquivo', 'tmp-rg', ['Identidade.html', self::HTML_COMUM]]]];
        yield 'formulário com texto comum' => [[['P', 'formulario', '', ['Observacao' => 'A & B Ltda, 5 < 6 e 7 > 3']]]];
        yield 'nome e complemento com & e sinais de comparação' => [[['P', 'texto', '', '<p>Solicito.</p>'], ['M', 'arquivo', 'tmp-sinais', ['Contrato & Anexo <2026>.txt', 'Contrato social.', 'Ata 5 < 6']]]];
        yield 'anexo TXT com termo da lista' => [[['P', 'texto', '', '<p>Solicito.</p>'], ['M', 'arquivo', 'tmp-txt', ['Registro.txt', 'Registro: document.cookie']]]];
    }

    /**
     * Monta os documentos como MdPetPiPeticaoINT::montarDocumentosPeticionamento: [papel, origem, arquivo temporário,
     * conteúdo]. A origem "arquivo" grava o arquivo e recebe [nome exibido, conteúdo, complemento opcional]; "secoes" e
     * "formulario" recebem nome => texto; "texto" recebe o texto do editor antigo.
     *
     * @param list<array{string, string, string, mixed}> $arrDocumentos
     */
    private function montarPeticao(array $arrDocumentos, string $strEspecificacao = 'Pedido de outorga', string $strCargo = 'Analista'): MdPetPiPeticaoDTO
    {
        $arrObjDocumentoDTO = [];

        foreach ($arrDocumentos as [$strPapel, $strOrigem, $strNomeTemporario, $mixConteudo]) {
            $objDocumentoDTO = new MdPetPiRelPeticaoDocDTO();
            $objDocumentoDTO->setStrStaPapel($strPapel);
            $objDocumentoDTO->setStrNomeArquivoUpload($strNomeTemporario);
            $objDocumentoDTO->setStrNomeArquivo($strOrigem === 'arquivo' ? $mixConteudo[0] : '');
            $objDocumentoDTO->setStrComplemento($strOrigem === 'arquivo' ? ($mixConteudo[2] ?? 'Contrato') : '');
            $objDocumentoDTO->setStrConteudo($strOrigem === 'texto' ? $mixConteudo : '');
            $objDocumentoDTO->setArrConteudoSecoes($strOrigem === 'secoes' ? $mixConteudo : []);
            $objDocumentoDTO->setArrCamposFormulario($strOrigem === 'formulario' ? $mixConteudo : []);

            if ($strOrigem === 'arquivo') {
                file_put_contents($this->strDiretorio . '/' . $strNomeTemporario, $mixConteudo[1]);
            }

            $arrObjDocumentoDTO[] = $objDocumentoDTO;
        }

        $objMdPetPiPeticaoDTO = new MdPetPiPeticaoDTO();
        $objMdPetPiPeticaoDTO->setStrEspecificacao($strEspecificacao);
        $objMdPetPiPeticaoDTO->setStrCargoFuncaoAssinatura($strCargo);
        $objMdPetPiPeticaoDTO->setArrObjMdPetPiRelPeticaoDocDTO($arrObjDocumentoDTO);

        return $objMdPetPiPeticaoDTO;
    }
    /**
     * RT-PET-023: o arquivo acima do limite do SEI é recusado antes de abrir o processo, sem comando de gravação no banco
     * (ADR-PET-010).
     *
     * @param list<mixed> $arrDocumentos
     * @param list<string> $arrMensagens
     */
    #[DataProvider('anexosAcimaDoLimiteDoSei')]
    public function testConferenciaRecusaArquivoAcimaDoLimiteDoSeiSemGravar(array $arrDocumentos, array $arrMensagens): void
    {
        // Arrange
        $objMdPetPiPeticaoDTO = $this->montarPeticao($arrDocumentos);
        $this->objBanco->responderAntes('/FROM\s+infra_parametro\b/', [['valor' => '200']]);
        $this->objBanco->responder('/FROM\s+arquivo_extensao\b/', [['tamanhomaximo' => 1]]);

        // Act
        $objValidacao = self::capturarInfraException(fn() => (new MdPetPiPeticaoRN())->validarXssPeticao($objMdPetPiPeticaoDTO, $this->strDiretorio));

        // Assert
        self::assertSame($arrMensagens, self::listarValidacoes($objValidacao));
        self::assertSame([], $this->objBanco->arrComandos);
    }

    /** @return iterable<string, array{list<array{string, string, string, mixed}>, list<string>}> */
    public static function anexosAcimaDoLimiteDoSei(): iterable
    {
        yield 'anexo acima do limite do PDF e principal no editor' => [
            [['P', 'texto', '', '<p>Solicito.</p>'], ['M', 'arquivo', 'tmp-rg', ['Identidade.pdf', str_repeat('0', 1572864)]]],
            ['O arquivo "Identidade.pdf" tem 1,50 MB. O tamanho máximo permitido para arquivos PDF é 1 MB.'],
        ];
    }

    /** O Peticionamento Interno não envia e-mail de confirmação, e a indexação da assinatura depois do commit continua. */
    #[DataProvider('metodosDepoisDaConclusao')]
    public function testConclusaoNaoTemEnvioDeEmailDeConfirmacao(string $strMetodo, bool $bolExisteEsperado): void
    {
        // Arrange
        $objReflexao = new ReflectionClass(MdPetPiPeticaoRN::class);

        // Act
        $bolExiste = $objReflexao->hasMethod($strMetodo);

        // Assert
        self::assertSame($bolExisteEsperado, $bolExiste);
    }

    /** @return iterable<string, array{string, bool}> */
    public static function metodosDepoisDaConclusao(): iterable
    {
        yield 'envio do e-mail de confirmação retirado' => ['notificarConclusaoConectado', false];
        yield 'sítio do órgão para o e-mail retirado' => ['obterSitioInternetOrgao', false];
        yield 'indexação da assinatura mantida' => ['indexarDocumentoAssinado', true];
    }
}
