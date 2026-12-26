<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once '/opt/sei/web/modulos/peticionamento/PeticionamentoIntegracao.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetTamanhoArquivoRN.php';

/**
 * Verificação XSS do Peticionamento Externo antes da conclusão: texto salvo no editor do Documento Principal e
 * arquivo recebido pelo upload, com o filtro do core (SeiINT::validarXss), e PDF pela ADR-PET-001. O banco e a sessão
 * são test doubles.
 */
#[CoversClass(PeticionamentoIntegracao::class)]
final class PeticionamentoIntegracaoTest extends BaseTest
{
    use UploadExternoHelper;

    private const MSG_EDITOR = 'A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança. Revise o que está inserindo e tente novamente.';
    private const RETORNO_UPLOAD_RECUSADO = "ERRO#A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança no arquivo 'peticao.html'. Revise o que está inserindo e tente novamente.";
    private const RETORNO_NOME_RECUSADO = 'ERRO#A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança. Revise o que está inserindo e tente novamente.';
    private const MSG_CAMPO = 'A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança no texto do campo Especificação. Revise o que está inserindo e tente novamente.';
    private const NOME_UPLOAD = 'upload-teste';
    private const RETORNO_UPLOAD = 'upload-teste#peticao.html#text/html#100#27/10/2026 08:00:00#';
    private const NOME_FORA_DO_DIRETORIO = 'md-pet-xss-fora-do-diretorio.html';
    private const MSG_CONCLUSAO_EDITOR = 'A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança. Revise o que está inserindo e tente novamente.';
    private const HTML_COMUM = '<!DOCTYPE html><html><head><title>Teste</title></head><body><p>Solicito a abertura do processo.</p></body></html>';
    private const HTML_COM_FORM = '<!DOCTYPE html><html><head><title>Teste</title></head><body><form><p>Trecho</p></form></body></html>';
    private const HTML_COM_TERMO_B = '<!DOCTYPE html><html><head><title>Teste</title></head><body><p>Registro: innerHTML</p></body></html>';

    private string $strDiretorio;

    protected function setUp(): void
    {
        parent::setUp();
        $this->strDiretorio = sys_get_temp_dir() . '/md-pet-xss-' . getmypid();
        if (!is_dir($this->strDiretorio)) {
            mkdir($this->strDiretorio);
        }
    }

    protected function tearDown(): void
    {
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', null);
        self::definirEstatico(ConfiguracaoSEI::class, 'instance', null);
        self::definirEstatico(PeticionamentoIntegracao::class, 'bolAceitarPdfNaoLido', true);
        foreach (array_merge(glob($this->strDiretorio . '/*') ?: [], glob(dirname($this->strDiretorio) . '/' . self::NOME_FORA_DO_DIRETORIO) ?: []) as $strArquivo) {
            unlink($strArquivo);
        }
        rmdir($this->strDiretorio);
        $_POST = [];
        self::definirEstatico(PaginaSEIExterna::class, 'instance', null);
        self::definirEstatico(SessaoSEIExterna::class, 'instance', null);
        parent::tearDown();
    }

    // RT-PET-029: aplica a regra do core à representação recebida na conclusão.
    #[DataProvider('nomesInvalidosNaConclusao')]
    public function testConclusaoRecusaNomeDoAnexoComReferenciaNaoAceita(string $strNome): void
    {
        $arrArquivos = ['temp-do-anexo' => $strNome];

        $objValidacao = self::capturarInfraException(fn() => PeticionamentoIntegracao::validarNomesAnexosConclusao($arrArquivos));

        self::assertSame(['Nome do anexo possui caracteres especiais.'], self::listarValidacoes($objValidacao));
    }

    public static function nomesInvalidosNaConclusao(): iterable
    {
        yield 'marca de verificacao' => ['Anexo-&#10004;.pdf'];
        yield 'referencia hexadecimal com ampersand escapado' => ['Anexo-&amp;#x2714;.pdf'];
        yield 'referencia numerica curta nao reconhecida' => ['Anexo-&#39;.pdf'];
        yield 'trata o acento conhecido e detecta a outra referencia' => ['Anexo-a&#769;-&#128512;.pdf'];
    }

    #[DataProvider('nomesAceitosNaConclusao')]
    public function testConclusaoAceitaNomeDoAnexoReconhecidoPeloCore(string $strNome): void
    {
        $arrArquivos = ['temp-do-anexo' => $strNome];

        PeticionamentoIntegracao::validarNomesAnexosConclusao($arrArquivos);

        $this->addToAssertionCount(1);
    }

    public static function nomesAceitosNaConclusao(): iterable
    {
        yield 'nome sem referencia' => ['Anexo_Ação.pdf'];
        yield 'acento combinado reconhecido pelo core' => ['Anexo-A&amp;#769;.pdf'];
        yield 'til reconhecido pelo core' => ['Anexo-n&#771;.pdf'];
        yield 'ampersand com texto comum' => ['A &amp; B.pdf'];
    }

    // Salvar no editor do Documento Principal

    #[DataProvider('conteudosAcusados')]
    public function testEditorRecusaConteudoAcusadoPeloFiltro(string $strNivel, string $strConteudo): void
    {
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', $strNivel);

        $e = self::capturarInfraException(fn() => PeticionamentoIntegracao::validarXssEditor($strConteudo));

        self::assertSame([self::MSG_EDITOR], self::listarValidacoes($e));
    }

    /** @return iterable<string, array{string, string}> */
    public static function conteudosAcusados(): iterable
    {
        yield 'termo da lista básica no nível B' => ['B', '<p>Registro: document.cookie</p>'];
        yield 'tag form no nível A' => ['A', '<p>Registro</p><form><p>Trecho</p></form>'];
        yield 'evento onclick no nível A' => ['A', '<p onclick="">Registro</p>'];
    }

    #[DataProvider('conteudosAceitos')]
    public function testEditorAceitaConteudoQueOFiltroNaoAcusa(string $strNivel, string $strConteudo): void
    {
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', $strNivel);

        PeticionamentoIntegracao::validarXssEditor($strConteudo);

        // Chegar aqui sem exceção é o resultado esperado
        $this->addToAssertionCount(1);
    }

    /** @return iterable<string, array{string, string}> */
    public static function conteudosAceitos(): iterable
    {
        yield 'texto comum no nível B' => ['B', '<p>Solicito a abertura do processo.</p>'];
        yield 'texto comum no nível A' => ['A', '<p>Solicito a abertura do processo.</p>'];
        yield 'termo da lista básica no nível A' => ['A', '<p>Registro: document.cookie</p>'];
        yield 'tag form no nível N' => ['N', '<form><p>Trecho</p></form>'];
    }

    #[DataProvider('errosDaVerificacao')]
    public function testEditorRepassaErroQueNaoEDeConteudo(string $strNivel, string $strErro): void
    {
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', $strNivel);

        $e = self::capturarInfraException(fn() => PeticionamentoIntegracao::validarXssEditor('<p>Registro</p>'));

        self::assertSame($strErro, $e->getMessage());
        self::assertSame([], self::listarValidacoes($e));
    }

    /** @return iterable<string, array{string, string}> */
    public static function errosDaVerificacao(): iterable
    {
        yield 'nível de verificação inválido' => ['X', 'Nível de verificação de XSS inválido [X].'];
    }

    // Campo informado pelo usuário (ADR-PET-005)

    #[DataProvider('camposAcusados')]
    public function testCampoRegistraValidacaoComORotuloQuandoOFiltroAcusa(string $strNivel, string $strValor): void
    {
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', $strNivel);
        $objInfraException = new InfraException();

        PeticionamentoIntegracao::validarXssCampo($strValor, 'Especificação', $objInfraException);

        self::assertSame([self::MSG_CAMPO], self::listarValidacoes($objInfraException));
    }

    /** @return iterable<string, array{string, string}> */
    public static function camposAcusados(): iterable
    {
        yield 'tag script no nível A' => ['A', '<script>alert(1)</script>'];
        yield 'imagem com onerror no nível A' => ['A', '<img src=x onerror=alert(1)>'];
        yield 'termo da lista básica no nível B' => ['B', 'Registro: innerHTML'];
    }

    #[DataProvider('camposAceitos')]
    public function testCampoNaoRegistraValidacaoQuandoOFiltroNaoAcusa(string $strNivel, ?string $strValor): void
    {
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', $strNivel);
        $objInfraException = new InfraException();

        PeticionamentoIntegracao::validarXssCampo($strValor, 'Especificação', $objInfraException);

        self::assertSame([], self::listarValidacoes($objInfraException));
    }

    /** @return iterable<string, array{string, string|null}> */
    public static function camposAceitos(): iterable
    {
        yield 'texto com & e sinais de comparação no nível A' => ['A', 'A & B Ltda, 5 < 6 e 7 > 3'];
        yield 'texto com termo da lista básica no nível A' => ['A', 'Registro: innerHTML'];
        yield 'tag script no nível N' => ['N', '<script>alert(1)</script>'];
        yield 'valor nulo' => ['A', null];
        yield 'valor vazio' => ['A', ''];
    }

    // RF-PET-031: motivo da revogação ou da renúncia antes da assinatura.

    private const MSG_COMPLEMENTO = 'A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança no texto do campo Complemento do Tipo de Documento. Revise o que está inserindo e tente novamente.';

    #[DataProvider('complementosXss')]
    public function testComplementoUsaFiltroDoCoreEAmesmaMensagem(string $strNivel, ?string $strValor, bool $bolRecusado, array $arrMensagens): void
    {
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', $strNivel);
        $objInfraException = new InfraException();

        $bolResultado = PeticionamentoIntegracao::validarXssComplemento($strValor, $objInfraException);

        self::assertSame($bolRecusado, $bolResultado);
        self::assertSame($arrMensagens, self::listarValidacoes($objInfraException));
    }

    public static function complementosXss(): iterable
    {
        yield 'termo bloqueado no nível B' => ['B', 'texto com setRequestHeader problema', true, [self::MSG_COMPLEMENTO]];
        yield 'script bloqueado no nível A' => ['A', '<script>alert(1)</script>', true, [self::MSG_COMPLEMENTO]];
        yield 'texto comum no nível B' => ['B', 'texto sem problema', false, []];
        yield 'comparações no nível A' => ['A', 'A & B, 5 < 6 e 7 > 3', false, []];
        yield 'termo básico permitido no nível A' => ['A', 'texto com setRequestHeader problema', false, []];
        yield 'script permitido no nível N' => ['N', '<script>alert(1)</script>', false, []];
        yield 'valor vazio' => ['B', '', false, []];
        yield 'valor ausente' => ['B', null, false, []];
    }

    #[DataProvider('errosDaVerificacao')]
    public function testComplementoRepassaErroTecnicoDoFiltro(string $strNivel, string $strErro): void
    {
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', $strNivel);
        $objInfraException = new InfraException();

        $e = self::capturarInfraException(fn() => PeticionamentoIntegracao::validarXssComplemento('texto sem problema', $objInfraException));

        self::assertSame($strErro, $e->getMessage());
        self::assertSame([], self::listarValidacoes($objInfraException));
    }

    // RT-PET-024: complemento com caractere que o SEI não aceita ou maior que o Nome na Árvore do documento.

    private const MSG_COMPLEMENTO_CARACTERE = 'O campo "Complemento do Tipo de Documento" contém caracteres que o SEI não aceita. Tente digitar em vez de copiar e colar.';
    private const MSG_COMPLEMENTO_TAMANHO = 'Complemento do Tipo de Documento possui tamanho superior a 50 caracteres.';

    #[DataProvider('complementosDoNomeNaArvore')]
    public function testComplementoRecusaCaractereNaoAceitoETamanhoAcimaDoNomeNaArvore(string $strComplemento, array $arrMensagens): void
    {
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', 'B');
        $objInfraException = new InfraException();

        $bolComplementoRecusado = PeticionamentoIntegracao::validarXssComplemento($strComplemento, $objInfraException);

        self::assertSame($arrMensagens !== [], $bolComplementoRecusado);
        self::assertSame($arrMensagens, self::listarValidacoes($objInfraException));
    }

    public static function complementosDoNomeNaArvore(): iterable
    {
        yield 'acento separado da letra, como vem de PDF' => ['Procurac&#807;a&#771;o e alterac&#807;a&#771;o contratual 26', [self::MSG_COMPLEMENTO_CARACTERE]];
        yield 'espaço de largura zero' => ['Contrato&#8203;Social consolidado', [self::MSG_COMPLEMENTO_CARACTERE]];
        yield 'emoji' => ['Documento do sócio &#9989; ok', [self::MSG_COMPLEMENTO_CARACTERE]];
        yield 'caractere não aceito em texto acima do tamanho' => [str_repeat('a', 60) . '&#9989;', [self::MSG_COMPLEMENTO_CARACTERE]];
        yield 'referência numérica de caractere do Latin-1' => ['Contrato d&#39;água', []];
        yield 'texto acentuado digitado' => ['Procuração e alteração contratual 26', []];
        yield 'aspas curvas e travessão curto do Word' => ["Ata \x93AGE 2026\x94 \x96 versão final", []];
        yield 'tamanho do Nome na Árvore' => [str_repeat('a', 50), []];
        yield 'tamanho do Nome na Árvore com espaços nas pontas' => [' ' . str_repeat('a', 50) . ' ', []];
        yield 'um caractere acima do Nome na Árvore' => [str_repeat('a', 51), [self::MSG_COMPLEMENTO_TAMANHO]];
    }

    #[DataProvider('camposUploadExterno')]
    public function testUploadExternoRecusaComplementoComCaractereNaoAceitoAntesDoArquivo(string $strCampoArquivo, string $strCampoComplemento): void
    {
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', 'B');
        $_POST = [$strCampoComplemento => 'Procurac&#807;a&#771;o e alterac&#807;a&#771;o contratual 26'];
        self::configurarPaginaDeUploadExterno();

        $strRetornoUpload = PeticionamentoIntegracao::processarUploadExterno($strCampoArquivo, false, $strCampoComplemento);

        self::assertSame('ERRO#' . self::MSG_COMPLEMENTO_CARACTERE, $strRetornoUpload);
    }

    // RT-PET-026: arquivo carregado que não está mais na área temporária na conclusão.

    private const MSG_ARQUIVO_INDISPONIVEL = 'Entre o carregamento dos arquivos e a conclusão passou-se muito tempo e o arquivo carregado não está mais disponível para concluir o Peticionamento. Feche essa janela e repita o procedimento do início.';

    #[DataProvider('arquivosDaConclusao')]
    public function testConclusaoRecusaArquivoQueNaoEstaMaisNaAreaTemporaria(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        foreach ($preparar['arquivos_gravados'] as $strNomeGravado) {
            file_put_contents($this->strDiretorio . '/' . $strNomeGravado, 'conteudo');
        }
        if ($preparar['arquivo_fora_do_diretorio']) {
            file_put_contents(dirname($this->strDiretorio) . '/' . self::NOME_FORA_DO_DIRETORIO, 'conteudo');
        }
        // A sessão enviou todos os arquivos da lista; aqui só varia a presença na área temporária
        self::registrarUploadExterno(...array_map('strval', array_keys($preparar['arquivos_da_lista'])));

        // Act
        $arrValidacoes = [];
        try {
            PeticionamentoIntegracao::validarArquivosDisponiveisConclusao($preparar['arquivos_da_lista'], $this->strDiretorio);
        } catch (InfraException $objInfraException) {
            $arrValidacoes = self::listarValidacoes($objInfraException);
        }

        // Assert
        self::assertSame($resultadoEsperado['validacoes'], $arrValidacoes);
    }

    public static function arquivosDaConclusao(): iterable
    {
        yield 'arquivo_carregado_presente' => [
            ['arquivos_gravados' => ['tmp-ato'], 'arquivo_fora_do_diretorio' => false, 'arquivos_da_lista' => ['tmp-ato' => 'Contrato.pdf']],
            ['validacoes' => []],
        ];
        yield 'lista_sem_arquivos' => [
            ['arquivos_gravados' => [], 'arquivo_fora_do_diretorio' => false, 'arquivos_da_lista' => []],
            ['validacoes' => []],
        ];
        yield 'arquivo_apagado_pela_limpeza_da_area_temporaria' => [
            ['arquivos_gravados' => [], 'arquivo_fora_do_diretorio' => false, 'arquivos_da_lista' => ['tmp-ato' => 'Contrato.pdf']],
            ['validacoes' => [self::MSG_ARQUIVO_INDISPONIVEL]],
        ];
        yield 'segundo_arquivo_apagado_e_primeiro_presente' => [
            ['arquivos_gravados' => ['tmp-ato'], 'arquivo_fora_do_diretorio' => false, 'arquivos_da_lista' => ['tmp-ato' => 'Contrato.pdf', 'tmp-rg' => 'Identidade.pdf']],
            ['validacoes' => [self::MSG_ARQUIVO_INDISPONIVEL]],
        ];
        yield 'arquivo_fora_da_area_temporaria' => [
            ['arquivos_gravados' => [], 'arquivo_fora_do_diretorio' => true, 'arquivos_da_lista' => ['../' . self::NOME_FORA_DO_DIRETORIO => 'Contrato.html']],
            ['validacoes' => [self::MSG_ARQUIVO_INDISPONIVEL]],
        ];
        yield 'nome_temporario_vazio' => [
            ['arquivos_gravados' => [], 'arquivo_fora_do_diretorio' => false, 'arquivos_da_lista' => ['' => 'Contrato.pdf']],
            ['validacoes' => [self::MSG_ARQUIVO_INDISPONIVEL]],
        ];
    }

    /**
     * RT-PET-042: na conclusão, o arquivo que está na área temporária mas não foi enviado pela sessão externa é recusado,
     * com a mesma mensagem do arquivo indisponível, para não indicar que o arquivo de outra pessoa existe.
     *
     * @param array{arquivos_da_sessao: list<string>} $preparar
     * @param array{validacoes: list<string>} $resultadoEsperado
     */
    #[DataProvider('arquivosDaConclusaoPorSessao')]
    public function testConclusaoRecusaArquivoQueASessaoExternaNaoEnviou(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        file_put_contents($this->strDiretorio . '/tmp-ato', 'conteudo');
        file_put_contents($this->strDiretorio . '/tmp-rg', 'conteudo');
        self::registrarUploadExterno(...$preparar['arquivos_da_sessao']);

        // Act
        $arrValidacoes = [];
        try {
            PeticionamentoIntegracao::validarArquivosDisponiveisConclusao(['tmp-ato' => 'Contrato.pdf', 'tmp-rg' => 'Identidade.pdf'], $this->strDiretorio);
        } catch (InfraException $objInfraException) {
            $arrValidacoes = self::listarValidacoes($objInfraException);
        }

        // Assert
        self::assertSame($resultadoEsperado['validacoes'], $arrValidacoes);
    }

    /** @return iterable<string, array{preparar: array{arquivos_da_sessao: list<string>}, resultadoEsperado: array{validacoes: list<string>}}> */
    public static function arquivosDaConclusaoPorSessao(): iterable
    {
        yield 'os dois arquivos enviados pela propria sessao' => [
            'preparar' => ['arquivos_da_sessao' => ['tmp-ato', 'tmp-rg']],
            'resultadoEsperado' => ['validacoes' => []],
        ];
        yield 'um arquivo enviado por outra sessao' => [
            'preparar' => ['arquivos_da_sessao' => ['tmp-ato']],
            'resultadoEsperado' => ['validacoes' => [self::MSG_ARQUIVO_INDISPONIVEL]],
        ];
        yield 'os dois arquivos enviados por outra sessao' => [
            'preparar' => ['arquivos_da_sessao' => []],
            'resultadoEsperado' => ['validacoes' => [self::MSG_ARQUIVO_INDISPONIVEL]],
        ];
    }

    /**
     * RT-PET-040 e RT-PET-042: o nome com caminho é recusado mesmo que esteja na lista da sessão, como defesa caso a lista
     * passe a guardar nome vindo do navegador. O nome base registrado continua aceito.
     *
     * @param array{nome: string, arquivo: string} $preparar
     * @param array{aceito: bool, arquivo_preservado: bool} $resultadoEsperado
     */
    #[DataProvider('nomesRegistradosPorFormato')]
    public function testNomeComCaminhoERecusadoMesmoRegistradoNaSessao(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $strArquivo = $this->strDiretorio . '/' . $preparar['arquivo'];
        file_put_contents($strArquivo, 'conteudo');
        self::registrarUploadExterno($preparar['nome']);

        // Act
        $bolAceito = PeticionamentoIntegracao::isArquivoUploadExternoRegistrado($preparar['nome']);
        PeticionamentoIntegracao::removerArquivoUploadExterno($preparar['nome'], $this->strDiretorio);

        // Assert
        self::assertSame($resultadoEsperado, ['aceito' => $bolAceito, 'arquivo_preservado' => is_file($strArquivo)]);
    }

    /** @return iterable<string, array{preparar: array{nome: string, arquivo: string}, resultadoEsperado: array{aceito: bool, arquivo_preservado: bool}}> */
    public static function nomesRegistradosPorFormato(): iterable
    {
        yield 'nome base registrado' => [
            'preparar' => ['nome' => 'tmp-ato', 'arquivo' => 'tmp-ato'],
            'resultadoEsperado' => ['aceito' => true, 'arquivo_preservado' => false],
        ];
        yield 'nome com salto de pasta registrado' => [
            'preparar' => ['nome' => '../' . self::NOME_FORA_DO_DIRETORIO, 'arquivo' => '../' . self::NOME_FORA_DO_DIRETORIO],
            'resultadoEsperado' => ['aceito' => false, 'arquivo_preservado' => true],
        ];
    }

    /**
     * RT-PET-042: o upload externo aceito fica registrado na sessão externa; o upload recusado não.
     *
     * @param array{conteudo: string|null} $preparar
     * @param array{registrado: bool} $resultadoEsperado
     */
    #[DataProvider('uploadsExternosPorResultado')]
    public function testUploadExternoRegistraNaSessaoSoOArquivoAceito(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', 'B');
        $this->responderLimiteDoPdfEmUmMb();
        self::definirEstatico(PaginaSEIExterna::class, 'instance', new class($preparar['conteudo']) extends PaginaSEIExterna {
            public function __construct(private ?string $strConteudo) {}
            public function processarUpload($strCampoArquivo, $strDirUpload, $bolArquivoTemporarioIdentificado = true, $bolFileInfo = false)
            {
                if ($this->strConteudo === null) {
                    echo 'ERRO#upload simulado';
                    return;
                }
                file_put_contents($strDirUpload . '/upload-teste', $this->strConteudo);
                echo 'upload-teste#anexo.txt#text/plain#100#27/10/2026 08:00:00#';
            }
        });

        // Act
        PeticionamentoIntegracao::processarUploadExterno('fileArquivo', false, null, $this->strDiretorio);

        // Assert
        self::assertSame($resultadoEsperado['registrado'], PeticionamentoIntegracao::isArquivoUploadExternoRegistrado(self::NOME_UPLOAD));
    }

    /**
     * As ações Ajax externas de remoção de upload leem hdnTbDocumento como texto, a tabela, ou lista de textos, a linha;
     * outro formato não chega à remoção, e o arquivo continua na lista da sessão.
     *
     * @param array{acao: string, hdnTbDocumento: mixed} $preparar
     * @param array{registrado_depois: bool} $resultadoEsperado
     */
    #[DataProvider('postsDeRemocaoDeUpload')]
    public function testRemocaoDeUploadAceitaSoTextoOuListaDeTextos(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        self::definirEstatico(PaginaSEIExterna::class, 'instance', (new ReflectionClass(PaginaSEIExterna::class))->newInstanceWithoutConstructor());
        self::registrarUploadExterno('tmp-remocao');
        $_POST = ['hdnTbDocumento' => $preparar['hdnTbDocumento']];

        // Act
        (new PeticionamentoIntegracao())->processarControladorAjaxExterno($preparar['acao']);

        // Assert
        self::assertSame($resultadoEsperado['registrado_depois'], PeticionamentoIntegracao::isArquivoUploadExternoRegistrado('tmp-remocao'));
    }

    /** @return iterable<string, array{preparar: array{acao: string, hdnTbDocumento: mixed}, resultadoEsperado: array{registrado_depois: bool}}> */
    public static function postsDeRemocaoDeUpload(): iterable
    {
        $arrLinhaProcessoNovo = array_fill(0, 13, '');
        $arrLinhaProcessoNovo[8] = 'tmp-remocao';
        $arrLinhaIntercorrente = array_fill(0, 15, '');
        $arrLinhaIntercorrente[7] = 'tmp-remocao';

        yield 'linha do processo novo' => [
            'preparar' => ['acao' => 'md_pet_usu_ext_remover_upload_arquivo', 'hdnTbDocumento' => $arrLinhaProcessoNovo],
            'resultadoEsperado' => ['registrado_depois' => false],
        ];
        yield 'linha do processo novo com item que nao e texto' => [
            'preparar' => ['acao' => 'md_pet_usu_ext_remover_upload_arquivo', 'hdnTbDocumento' => array_replace($arrLinhaProcessoNovo, [8 => ['tmp-remocao']])],
            'resultadoEsperado' => ['registrado_depois' => true],
        ];
        yield 'tabela do intercorrente' => [
            'preparar' => ['acao' => 'md_pet_intercorrente_usu_ext_remover_upload_arquivo', 'hdnTbDocumento' => implode("\xB1", $arrLinhaIntercorrente)],
            'resultadoEsperado' => ['registrado_depois' => false],
        ];
        yield 'linha do intercorrente com item que nao e texto' => [
            'preparar' => ['acao' => 'md_pet_intercorrente_usu_ext_remover_upload_arquivo', 'hdnTbDocumento' => array_replace($arrLinhaIntercorrente, [7 => ['tmp-remocao']])],
            'resultadoEsperado' => ['registrado_depois' => true],
        ];
    }

    /** @return iterable<string, array{preparar: array{conteudo: string|null}, resultadoEsperado: array{registrado: bool}}> */
    public static function uploadsExternosPorResultado(): iterable
    {
        yield 'upload aceito' => [
            'preparar' => ['conteudo' => 'Conteudo do anexo.'],
            'resultadoEsperado' => ['registrado' => true],
        ];
        yield 'upload recusado' => [
            'preparar' => ['conteudo' => null],
            'resultadoEsperado' => ['registrado' => false],
        ];
    }

    #[DataProvider('camposUploadExterno')]
    public function testUploadExternoRecusaComplementoAntesDoArquivo(string $strArquivo, string $strCampo): void
    {
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', 'B');
        $_POST = [$strCampo => 'texto com setRequestHeader problema'];
        self::configurarPaginaDeUploadExterno();

        $strRetorno = PeticionamentoIntegracao::processarUploadExterno($strArquivo, false, $strCampo);

        self::assertSame('ERRO#' . self::MSG_COMPLEMENTO, $strRetorno);
    }

    public static function camposUploadExterno(): iterable
    {
        yield 'documento principal' => ['fileArquivoPrincipal', 'complementoPrincipal'];
        yield 'documento essencial' => ['fileArquivoEssencial', 'complementoEssencial'];
        yield 'documento complementar' => ['fileArquivoComplementar', 'complementoComplementar'];
        yield 'intercorrente, resposta e vinculação' => ['fileArquivo', 'txtComplementoTipoDocumento'];
    }

    #[DataProvider('camposUploadExterno')]
    public function testUploadExternoInterrompeComComplementoNaoInformado(string $strArquivo, string $strCampo): void
    {
        $_POST = [];
        self::configurarPaginaDeUploadExterno();

        $e = self::capturarInfraException(fn() => PeticionamentoIntegracao::processarUploadExterno($strArquivo, false, $strCampo));

        self::assertSame('Complemento do tipo de documento não informado ou inválido.', $e->getMessage());
    }

    private static function configurarPaginaDeUploadExterno(): void
    {
        self::definirEstatico(PaginaSEIExterna::class, 'instance', new class extends PaginaSEIExterna {
            public function __construct() {}
            public function processarUpload($strCampoArquivo, $strDirUpload, $bolArquivoTemporarioIdentificado = true, $bolFileInfo = false)
            {
                echo 'ERRO#upload simulado';
            }
        });
    }

    #[DataProvider('textosAjax')]
    public function testValidacaoAntecipadaConsultaFiltroDoCore(string $strNivel, string $strTexto, string $strResultado): void
    {
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', $strNivel);
        $strTextoUtf8 = mb_convert_encoding($strTexto, 'UTF-8', 'ISO-8859-1');

        $strResposta = PeticionamentoIntegracao::consultarXssTextoAjax($strTextoUtf8);

        self::assertSame($strResultado, $strResposta);
    }

    public static function textosAjax(): iterable
    {
        yield 'termo bloqueado no nível B' => ['B', 'texto com setRequestHeader problema', 'RECUSADO'];
        yield 'script bloqueado no nível A' => ['A', '<script>alert(1)</script>', 'RECUSADO'];
        yield 'texto comum no nível B' => ['B', 'texto sem problema', 'OK'];
        yield 'texto com acentuação no nível B' => ['B', 'Não manter a procuração', 'OK'];
        yield 'termo básico permitido no nível A' => ['A', 'texto com setRequestHeader problema', 'OK'];
        yield 'script permitido no nível N' => ['N', '<script>alert(1)</script>', 'OK'];
    }

    #[DataProvider('textosAjaxInvalidos')]
    public function testValidacaoAntecipadaInterrompeEntradaInvalida($mixTexto): void
    {
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', 'B');

        $e = self::capturarInfraException(fn() => PeticionamentoIntegracao::consultarXssTextoAjax($mixTexto));

        self::assertSame([], self::listarValidacoes($e));
        self::assertStringContainsString('inválido', $e->getMessage());
    }

    public static function textosAjaxInvalidos(): iterable
    {
        yield 'array' => [['texto']];
        yield 'UTF-8 inválido' => ["\xFF"];
    }

    #[DataProvider('errosDaVerificacao')]
    public function testValidacaoAntecipadaRepassaErroTecnicoDoFiltro(string $strNivel, string $strErro): void
    {
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', $strNivel);

        $e = self::capturarInfraException(fn() => PeticionamentoIntegracao::consultarXssTextoAjax('texto sem problema'));

        self::assertSame($strErro, $e->getMessage());
    }

    #[DataProvider('rotulosDeCampo')]
    public function testCampoPreservaRotuloNaMensagem(string $strRotulo, string $strEsperado): void
    {
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', 'B');
        $objInfraException = new InfraException();

        PeticionamentoIntegracao::validarXssCampo('texto com setRequestHeader problema', $strRotulo, $objInfraException);

        self::assertSame([$strEsperado], self::listarValidacoes($objInfraException));
    }

    public static function rotulosDeCampo(): iterable
    {
        yield 'rótulo com marcação' => [
            '<img src=x onerror=alert(1)>',
            'A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança no texto do campo <img src=x onerror=alert(1)>. Revise o que está inserindo e tente novamente.',
        ];
        yield 'rotulo com aspas' => [
            '"Nome do Servidor"',
            'A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança no texto do campo "Nome do Servidor". Revise o que está inserindo e tente novamente.',
        ];
    }

    #[DataProvider('textosUnicodeAjax')]
    public function testValidacaoAntecipadaPreservaCaracteresForaDeLatin1(string $strTexto, string $strEsperado): void
    {
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', 'B');

        $strResposta = PeticionamentoIntegracao::consultarXssTextoAjax($strTexto);

        self::assertSame($strEsperado, $strResposta);
    }

    public static function textosUnicodeAjax(): iterable
    {
        yield 'emoji em texto permitido' => ["texto \xF0\x9F\x98\x80", 'OK'];
        yield 'emoji com termo bloqueado' => ["texto \xF0\x9F\x98\x80 setRequestHeader", 'RECUSADO'];
    }

    #[DataProvider('listasAjax')]
    public function testValidacaoAntecipadaConsultaCadaTextoDaLista(string $strNivel, array $arrTextos, string $strEsperado): void
    {
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', $strNivel);

        $strResposta = PeticionamentoIntegracao::consultarXssTextosAjax($arrTextos);

        self::assertSame($strEsperado, $strResposta);
    }

    public static function listasAjax(): iterable
    {
        yield 'segundo campo bloqueado no nível B' => ['B', ['texto sem problema', 'texto com setRequestHeader problema'], 'RECUSADO'];
        yield 'texto comum no nível B' => ['B', ['texto sem problema', 'outro texto'], 'OK'];
        yield 'termo permitido no nível N' => ['N', ['texto com setRequestHeader problema'], 'OK'];
        yield 'script bloqueado no nível A' => ['A', ['<script>alert(1)</script>'], 'RECUSADO'];
    }

    #[DataProvider('listasAjaxInvalidas')]
    public function testValidacaoAntecipadaRecusaListaInvalida($mixTextos): void
    {
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', 'B');

        $e = self::capturarInfraException(fn() => PeticionamentoIntegracao::consultarXssTextosAjax($mixTextos));

        self::assertSame([], self::listarValidacoes($e));
        self::assertStringContainsString('inválid', $e->getMessage());
    }

    public static function listasAjaxInvalidas(): iterable
    {
        yield 'não é uma lista' => ['texto'];
        yield 'lista vazia' => [[]];
        yield 'elemento não textual' => [['texto', ['outro']]];
        yield 'lista maior que o limite' => [array_fill(0, 33, 'texto')];
    }

    #[DataProvider('motivosProcuracao')]
    public function testMotivoProcuracaoRecusaSomenteConteudoAcusado(string $strNivel, string $strMotivo, array $arrMensagens): void
    {
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', $strNivel);
        $arrResultado = [];

        try {
            PeticionamentoIntegracao::validarXssMotivoProcuracao($strMotivo);
        } catch (InfraException $e) {
            $arrResultado = self::listarValidacoes($e);
        }

        self::assertSame($arrMensagens, $arrResultado);
    }

    public static function motivosProcuracao(): iterable
    {
        $strMensagem = substr(self::RETORNO_NOME_RECUSADO, 5);
        yield 'motivo com setRequestHeader no nível B' => ['B', 'Eu não quero mais setRequestHeader na minha vida', [$strMensagem]];
        yield 'motivo com script no nível A' => ['A', '<script>alert(1)</script>', [$strMensagem]];
        yield 'motivo com evento no nível A' => ['A', '<img src=x onerror=alert(1)>', [$strMensagem]];
        yield 'motivo comum no nível B' => ['B', 'Não quero manter a procuração.', []];
        yield 'motivo com sinais de comparação no nível A' => ['A', 'A & B, 5 < 6 e 7 > 3', []];
        yield 'termo básico no nível A' => ['A', 'Eu não quero mais setRequestHeader na minha vida', []];
        yield 'motivo com script no nível N' => ['N', '<script>alert(1)</script>', []];
    }

    #[DataProvider('errosDaVerificacao')]
    public function testMotivoProcuracaoRepassaErroQueNaoEDeConteudo(string $strNivel, string $strErro): void
    {
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', $strNivel);

        $e = self::capturarInfraException(fn() => PeticionamentoIntegracao::validarXssMotivoProcuracao('Motivo comum.'));

        self::assertSame($strErro, $e->getMessage());
        self::assertSame([], self::listarValidacoes($e));
    }

    #[DataProvider('camposAcusados')]
    public function testFormularioLegadoRegistraRecusaSemChamarGetNomeEstaticamente(string $strNivel, string $strValor): void
    {
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', $strNivel);
        $objInfraException = new InfraException();

        $bolRecusado = PeticionamentoIntegracao::validarXssFormulario(['txtNome' => $strValor], ['txtNome' => 'Nome Completo'], $objInfraException);

        self::assertTrue($bolRecusado);
        self::assertSame(['A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança no texto do campo Nome Completo. Revise o que está inserindo e tente novamente.'], self::listarValidacoes($objInfraException));
    }

    #[DataProvider('formulariosComCamposAninhados')]
    public function testFormularioLegadoValidaCamposAninhadosSemEstouro(array $arrPost, array $arrRotulos, bool $bolEsperado, array $arrEsperado): void
    {
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', 'B');
        $objInfraException = new InfraException();

        $bolRecusado = PeticionamentoIntegracao::validarXssFormulario($arrPost, $arrRotulos, $objInfraException);

        self::assertSame($bolEsperado, $bolRecusado);
        self::assertSame($arrEsperado, self::listarValidacoes($objInfraException));
    }

    public static function formulariosComCamposAninhados(): iterable
    {
        yield 'campo aninhado com rótulo' => [
            ['txtNome' => ['texto sem problema', 'texto com setRequestHeader problema']],
            ['txtNome' => 'Nome Completo'],
            true,
            ['A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança no texto do campo Nome Completo. Revise o que está inserindo e tente novamente.'],
        ];
        yield 'campo sem rótulo' => [
            ['outro' => 'texto com setRequestHeader problema'],
            [],
            true,
            ['A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança. Revise o que está inserindo e tente novamente.'],
        ];
        yield 'campos permitidos' => [['txtNome' => ['texto sem problema']], ['txtNome' => 'Nome Completo'], false, []];
    }

    // Upload de documento externo

    #[DataProvider('arquivosAcusados')]
    public function testUploadRecusaHtmlAcusadoEApagaOArquivo(string $strNivel, string $strConteudo): void
    {
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', $strNivel);
        $strArquivo = $this->strDiretorio . '/' . self::NOME_UPLOAD;
        file_put_contents($strArquivo, $strConteudo);

        $strRetorno = PeticionamentoIntegracao::validarXssUpload(self::RETORNO_UPLOAD, $this->strDiretorio);

        self::assertSame(self::RETORNO_UPLOAD_RECUSADO, $strRetorno);
        self::assertFileDoesNotExist($strArquivo);
    }

    /** @return iterable<string, array{string, string}> */
    public static function arquivosAcusados(): iterable
    {
        yield 'HTML com termo da lista básica no nível B' => ['B', '<!DOCTYPE html><html><head><title>Teste</title></head><body><p>Registro: document.cookie</p></body></html>'];
        yield 'HTML com tag form no nível A' => ['A', '<!DOCTYPE html><html><head><title>Teste</title></head><body><form><p>Trecho</p></form></body></html>'];
    }

    #[DataProvider('arquivosAceitos')]
    public function testUploadAceitaArquivoQueOFiltroNaoAcusa(string $strNivel, string $strConteudo): void
    {
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', $strNivel);
        $strArquivo = $this->strDiretorio . '/' . self::NOME_UPLOAD;
        file_put_contents($strArquivo, $strConteudo);

        $strRetorno = PeticionamentoIntegracao::validarXssUpload(self::RETORNO_UPLOAD, $this->strDiretorio);

        self::assertSame(self::RETORNO_UPLOAD, $strRetorno);
        self::assertFileExists($strArquivo);
    }

    /** @return iterable<string, array{string, string}> */
    public static function arquivosAceitos(): iterable
    {
        yield 'HTML comum no nível A' => ['A', '<!DOCTYPE html><html><head><title>Teste</title></head><body><p>Solicito a abertura do processo.</p></body></html>'];
        yield 'HTML comum no nível B' => ['B', '<!DOCTYPE html><html><head><title>Teste</title></head><body><p>Solicito a abertura do processo.</p></body></html>'];
        yield 'texto simples com termo da lista básica no nível B' => ['B', 'Registro: document.cookie'];
        yield 'HTML com tag form no nível N' => ['N', '<!DOCTYPE html><html><head><title>Teste</title></head><body><form><p>Trecho</p></form></body></html>'];
    }

    #[DataProvider('errosDoUpload')]
    public function testUploadDevolveOErroDoCore(string $strRetornoUpload): void
    {
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', 'A');

        $strRetorno = PeticionamentoIntegracao::validarXssUpload($strRetornoUpload, $this->strDiretorio);

        self::assertSame($strRetornoUpload, $strRetorno);
    }

    /** @return iterable<string, array{string}> */
    public static function errosDoUpload(): iterable
    {
        yield 'extensão não permitida' => ['ERRO#Extensão de arquivo não permitida.'];
        yield 'erro técnico do upload' => ['ERRO# Erro movendo arquivo para o diretório de upload.'];
    }

    // Nome original do arquivo no upload (ADR-PET-005)

    #[DataProvider('nomesComCaracteresEspeciais')]
    public function testUploadComNomeEspecialUsaMensagemSegura(string $strNome): void
    {
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', 'B');
        $strArquivo = $this->strDiretorio . '/' . self::NOME_UPLOAD;
        file_put_contents($strArquivo, self::HTML_COM_TERMO_B);

        $strRetorno = PeticionamentoIntegracao::validarXssUpload(self::montarRetornoUpload($strNome), $this->strDiretorio);

        self::assertSame(self::RETORNO_NOME_RECUSADO, $strRetorno);
        self::assertFileDoesNotExist($strArquivo);
    }

    public static function nomesComCaracteresEspeciais(): iterable
    {
        yield 'marcação HTML' => ['<img src=x onerror=alert(1)>.html'];
        yield 'separador do retorno' => ['arquivo#anexo.html'];
        yield 'e comercial' => ['contrato & anexo.html'];
    }

    #[DataProvider('nomesAcusados')]
    public function testUploadRecusaNomeAcusadoEApagaOArquivo(string $strNivel, string $strNome): void
    {
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', $strNivel);
        $strArquivo = $this->strDiretorio . '/' . self::NOME_UPLOAD;
        file_put_contents($strArquivo, 'Solicito a abertura do processo.');

        $strRetorno = PeticionamentoIntegracao::validarXssUpload(self::montarRetornoUpload($strNome), $this->strDiretorio);

        self::assertSame(self::RETORNO_NOME_RECUSADO, $strRetorno);
        self::assertFileDoesNotExist($strArquivo);
    }

    /** @return iterable<string, array{string, string}> */
    public static function nomesAcusados(): iterable
    {
        yield 'tag script no nível A' => ['A', '<script>alert(1)</script>.txt'];
        yield 'imagem com onerror no nível A' => ['A', '<img src=x onerror=alert(1)>.txt'];
        yield 'termo da lista básica no nível B' => ['B', 'innerHTML.txt'];
    }

    #[DataProvider('nomesAceitos')]
    public function testUploadAceitaNomeQueOFiltroNaoAcusa(string $strNivel, string $strNome): void
    {
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', $strNivel);
        $strArquivo = $this->strDiretorio . '/' . self::NOME_UPLOAD;
        file_put_contents($strArquivo, 'Solicito a abertura do processo.');

        $strRetorno = PeticionamentoIntegracao::validarXssUpload(self::montarRetornoUpload($strNome), $this->strDiretorio);

        self::assertSame(self::montarRetornoUpload($strNome), $strRetorno);
        self::assertFileExists($strArquivo);
    }

    /** @return iterable<string, array{string, string}> */
    public static function nomesAceitos(): iterable
    {
        yield 'nome com & e sinais de comparação no nível A' => ['A', 'Contrato & Anexo <2026>.txt'];
        yield 'nome com termo da lista básica no nível A' => ['A', 'innerHTML.txt'];
        yield 'nome com tag script no nível N' => ['N', '<script>alert(1)</script>.txt'];
    }

    #[DataProvider('nomesInvalidosNaConclusao')]
    public function testUploadRecusaReferenciaLiteralEApagaArquivoTemporario(string $strNome): void
    {
        $this->responderLimiteDoPdfEmUmMb();
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', 'N');
        $strArquivo = $this->strDiretorio . '/' . self::NOME_UPLOAD;
        file_put_contents($strArquivo, 'Conteudo do anexo.');

        $strRetorno = PeticionamentoIntegracao::validarArquivoUpload(self::montarRetornoUpload($strNome), $this->strDiretorio);

        self::assertSame('ERRO#Nome do anexo possui caracteres especiais.', $strRetorno);
        self::assertFileDoesNotExist($strArquivo);
    }

    // Upload de PDF (ADR-PET-001)

    #[DataProvider('pdfsRecusados')]
    public function testUploadRecusaPdfNaoPermitidoEApagaOArquivo(string $strNivel, string $strPdf): void
    {
        self::definirNivelXss($strNivel);
        $strArquivo = $this->strDiretorio . '/' . self::NOME_UPLOAD;
        file_put_contents($strArquivo, $strPdf);

        $strRetorno = PeticionamentoIntegracao::validarXssUpload(self::RETORNO_UPLOAD, $this->strDiretorio);

        self::assertSame(self::RETORNO_UPLOAD_RECUSADO, $strRetorno);
        self::assertFileDoesNotExist($strArquivo);
    }

    /** @return iterable<string, array{string, string}> */
    public static function pdfsRecusados(): iterable
    {
        yield 'texto com termo da lista básica no nível B' => ['B', self::montarPdf('Registro: document.cookie')];
        yield 'texto com tag form no nível A' => ['A', self::montarPdf('<form><p>Trecho</p></form>')];
        yield 'JavaScript em objeto separado' => ['A', self::montarPdf('Registro', ' /OpenAction 6 0 R', ['<< /Type /Action /S /JavaScript /JS (app.alert\(1\)) >>'])];
        yield 'JavaScript embutido no catálogo' => ['A', self::montarPdf('Registro', ' /OpenAction << /S /JavaScript /JS (app.alert\(1\)) >>')];
        yield 'JavaScript no nível B' => ['B', self::montarPdf('Registro', ' /OpenAction << /S /JavaScript /JS (app.alert\(1\)) >>')];
        yield 'ação Launch' => ['A', self::montarPdf('Registro', ' /OpenAction << /S /Launch /F (programa.exe) >>')];
        yield 'ação SubmitForm' => ['A', self::montarPdf('Registro', ' /AA << /WC << /S /SubmitForm /F (dados) >> >>')];
        yield 'ação ImportData' => ['A', self::montarPdf('Registro', ' /OpenAction << /S /ImportData /F (dados.fdf) >>')];
        yield 'ação Launch no nível B' => ['B', self::montarPdf('Registro', ' /OpenAction << /S /Launch /F (programa.exe) >>')];
        yield 'ação SubmitForm no nível B' => ['B', self::montarPdf('Registro', ' /AA << /WC << /S /SubmitForm /F (dados) >> >>')];
        yield 'ação ImportData no nível B' => ['B', self::montarPdf('Registro', ' /OpenAction << /S /ImportData /F (dados.fdf) >>')];
        yield 'nomes codificados com #xx' => ['A', self::montarPdf('Registro', ' /OpenAction << /S /J#61vaScript /J#53 (app.alert\(1\)) >>')];
        yield 'JavaScript em objeto compactado' => ['A', self::montarPdfComObjetoCompactado('<< /Type /Action /S /JavaScript /JS (app.alert\(1\)) >>')];
    }

    #[DataProvider('pdfsAceitos')]
    public function testUploadAceitaPdfPermitido(string $strNivel, string $strPdf): void
    {
        self::definirNivelXss($strNivel);
        $strArquivo = $this->strDiretorio . '/' . self::NOME_UPLOAD;
        file_put_contents($strArquivo, $strPdf);

        $strRetorno = PeticionamentoIntegracao::validarXssUpload(self::RETORNO_UPLOAD, $this->strDiretorio);

        self::assertSame(self::RETORNO_UPLOAD, $strRetorno);
        self::assertFileExists($strArquivo);
    }

    /** @return iterable<string, array{string, string}> */
    public static function pdfsAceitos(): iterable
    {
        yield 'texto comum no nível A' => ['A', self::montarPdf('Solicito a abertura do processo.')];
        yield 'texto comum no nível B' => ['B', self::montarPdf('Solicito a abertura do processo.')];
        yield 'texto com termo da lista básica no nível A' => ['A', self::montarPdf('Registro: document.cookie')];
        yield 'JavaScript no nível N' => ['N', self::montarPdf('Registro', ' /OpenAction << /S /JavaScript /JS (app.alert\(1\)) >>')];
        yield 'texto com termo da lista básica no nível N' => ['N', self::montarPdf('Registro: document.cookie')];
        yield 'criptografado com a flag padrão' => ['A', self::montarPdfCriptografado()];
        yield 'fora do padrão com a flag padrão' => ['A', "%PDF-1.4\nconteúdo sem objetos\n%%EOF\n"];
        yield 'criptografado no nível B' => ['B', self::montarPdfCriptografado()];
        yield 'fora do padrão no nível B' => ['B', "%PDF-1.4\nconteúdo sem objetos\n%%EOF\n"];
    }

    #[DataProvider('pdfsNaoLidos')]
    public function testUploadRecusaPdfNaoLidoComAFlagDesligada(string $strPdf): void
    {
        self::definirNivelXss('A');
        self::definirEstatico(PeticionamentoIntegracao::class, 'bolAceitarPdfNaoLido', false);
        $strArquivo = $this->strDiretorio . '/' . self::NOME_UPLOAD;
        file_put_contents($strArquivo, $strPdf);

        $strRetorno = PeticionamentoIntegracao::validarXssUpload(self::RETORNO_UPLOAD, $this->strDiretorio);

        self::assertSame(self::RETORNO_UPLOAD_RECUSADO, $strRetorno);
        self::assertFileDoesNotExist($strArquivo);
    }

    /** @return iterable<string, array{string}> */
    public static function pdfsNaoLidos(): iterable
    {
        yield 'criptografado' => [self::montarPdfCriptografado()];
        yield 'fora do padrão' => ["%PDF-1.4\nconteúdo sem objetos\n%%EOF\n"];
    }

    // Conferência antes da primeira etapa da conclusão (ADR-PET-002)

    /**
     * @param array<string, array{string, string}> $arrArquivos nome temporário => [nome exibido, conteúdo]
     * @param list<string> $arrMensagens
     * @param list<string> $arrArquivosMantidos
     */
    #[DataProvider('conclusoesRecusadas')]
    public function testConclusaoRecusaConteudoAcusadoSemApagarOsArquivos(string $strNivel, ?string $strEditor, array $arrArquivos, array $arrMensagens, array $arrArquivosMantidos): void
    {
        self::definirNivelXss($strNivel);
        $arrNomes = $this->criarArquivos($arrArquivos);

        $e = self::capturarInfraException(fn() => PeticionamentoIntegracao::validarXssConclusao($strEditor, $arrNomes, $this->strDiretorio));

        self::assertSame($arrMensagens, self::listarValidacoes($e));
        self::assertSame($arrArquivosMantidos, $this->listarArquivosDoDiretorio());
    }

    /** @return iterable<string, array{string, ?string, array<string, array{string, string}>, list<string>, list<string>}> */
    public static function conclusoesRecusadas(): iterable
    {
        yield 'texto do editor com termo da lista básica no nível B' => ['B', '<p>Registro: document.cookie</p>', [], [self::MSG_CONCLUSAO_EDITOR], []];
        yield 'HTML com tag form no nível A' => ['A', null, ['tmp-html' => ['peticao.html', self::HTML_COM_FORM]], ["A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança no arquivo 'peticao.html'. Revise o que está inserindo e tente novamente."], ['tmp-html']];
        yield 'PDF com JavaScript' => ['A', null, ['tmp-pdf' => ['peticao.pdf', self::montarPdf('Registro', ' /OpenAction << /S /JavaScript /JS (app.alert\(1\)) >>')]], ["A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança no arquivo 'peticao.pdf'. Revise o que está inserindo e tente novamente."], ['tmp-pdf']];
        yield 'editor e dois arquivos acusados no nível B' => ['B', '<p>Registro: innerHTML</p>', ['tmp-1' => ['anexo.html', self::HTML_COM_TERMO_B], 'tmp-2' => ['anexo.pdf', self::montarPdf('Registro: document.write')], 'tmp-3' => ['comum.html', self::HTML_COMUM]], [self::MSG_CONCLUSAO_EDITOR, "A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança no arquivo 'anexo.html'. Revise o que está inserindo e tente novamente.", "A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança no arquivo 'anexo.pdf'. Revise o que está inserindo e tente novamente."], ['tmp-1', 'tmp-2', 'tmp-3']];
    }

    /** @param array<string, array{string, string}> $arrArquivos nome temporário => [nome exibido, conteúdo] */
    #[DataProvider('conclusoesAceitas')]
    public function testConclusaoAceitaConteudoPermitido(string $strNivel, ?string $strEditor, array $arrArquivos, array $arrNomesExtras): void
    {
        self::definirNivelXss($strNivel);
        $arrNomes = $this->criarArquivos($arrArquivos) + $arrNomesExtras;

        PeticionamentoIntegracao::validarXssConclusao($strEditor, $arrNomes, $this->strDiretorio);

        // Chegar aqui sem exceção é o resultado esperado
        $this->addToAssertionCount(1);
    }

    /** @return iterable<string, array{string, ?string, array<string, array{string, string}>, array<string, string>}> */
    public static function conclusoesAceitas(): iterable
    {
        yield 'sem editor e sem arquivos' => ['A', null, [], []];
        yield 'editor e arquivos comuns no nível A' => ['A', '<p>Solicito a abertura do processo.</p>', ['tmp-html' => ['comum.html', self::HTML_COMUM], 'tmp-pdf' => ['comum.pdf', self::montarPdf('Solicito a abertura do processo.')]], []];
        yield 'texto simples com termo da lista básica no nível B' => ['B', null, ['tmp-txt' => ['anexo.txt', 'Registro: document.cookie']], []];
        yield 'conteúdo acusado no nível N' => ['N', '<p>Registro: document.cookie</p>', ['tmp-html' => ['peticao.html', self::HTML_COM_FORM]], []];
        yield 'arquivo inexistente' => ['A', null, [], ['tmp-inexistente' => 'sumiu.html']];
        yield 'arquivo fora do diretório' => ['A', null, ['../' . self::NOME_FORA_DO_DIRETORIO => ['fora.html', self::HTML_COM_FORM]], []];
    }

    /**
     * Grava os arquivos no diretório do teste e devolve nome temporário => nome exibido.
     *
     * @param array<string, array{string, string}> $arrArquivos
     * @return array<string, string>
     */
    /** Retorno do InfraPagina::processarUpload para o arquivo de texto gravado com o nome temporário do teste */
    private static function montarRetornoUpload(string $strNome): string
    {
        return self::NOME_UPLOAD . '#' . $strNome . '#text/plain#32#03/11/2026 08:00:00#';
    }

    private function criarArquivos(array $arrArquivos): array
    {
        $arrNomes = [];
        foreach ($arrArquivos as $strNomeTemporario => [$strNome, $strConteudo]) {
            file_put_contents($this->strDiretorio . '/' . $strNomeTemporario, $strConteudo);
            $arrNomes[$strNomeTemporario] = $strNome;
        }
        return $arrNomes;
    }

    /** @return list<string> */
    private function listarArquivosDoDiretorio(): array
    {
        $arrArquivos = array_map('basename', glob($this->strDiretorio . '/*') ?: []);
        sort($arrArquivos);
        return $arrArquivos;
    }

    /** Nível do bloco XSS da ConfiguracaoSEI, lido pelo SeiINT::validarXss e pela verificação de PDF. */
    private static function definirNivelXss(string $strNivel): void
    {
        self::definirEstatico(ConfiguracaoSEI::class, 'instance', new class ($strNivel) extends ConfiguracaoSEI {
            public function __construct(private string $strNivel)
            {
            }

            public function getArrConfiguracoes(): array
            {
                return array_merge(parent::getArrConfiguracoes(), ['XSS' => ['NivelVerificacao' => $this->strNivel]]);
            }
        });
    }

    /**
     * PDF de uma página com o texto informado. O complemento entra no dicionário do catálogo, os objetos extras
     * recebem os números a partir de 6 e o complemento do trailer entra no dicionário do trailer.
     *
     * @param list<string> $arrObjetosExtras
     */
    private static function montarPdf(string $strTexto, string $strCatalogo = '', array $arrObjetosExtras = [], string $strTrailer = ''): string
    {
        $strConteudo = 'BT /F1 12 Tf 72 720 Td (' . $strTexto . ') Tj ET';
        $arrObjetos = array_merge([
            '<< /Type /Catalog /Pages 2 0 R' . $strCatalogo . ' >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length ' . strlen($strConteudo) . " >>\nstream\n" . $strConteudo . "\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ], $arrObjetosExtras);

        $strPdf = "%PDF-1.4\n";
        $arrPosicoes = [];
        foreach ($arrObjetos as $numIndice => $strObjeto) {
            $arrPosicoes[] = strlen($strPdf);
            $strPdf .= ($numIndice + 1) . " 0 obj\n" . $strObjeto . "\nendobj\n";
        }

        $numInicioXref = strlen($strPdf);
        $numTamanho = count($arrObjetos) + 1;
        $strPdf .= "xref\n0 " . $numTamanho . "\n0000000000 65535 f \n";
        foreach ($arrPosicoes as $numPosicao) {
            $strPdf .= sprintf("%010d 00000 n \n", $numPosicao);
        }

        return $strPdf . 'trailer' . "\n<< /Size " . $numTamanho . ' /Root 1 0 R' . $strTrailer . " >>\nstartxref\n" . $numInicioXref . "\n%%EOF\n";
    }

    /** PDF com o objeto 7 compactado (FlateDecode) dentro de um fluxo de objetos, referenciado pelo catálogo. */
    private static function montarPdfComObjetoCompactado(string $strObjeto): string
    {
        $strCabecalho = '7 0 ';
        $strDados = (string) gzcompress($strCabecalho . $strObjeto);
        $strFluxo = '<< /Type /ObjStm /N 1 /First ' . strlen($strCabecalho) . ' /Filter /FlateDecode /Length ' . strlen($strDados) . " >>\nstream\n" . $strDados . "\nendstream";

        return self::montarPdf('Registro', ' /OpenAction 7 0 R', [$strFluxo]);
    }

    /** PDF com dicionário de criptografia no trailer, que o Smalot\PdfParser não lê. */
    private static function montarPdfCriptografado(): string
    {
        return self::montarPdf('Registro', '', ['<< /Filter /Standard /V 1 /R 2 /O (proprietario) /U (usuario) /P -4 >>'], ' /Encrypt 6 0 R');
    }

    // Tamanho do arquivo pelo limite do SEI (ADR-PET-010)

    private function responderLimiteDoPdfEmUmMb(): void
    {
        $this->objBanco->responder('/FROM\s+infra_parametro\b/', [['valor' => '200']]);
        $this->objBanco->responder('/FROM\s+arquivo_extensao\b/', [['tamanhomaximo' => 1]]);
    }

    /**
     * RT-PET-022: o upload recusa, com o tamanho real, o arquivo acima do limite do SEI e o apaga da área temporária.
     *
     * @param array{tamanho: int, retorno: string} $preparar
     * @param array{retorno: string, arquivo_existe: bool} $resultadoEsperado
     */
    #[DataProvider('uploadsPorTamanho')]
    public function testUploadRecusaArquivoAcimaDoLimiteDoSeiEApagaOArquivo(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->responderLimiteDoPdfEmUmMb();
        $strArquivo = $this->strDiretorio . '/' . self::NOME_UPLOAD;
        file_put_contents($strArquivo, str_repeat('0', $preparar['tamanho']));

        // Act
        $strRetorno = PeticionamentoIntegracao::validarTamanhoUpload($preparar['retorno'], $this->strDiretorio);

        // Assert
        self::assertSame($resultadoEsperado['retorno'], $strRetorno);
        self::assertSame($resultadoEsperado['arquivo_existe'], file_exists($strArquivo));
    }

    /** @return iterable<string, array{preparar: array{tamanho: int, retorno: string}, resultadoEsperado: array{retorno: string, arquivo_existe: bool}}> */
    public static function uploadsPorTamanho(): iterable
    {
        $strRetorno = self::NOME_UPLOAD . '#contrato.pdf#application/pdf#100#27/10/2026 08:00:00#';
        $strLimite = ' O tamanho máximo permitido para arquivos PDF é 1 MB.';

        yield 'PDF acima do limite' => [
            'preparar' => ['tamanho' => 1572864, 'retorno' => $strRetorno],
            'resultadoEsperado' => ['retorno' => 'ERRO#O arquivo "contrato.pdf" tem 1,50 MB.' . $strLimite, 'arquivo_existe' => false],
        ];
        yield 'PDF no limite' => [
            'preparar' => ['tamanho' => 1048576, 'retorno' => $strRetorno],
            'resultadoEsperado' => ['retorno' => $strRetorno, 'arquivo_existe' => true],
        ];
        yield 'nome com # acima do limite' => [
            'preparar' => ['tamanho' => 1572864, 'retorno' => self::NOME_UPLOAD . '#a#b.pdf#application/pdf#100#27/10/2026 08:00:00#'],
            'resultadoEsperado' => ['retorno' => 'ERRO#O arquivo "ab.pdf" tem 1,50 MB.' . $strLimite, 'arquivo_existe' => false],
        ];
        yield 'nome com marcação acima do limite sai sem marcação' => [
            'preparar' => ['tamanho' => 1572864, 'retorno' => self::NOME_UPLOAD . '#<img src=x onerror=alert(1)> & anexo.pdf#application/pdf#100#27/10/2026 08:00:00#'],
            'resultadoEsperado' => ['retorno' => 'ERRO#O arquivo "img src=x onerror=alert(1)  anexo.pdf" tem 1,50 MB.' . $strLimite, 'arquivo_existe' => false],
        ];
        yield 'arquivo vazio recusado e apagado' => [
            'preparar' => ['tamanho' => 0, 'retorno' => self::NOME_UPLOAD . '#site compra drone.txt#text/plain#0#27/10/2026 08:00:00#'],
            'resultadoEsperado' => ['retorno' => 'ERRO#O arquivo "site compra drone.txt" está vazio. Escolha um arquivo com conteúdo.', 'arquivo_existe' => false],
        ];
        yield 'arquivo vazio com marcação no nome sai sem marcação' => [
            'preparar' => ['tamanho' => 0, 'retorno' => self::NOME_UPLOAD . '#<img src=x onerror=alert(1)> & anexo.txt#text/plain#0#27/10/2026 08:00:00#'],
            'resultadoEsperado' => ['retorno' => 'ERRO#O arquivo "img src=x onerror=alert(1)  anexo.txt" está vazio. Escolha um arquivo com conteúdo.', 'arquivo_existe' => false],
        ];
        yield 'erro anterior do upload segue sem mudança' => [
            'preparar' => ['tamanho' => 1572864, 'retorno' => 'ERRO#Arquivo não enviado.'],
            'resultadoEsperado' => ['retorno' => 'ERRO#Arquivo não enviado.', 'arquivo_existe' => true],
        ];
    }

    /**
     * RT-PET-023: antes de gravar, cada arquivo acima do limite vira uma validação com o nome dele.
     *
     * @param array{arquivos: array<string, array{string, int}>} $preparar
     * @param array{mensagens: list<string>} $resultadoEsperado
     */
    #[DataProvider('conclusoesRecusadasPorTamanho')]
    public function testConclusaoRecusaCadaArquivoAcimaDoLimiteDoSei(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->responderLimiteDoPdfEmUmMb();
        $arrArquivos = [];
        foreach ($preparar['arquivos'] as $strTemporario => [$strNome, $numTamanho]) {
            file_put_contents($this->strDiretorio . '/' . $strTemporario, str_repeat('0', $numTamanho));
            $arrArquivos[$strTemporario] = $strNome;
        }

        // Act
        $objValidacao = self::capturarInfraException(fn() => PeticionamentoIntegracao::validarTamanhoConclusao($arrArquivos, $this->strDiretorio));

        // Assert
        self::assertSame($resultadoEsperado['mensagens'], self::listarValidacoes($objValidacao));
    }

    /** @return iterable<string, array{preparar: array{arquivos: array<string, array{string, int}>}, resultadoEsperado: array{mensagens: list<string>}}> */
    public static function conclusoesRecusadasPorTamanho(): iterable
    {
        yield 'dois PDFs acima do limite e um dentro' => [
            'preparar' => ['arquivos' => ['tmp-1' => ['ato.pdf', 1572864], 'tmp-2' => ['rg.pdf', 1000], 'tmp-3' => ['ata.pdf', 2097152]]],
            'resultadoEsperado' => ['mensagens' => [
                'O arquivo "ato.pdf" tem 1,50 MB. O tamanho máximo permitido para arquivos PDF é 1 MB.',
                'O arquivo "ata.pdf" tem 2,00 MB. O tamanho máximo permitido para arquivos PDF é 1 MB.',
            ]],
        ];
        yield 'arquivo vazio recusado antes de gravar, RT-PET-027' => [
            'preparar' => ['arquivos' => ['tmp-1' => ['site compra drone.txt', 0], 'tmp-2' => ['rg.pdf', 1000]]],
            'resultadoEsperado' => ['mensagens' => ['O arquivo "site compra drone.txt" está vazio. Escolha um arquivo com conteúdo.']],
        ];
    }

    /**
     * RT-PET-023: arquivo dentro do limite, inexistente ou fora do diretório temporário segue para o core, sem recusa.
     *
     * @param array{arquivos: array<string, array{string, int|null}>} $preparar
     */
    #[DataProvider('conclusoesAceitasPorTamanho')]
    public function testConclusaoAceitaArquivoNoLimiteOuQueFicaParaOCore(array $preparar): void
    {
        // Arrange
        $this->responderLimiteDoPdfEmUmMb();
        $arrArquivos = [];
        foreach ($preparar['arquivos'] as $strTemporario => [$strNome, $numTamanho]) {
            if ($numTamanho !== null) {
                file_put_contents($this->strDiretorio . '/' . $strTemporario, str_repeat('0', $numTamanho));
            }
            $arrArquivos[$strTemporario] = $strNome;
        }

        // Act
        PeticionamentoIntegracao::validarTamanhoConclusao($arrArquivos, $this->strDiretorio);

        // Assert: chegar aqui sem exceção é o resultado esperado
        $this->addToAssertionCount(1);
    }

    /** @return iterable<string, array{preparar: array{arquivos: array<string, array{string, int|null}>}}> */
    public static function conclusoesAceitasPorTamanho(): iterable
    {
        yield 'PDF no limite' => ['preparar' => ['arquivos' => ['tmp-1' => ['ato.pdf', 1048576]]]];
        yield 'arquivo que não está mais na pasta temporária' => ['preparar' => ['arquivos' => ['tmp-sumiu' => ['ato.pdf', null]]]];
        yield 'caminho fora da pasta temporária' => ['preparar' => ['arquivos' => ['../' . self::NOME_FORA_DO_DIRETORIO => ['ato.pdf', null]]]];
        yield 'lista vazia' => ['preparar' => ['arquivos' => []]];
    }

    /**
     * RT-PET-022: a tela recebe os limites do SEI e os textos da recusa em JSON, só com ASCII e com marcação, aspas e "&"
     * escapados, para conferir o arquivo no navegador; o limite da extensão acima do geral vira a recusa de configuração do
     * SEI, e a extensão repetida mantém o primeiro limite.
     *
     * @param array{parametro: string, extensoes: list<array{extensao: string, tamanhomaximo: int}>} $preparar
     * @param array{limites: array<string, mixed>} $resultadoEsperado
     */
    #[DataProvider('limitesParaTela')]
    public function testLimitesParaTelaSaemEmJsonAsciiEscapado(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->objBanco->responder('/FROM\s+infra_parametro\b/', [['valor' => $preparar['parametro']]]);
        $this->objBanco->responder('/FROM\s+arquivo_extensao\b/', $preparar['extensoes']);

        // Act
        $strJson = PeticionamentoIntegracao::montarLimitesDeTamanhoParaTela();

        // Assert
        self::assertSame($resultadoEsperado['limites'], json_decode($strJson, true, 8, JSON_THROW_ON_ERROR));
        self::assertDoesNotMatchRegularExpression('/[<>\'&]|[^\x20-\x7E]/', $strJson);
    }

    /** @return iterable<string, array{preparar: array{parametro: string, extensoes: list<array{extensao: string, tamanhomaximo: int}>}, resultadoEsperado: array{limites: array<string, mixed>}}> */
    public static function limitesParaTela(): iterable
    {
        $fnUtf8 = static fn(string $strTexto): string => mb_convert_encoding($strTexto, 'UTF-8', 'ISO-8859-1');
        $arrBase = [
            'recusa' => 'O arquivo "{nome}" tem {tamanho} MB.',
            'vazio' => $fnUtf8('O arquivo "{nome}" está vazio. Escolha um arquivo com conteúdo.'),
            'geral' => ['bytes' => 200 * 1048576, 'frase' => $fnUtf8('O tamanho máximo geral permitido para documentos externos é 200 MB.')],
        ];
        $arrPdf = ['pdf' => ['bytes' => 1048576, 'frase' => $fnUtf8('O tamanho máximo permitido para arquivos PDF é 1 MB.')]];

        yield 'limite da extensão e limite geral' => [
            'preparar' => ['parametro' => '200', 'extensoes' => [['extensao' => 'pdf', 'tamanhomaximo' => 1]]],
            'resultadoEsperado' => ['limites' => $arrBase + ['extensoes' => $arrPdf, 'configuracoesInvalidas' => []]],
        ];
        yield 'limite da extensão acima do limite geral' => [
            'preparar' => ['parametro' => '200', 'extensoes' => [['extensao' => 'zip', 'tamanhomaximo' => 500]]],
            'resultadoEsperado' => ['limites' => $arrBase + ['extensoes' => [], 'configuracoesInvalidas' => ['zip' => $fnUtf8('Limite de tamanho 500Mb configurado para a extensão ZIP é maior que o limite geral de 200Mb.')]]],
        ];
        yield 'extensão repetida mantém o primeiro limite' => [
            'preparar' => ['parametro' => '200', 'extensoes' => [['extensao' => 'pdf', 'tamanhomaximo' => 1], ['extensao' => 'PDF', 'tamanhomaximo' => 5]]],
            'resultadoEsperado' => ['limites' => $arrBase + ['extensoes' => $arrPdf, 'configuracoesInvalidas' => []]],
        ];
        yield 'sem limite por extensão' => [
            'preparar' => ['parametro' => '200', 'extensoes' => []],
            'resultadoEsperado' => ['limites' => $arrBase + ['extensoes' => [], 'configuracoesInvalidas' => []]],
        ];
    }

    // Controle de Acessos Externos

    /**
     * RF-PET-044: na página inicial do usuário externo, o processo com intimação recebe um único ícone, vermelho quando
     * alguma intimação do processo está pendente de cumprimento ou sem situação gravada. As intimações de todos os
     * processos da página vêm de uma única consulta. Nos esquemas de cores escuros, o ícone fica sobre fundo branco.
     *
     * @param array{intimacoes: list<array{idacessoexterno: int, idprocedimento: int, stasituacaointimacao: ?string}>, esquema: string} $preparar
     * @param array{icones: array<int, string>} $resultadoEsperado ícone de cada acesso externo
     */
    #[DataProvider('intimacoesControleAcessoExterno')]
    public function testControleAcessoExternoMostraUmIconePorProcessoComIntimacao(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $objSessaoExterna = $this->createStub(SessaoSEIExterna::class);
        $objSessaoExterna->method('getNumIdUsuarioExterno')->willReturn(500);
        $objSessaoExterna->method('assinarLink')->willReturnArgument(0);
        self::definirEstatico(SessaoSEIExterna::class, 'instance', $objSessaoExterna);
        $objPaginaExterna = $this->createStub(PaginaSEIExterna::class);
        $objPaginaExterna->method('getStrEsquemaCores')->willReturn($preparar['esquema']);
        self::definirEstatico(PaginaSEIExterna::class, 'instance', $objPaginaExterna);
        $this->objBanco->responder('/FROM\s+usuario\b/', [['idcontato' => 700]]);
        $this->objBanco->responder('/FROM\s+md_pet_int_rel_dest\b/', array_map(static fn(array $arrIntimacao): array => $arrIntimacao + ['datacadastro' => '2022-10-03 10:00:00'], $preparar['intimacoes']));
        $this->objBanco->responder('/FROM\s+md_pet_int_protocolo\b/', [['nomeserie' => 'Ofício', 'numerodocumento' => '169', 'protocoloformatadodocumento' => '0201659']]);
        $arrObjAcessoExternoAPI = [];
        foreach ([10 => 100, 20 => 200, 30 => 300] as $numIdAcessoExterno => $numIdProcedimento) {
            $objProcedimentoAPI = new ProcedimentoAPI();
            $objProcedimentoAPI->setIdProcedimento($numIdProcedimento);
            $objAcessoExternoAPI = new AcessoExternoAPI();
            $objAcessoExternoAPI->setIdAcessoExterno($numIdAcessoExterno);
            $objAcessoExternoAPI->setProcedimento($objProcedimentoAPI);
            $arrObjAcessoExternoAPI[] = $objAcessoExternoAPI;
        }

        // Act
        $arrIcones = (new PeticionamentoIntegracao())->montarAcaoControleAcessoExterno($arrObjAcessoExternoAPI);

        // Assert
        self::assertSame($resultadoEsperado['icones'], self::resumirIconesControleAcessoExterno($arrIcones ?? []));
        self::assertCount(1, preg_grep('/FROM\s+md_pet_int_rel_dest\b/', $this->listarConsultas()));
    }

    /** @return iterable<string, array{preparar: array{intimacoes: list<array<string, mixed>>, esquema: string}, resultadoEsperado: array{icones: array<int, string>}}> */
    public static function intimacoesControleAcessoExterno(): iterable
    {
        $arrSemIcone = [10 => 'sem icone', 20 => 'sem icone', 30 => 'sem icone'];

        yield 'processos_sem_intimacao' => [
            'preparar' => ['intimacoes' => [], 'esquema' => 'azul_celeste'],
            'resultadoEsperado' => ['icones' => $arrSemIcone],
        ];
        yield 'intimacao_pendente' => [
            'preparar' => ['intimacoes' => [self::intimacao(10, 100, '1')], 'esquema' => 'azul_celeste'],
            'resultadoEsperado' => ['icones' => [10 => 'pendente'] + $arrSemIcone],
        ];
        yield 'pendente_e_cumprida_no_mesmo_processo' => [
            'preparar' => ['intimacoes' => [self::intimacao(10, 100, '3'), self::intimacao(10, 100, '1')], 'esquema' => 'azul_celeste'],
            'resultadoEsperado' => ['icones' => [10 => 'pendente'] + $arrSemIcone],
        ];
        yield 'todas_cumpridas_em_cada_situacao_de_cumprimento' => [
            'preparar' => ['intimacoes' => [self::intimacao(10, 100, '2'), self::intimacao(10, 100, '3'), self::intimacao(10, 100, '4'), self::intimacao(10, 100, '5')], 'esquema' => 'azul_celeste'],
            'resultadoEsperado' => ['icones' => [10 => 'cumpridas'] + $arrSemIcone],
        ];
        yield 'situacao_vazia_conta_como_pendente' => [
            'preparar' => ['intimacoes' => [self::intimacao(10, 100, null)], 'esquema' => 'azul_celeste'],
            'resultadoEsperado' => ['icones' => [10 => 'pendente'] + $arrSemIcone],
        ];
        yield 'processos_diferentes_na_mesma_consulta' => [
            'preparar' => ['intimacoes' => [self::intimacao(10, 100, '1'), self::intimacao(20, 200, '4')], 'esquema' => 'azul_celeste'],
            'resultadoEsperado' => ['icones' => [10 => 'pendente', 20 => 'cumpridas', 30 => 'sem icone']],
        ];
        yield 'esquema_preto_com_fundo_branco' => [
            'preparar' => ['intimacoes' => [self::intimacao(10, 100, '1'), self::intimacao(20, 200, '4')], 'esquema' => 'preto'],
            'resultadoEsperado' => ['icones' => [10 => 'pendente com fundo branco', 20 => 'cumpridas com fundo branco', 30 => 'sem icone']],
        ];
        yield 'esquema_cinza_escuro_com_fundo_branco' => [
            'preparar' => ['intimacoes' => [self::intimacao(10, 100, '1'), self::intimacao(20, 200, '4')], 'esquema' => 'cinza_escuro'],
            'resultadoEsperado' => ['icones' => [10 => 'pendente com fundo branco', 20 => 'cumpridas com fundo branco', 30 => 'sem icone']],
        ];
    }

    /** @return array{idacessoexterno: int, idprocedimento: int, stasituacaointimacao: ?string} */
    private static function intimacao(int $numIdAcessoExterno, int $numIdProcedimento, ?string $strSituacao): array
    {
        return ['idacessoexterno' => $numIdAcessoExterno, 'idprocedimento' => $numIdProcedimento, 'stasituacaointimacao' => $strSituacao];
    }

    /**
     * Resume o HTML de cada acesso externo: sem ícone, um ícone vermelho com o texto de pendência ou um ícone normal com
     * o texto de intimações cumpridas, e se o ícone tem fundo branco. Mais de um ícone ou imagem e texto que não combinam
     * aparecem como estão.
     *
     * @param array<int, list<string>> $arrIcones
     * @return array<int, string>
     */
    private static function resumirIconesControleAcessoExterno(array $arrIcones): array
    {
        $arrResumo = [];
        foreach ([10, 20, 30] as $numIdAcessoExterno) {
            $strHtml = implode('', $arrIcones[$numIdAcessoExterno] ?? []);
            $numIcones = substr_count($strHtml, '<img');
            $bolImagemPendente = str_contains($strHtml, 'intimacao_controle_de_acessos_externos_pendente.svg');
            $bolTextoPendente = str_contains($strHtml, 'dentro desse processo com pend');
            $bolTextoCumpridas = str_contains($strHtml, 'dentro desse processo e todas j');
            $strFundo = str_contains($strHtml, 'background-color:#fff') ? ' com fundo branco' : '';
            $arrResumo[$numIdAcessoExterno] = match (true) {
                $numIcones === 0 => 'sem icone',
                $numIcones === 1 && $bolImagemPendente && $bolTextoPendente => 'pendente' . $strFundo,
                $numIcones === 1 && !$bolImagemPendente && $bolTextoCumpridas => 'cumpridas' . $strFundo,
                default => $numIcones . ' icones, imagem ' . ($bolImagemPendente ? 'vermelha' : 'normal') . ', texto ' . ($bolTextoPendente ? 'pendente' : ($bolTextoCumpridas ? 'cumpridas' : 'outro')),
            };
        }

        return $arrResumo;
    }

}
