<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

// O módulo não está na ConfiguracaoSEI dos testes: o diretório entra no autoload da InfraPHP só aqui.
infraAdicionarPath('/opt/sei/web/modulos/pesquisa');

/**
 * RN-PESQ-009: o Gerar PDF Tarjado usa o arquivo anexado só no documento externo. No e-mail enviado pelo SEI,
 * o conteúdo é a mensagem, e os anexos ficam de fora. O banco e a sessão são test doubles.
 */
#[CoversClass(MdPesqTarjaDeteccaoRN::class)]
final class MdPesqTarjaDeteccaoRNTest extends BaseTest
{
    private const HASH_ANEXO = 'hash-do-anexo';
    private const CONTEUDO = '<documento>mensagem</documento>';
    private const MD5_CONTEUDO = '3056c4a66e574a85fe9f57619e339058';

    protected function setUp(): void
    {
        parent::setUp();
        self::definirEstatico(ConfiguracaoSEI::class, 'instance', new class extends ConfiguracaoSEI {
            public function __construct()
            {
            }

            public function getArrConfiguracoes(): array
            {
                $arrConfiguracoes = parent::getArrConfiguracoes();
                $arrConfiguracoes['SEI']['RepositorioArquivos'] = '/sem-arquivos-nos-testes';
                return $arrConfiguracoes;
            }
        });
    }

    protected function tearDown(): void
    {
        self::definirEstatico(ConfiguracaoSEI::class, 'instance', null);
        parent::tearDown();
    }

    #[DataProvider('hashesPorTipoDeDocumento')]
    public function testHashVemDoAnexoSoNoDocumentoExterno(string $strStaDocumento, ?string $strNomeAnexo, ?string $strConteudo, ?string $strEsperado): void
    {
        $this->prepararDocumento($strStaDocumento, $strNomeAnexo, $strConteudo);

        $strHash = (new MdPesqTarjaDeteccaoRN())->obterHashConteudo(30);

        self::assertSame($strEsperado, $strHash);
    }

    /** @return iterable<string, array{string, string|null, string|null, string|null}> */
    public static function hashesPorTipoDeDocumento(): iterable
    {
        yield 'e-mail com anexo PDF' => ['A', 'anexo.pdf', self::CONTEUDO, self::MD5_CONTEUDO];
        yield 'e-mail com anexo que não é PDF' => ['A', 'anexo.html', self::CONTEUDO, self::MD5_CONTEUDO];
        yield 'e-mail sem anexo' => ['A', null, self::CONTEUDO, self::MD5_CONTEUDO];
        yield 'documento do editor' => ['I', null, self::CONTEUDO, self::MD5_CONTEUDO];
        yield 'documento externo PDF' => ['X', 'arquivo.pdf', null, self::HASH_ANEXO];
        yield 'documento externo sem arquivo' => ['X', null, null, null];
    }

    #[DataProvider('anexosPdfPorTipoDeDocumento')]
    public function testPossuiAnexoPdfSoNoDocumentoExterno(string $strStaDocumento, ?string $strNomeAnexo, bool $bolEsperado): void
    {
        $this->prepararDocumento($strStaDocumento, $strNomeAnexo, self::CONTEUDO);

        $bolPossui = (new MdPesqTarjaDeteccaoRN())->possuiAnexoPdf(30);

        self::assertSame($bolEsperado, $bolPossui);
    }

    /** @return iterable<string, array{string, string|null, bool}> */
    public static function anexosPdfPorTipoDeDocumento(): iterable
    {
        yield 'e-mail com anexo PDF' => ['A', 'anexo.pdf', false];
        yield 'documento externo PDF' => ['X', 'arquivo.PDF', true];
        yield 'documento externo que não é PDF' => ['X', 'arquivo.docx', false];
        yield 'documento externo sem arquivo' => ['X', null, false];
    }

    #[DataProvider('documentosExternosPdf')]
    public function testOrigemDoDocumentoExternoPdfEOProprioAnexo(string $strNomeAnexo): void
    {
        $this->prepararDocumento('X', $strNomeAnexo, null);

        $arrOrigem = (new MdPesqTarjaDeteccaoRN())->obterArquivoOrigem(30);

        self::assertSame(['/sem-arquivos-nos-testes/2026/01/01/7', 7, self::HASH_ANEXO, false], [$arrOrigem['caminho'], $arrOrigem['id_anexo'], $arrOrigem['hash'], $arrOrigem['temporario']]);
    }

    /** @return iterable<string, array{string}> */
    public static function documentosExternosPdf(): iterable
    {
        yield 'extensão minúscula' => ['arquivo.pdf'];
        yield 'extensão maiúscula' => ['arquivo.PDF'];
    }

    #[DataProvider('emailsComAnexo')]
    public function testOrigemDoEmailPassaPeloGerarPdfDoSei(string $strNomeAnexo): void
    {
        $this->prepararDocumento('A', $strNomeAnexo, self::CONTEUDO);
        // Sem a permissão, o Gerar PDF do SEI recusa a chamada: a recusa prova que a origem não foi o anexo.
        $this->objSessao->negarPermissao('procedimento_gerar_pdf');

        self::capturarInfraException(fn() => (new MdPesqTarjaDeteccaoRN())->obterArquivoOrigem(30));

        self::assertContains('procedimento_gerar_pdf', $this->objSessao->arrRecursosValidados);
    }

    /** @return iterable<string, array{string}> */
    public static function emailsComAnexo(): iterable
    {
        yield 'anexo PDF' => ['anexo.pdf'];
        yield 'anexo que não é PDF' => ['anexo.html'];
    }

    private function prepararDocumento(string $strStaDocumento, ?string $strNomeAnexo, ?string $strConteudo): void
    {
        $this->objBanco->responder('/ FROM documento_conteudo\b/', $strConteudo === null ? [] : [['conteudo' => $strConteudo]]);
        $this->objBanco->responder('/ FROM documento\b/', [self::montarLinha(DocumentoDTO::class, ['IdDocumento' => 30, 'IdProcedimento' => 20, 'StaDocumento' => $strStaDocumento, 'StaProtocoloProtocolo' => $strStaDocumento === 'X' ? 'R' : 'G'])]);
        $this->objBanco->responder('/ FROM unidade\b/', [['sigla' => 'UNI', 'descricao' => 'Unidade']]);
        $this->objBanco->responder('/ FROM anexo\b/', $strNomeAnexo === null ? [] : [['idanexo' => 7, 'nome' => $strNomeAnexo, 'inclusao' => '2026-01-01 10:00:00', 'hash' => self::HASH_ANEXO]]);
    }
}
