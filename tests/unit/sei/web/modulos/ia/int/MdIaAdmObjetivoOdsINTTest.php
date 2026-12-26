<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

// O módulo IA não está na ConfiguracaoSEI.php dos testes; carrega as classes dele sob demanda.
spl_autoload_register(static function (string $strClasse): void {
    foreach (['dto', 'rn', 'bd', 'int'] as $strPasta) {
        $strArquivo = '/opt/sei/web/modulos/ia/' . $strPasta . '/' . $strClasse . '.php';
        if (is_file($strArquivo)) {
            require_once $strArquivo;
            return;
        }
    }
});

/**
 * Racional da classificação ODS exibido com escape no campo de edição e no histórico (relatório AWS M5).
 * O banco e a sessão são test doubles.
 */
#[CoversClass(MdIaAdmObjetivoOdsINT::class)]
final class MdIaAdmObjetivoOdsINTTest extends BaseTest
{
    protected function setUp(): void
    {
        parent::setUp();
        // O construtor da PaginaSEI exige o grupo SessaoSEI, ausente na ConfiguracaoSEI.php dos testes.
        self::definirEstatico(PaginaSEI::class, 'instance', (new ReflectionClass(PaginaSEI::class))->newInstanceWithoutConstructor());
        $this->objBanco->responder('/FROM md_ia_adm_ods_onu\b/', [['sinexibiravaliacao' => 'S']]);
    }

    protected function tearDown(): void
    {
        self::definirEstatico(PaginaSEI::class, 'instance', null);
        self::definirEstatico(SessaoSEIExterna::class, 'instance', null);
        parent::tearDown();
    }

    #[DataProvider('racionais')]
    public function testCampoRacionalExibeTextoGravadoSemInterpretarHtml(string $strRacionalGravado, string $strTrechoEsperado, string $strTrechoProibido): void
    {
        $objMetodo = new ReflectionMethod(MdIaAdmObjetivoOdsINT::class, 'montarTdRacional');

        $strHtml = $objMetodo->invoke(null, '', 0, '', $strRacionalGravado);

        self::assertStringContainsString('>' . $strTrechoEsperado . '</textarea>', $strHtml);
        self::assertStringNotContainsString($strTrechoProibido, $strHtml);
    }

    #[DataProvider('racionais')]
    public function testHistoricoExibeRacionalGravadoSemInterpretarHtml(string $strRacionalGravado, string $strTrechoEsperado, string $strTrechoProibido): void
    {
        $this->objBanco->responder('/FROM md_ia_hist_class\b/', [[
            'cadastro' => '10/11/2026 10:00:00',
            'nomeusuario' => 'Usuario de teste',
            'descricaometa' => 'Meta de teste',
            'siglaunidade' => 'TESTE',
            'identificacaometa' => '1.1',
            'descricaounidade' => 'Unidade de teste',
            'operacao' => MdIaHistClassRN::$OPERACAO_INSERT,
            'racional' => $strRacionalGravado,
        ]]);

        $strHtml = MdIaAdmObjetivoOdsINT::consultarHistObjetivo(['idProcedimento' => 20, 'idObjetivo' => 1]);

        self::assertStringContainsString('<td>' . $strTrechoEsperado . '</td>', $strHtml);
        self::assertStringNotContainsString($strTrechoProibido, $strHtml);
    }

    #[DataProvider('camposDoHistorico')]
    public function testHistoricoExibeUsuarioEMetaGravadosSemInterpretarHtml(string $strColuna, string $strValorGravado, string $strTrechoEsperado, string $strTrechoProibido): void
    {
        $arrRegistro = [
            'cadastro' => '10/11/2026 10:00:00',
            'nomeusuario' => 'Usuario de teste',
            'descricaometa' => 'Meta de teste',
            'siglaunidade' => 'TESTE',
            'identificacaometa' => '1.1',
            'descricaounidade' => 'Unidade de teste',
            'operacao' => MdIaHistClassRN::$OPERACAO_INSERT,
            'racional' => '',
        ];
        $arrRegistro[$strColuna] = $strValorGravado;
        $this->objBanco->responder('/FROM md_ia_hist_class\b/', [$arrRegistro]);

        $strHtml = MdIaAdmObjetivoOdsINT::consultarHistObjetivo(['idProcedimento' => 20, 'idObjetivo' => 1]);

        self::assertStringContainsString('>' . $strTrechoEsperado . '</td>', $strHtml);
        self::assertStringNotContainsString($strTrechoProibido, $strHtml);
    }

    /** @return iterable<string, array{string, string, string, string}> */
    public static function camposDoHistorico(): iterable
    {
        yield 'usuario com script no nome' => ['nomeusuario', '<script>alert(1)</script>', '&lt;script&gt;alert(1)&lt;/script&gt;', '<script>alert'];
        yield 'identificacao da meta com tag' => ['identificacaometa', '1.1<img src=x onerror=alert(1)>', '1.1&lt;img src=x onerror=alert(1)&gt;', '<img src=x'];
        yield 'descricao da meta com tag' => ['descricaometa', '<b onmouseover=alert(1)>Meta</b>', '&lt;b onmouseover=alert(1)&gt;Meta&lt;/b&gt;', '<b onmouseover'];
        yield 'usuario com acentos' => ['nomeusuario', 'João Conceição', 'João Conceição', '&atilde;'];
        yield 'descricao da meta com acentos' => ['descricaometa', 'Até 2030, erradicar a pobreza', 'Até 2030, erradicar a pobreza', '&eacute;'];
    }

    #[DataProvider('textosDoObjetivoEDasMetas')]
    public function testTelasDeObjetivoEMetasExibemTextosGravadosSemInterpretarHtml(string $strTela, string $strColuna, string $strValorGravado, string $strTrechoEsperado, string $strTrechoProibido): void
    {
        $arrObjetivo = ['iconeods' => 'SDG-1.svg', 'idmdiaadmobjetivoods' => 1, 'nomeods' => 'Erradicacao da pobreza', 'descricaoods' => 'Acabar com a pobreza'];
        $arrMeta = ['idmdiaadmmetaods' => 10, 'idmdiaadmobjetivoods' => 1, 'identificacaometa' => '1.1', 'descricaometa' => 'Meta de teste', 'sinforterelacao' => 'S'];
        if (array_key_exists($strColuna, $arrObjetivo)) {
            $arrObjetivo[$strColuna] = $strValorGravado;
        } else {
            $arrMeta[$strColuna] = $strValorGravado;
        }
        $this->objBanco->responder('/FROM md_ia_adm_objetivo_ods\b/', [$arrObjetivo]);
        $this->objBanco->responder('/FROM md_ia_adm_meta_ods\b/', [$arrMeta]);

        $strHtml = self::montarTela($strTela, $arrObjetivo, $arrMeta);

        self::assertStringContainsString($strTrechoEsperado, $strHtml);
        self::assertStringNotContainsString($strTrechoProibido, $strHtml);
    }

    /** @return iterable<string, array{string, string, string, string, string}> */
    public static function textosDoObjetivoEDasMetas(): iterable
    {
        $strTag = '<img src=x onerror=alert(1)>';
        $strTagEscapada = '&lt;img src=x onerror=alert(1)&gt;';
        $arrTelas = [
            'cabecalho do objetivo no processo' => ['cabecalho', ['iconeods', 'nomeods', 'descricaoods']],
            'identificacao sugerida pelo SEI IA' => ['identificacao_ia', ['identificacaometa']],
            'identificacao sugerida por usuario externo' => ['identificacao_usuario_externo', ['identificacaometa']],
            'identificacao sem sugestao' => ['identificacao', ['identificacaometa']],
            'descricao da meta no processo' => ['descricao', ['descricaometa']],
            'metas do objetivo na administracao' => ['consultarObjetivo', ['iconeods', 'nomeods', 'descricaoods', 'identificacaometa', 'descricaometa']],
            'metas do objetivo para o usuario externo' => ['classificacaoUsuarioExterno', ['iconeods', 'nomeods', 'descricaoods', 'identificacaometa', 'descricaometa']],
            'metas selecionadas pelo usuario externo' => ['metasSelecionadas', ['identificacaometa', 'descricaometa']],
        ];
        foreach ($arrTelas as $strRotulo => [$strTela, $arrColunas]) {
            foreach ($arrColunas as $strColuna) {
                yield $strRotulo . ': ' . $strColuna . ' com tag' => [$strTela, $strColuna, $strTag, $strTagEscapada, '<img src=x'];
            }
        }
        yield 'metas selecionadas: aspas no titulo' => ['metasSelecionadas', 'descricaometa', 'Meta "citada"', 'title="1.1 - Meta &quot;citada&quot;"', 'Meta "citada"'];
        yield 'metas selecionadas: texto longo cortado' => ['metasSelecionadas', 'descricaometa', str_repeat('a', 95) . '<b>x</b>', '&lt;b&gt;x&lt;/b&gt;', '<b>x'];
        yield 'metas do objetivo na administracao: acentos' => ['consultarObjetivo', 'descricaometa', 'At' . "\xE9" . ' 2030, erradica' . "\xE7\xE3" . 'o', 'At' . "\xE9" . ' 2030, erradica' . "\xE7\xE3" . 'o', '&eacute;'];
    }

    /**
     * @param array<string, mixed> $arrObjetivo
     * @param array<string, mixed> $arrMeta
     */
    private static function montarTela(string $strTela, array $arrObjetivo, array $arrMeta): string
    {
        $objObjetivoDTO = new MdIaAdmObjetivoOdsDTO();
        $objObjetivoDTO->setStrIconeOds($arrObjetivo['iconeods']);
        $objObjetivoDTO->setNumIdMdIaAdmObjetivoOds($arrObjetivo['idmdiaadmobjetivoods']);
        $objObjetivoDTO->setStrNomeOds($arrObjetivo['nomeods']);
        $objObjetivoDTO->setStrDescricaoOds($arrObjetivo['descricaoods']);
        $objMetaDTO = new MdIaAdmMetaOdsDTO();
        $objMetaDTO->setNumIdMdIaAdmMetaOds($arrMeta['idmdiaadmmetaods']);
        $objMetaDTO->setStrIdentificacaoMeta($arrMeta['identificacaometa']);
        $objMetaDTO->setStrDescricaoMeta($arrMeta['descricaometa']);

        switch ($strTela) {
            case 'cabecalho':
                return (new ReflectionMethod(MdIaAdmObjetivoOdsINT::class, 'montarHTMLCabecalho'))->invoke(null, $objObjetivoDTO);
            case 'identificacao_ia':
                return (new ReflectionMethod(MdIaAdmObjetivoOdsINT::class, 'montarTdIdentificacao'))->invoke(null, 'ia', 0, $objMetaDTO);
            case 'identificacao_usuario_externo':
                return (new ReflectionMethod(MdIaAdmObjetivoOdsINT::class, 'montarTdIdentificacao'))->invoke(null, 'usuario_externo', 0, $objMetaDTO);
            case 'identificacao':
                return (new ReflectionMethod(MdIaAdmObjetivoOdsINT::class, 'montarTdIdentificacao'))->invoke(null, '', 0, $objMetaDTO);
            case 'descricao':
                return (new ReflectionMethod(MdIaAdmObjetivoOdsINT::class, 'montarTdDescricao'))->invoke(null, $objMetaDTO);
            case 'consultarObjetivo':
                return mb_convert_encoding(MdIaAdmObjetivoOdsINT::consultarObjetivo(['idObjetivo' => 1]), 'ISO-8859-1', 'UTF-8');
            case 'classificacaoUsuarioExterno':
                self::usarSessaoExterna([]);
                return mb_convert_encoding(MdIaAdmObjetivoOdsINT::consultarObjetivoParaClassificacaoUsuExt(['idObjetivo' => 1, 'MetasMarcadas' => '']), 'ISO-8859-1', 'UTF-8');
            default:
                self::usarSessaoExterna([$arrMeta['idmdiaadmmetaods']]);
                return MdIaAdmObjetivoOdsINT::consultarMetasSelecionadasSessao();
        }
    }

    /** @param list<int> $arrMetasSelecionadas */
    private static function usarSessaoExterna(array $arrMetasSelecionadas): void
    {
        self::definirEstatico(SessaoSEIExterna::class, 'instance', new class($arrMetasSelecionadas) extends SessaoSEIExterna {
            /** @param list<int> $arrMetas */
            public function __construct(private array $arrMetas)
            {
            }

            public function isSetAtributo($strNome)
            {
                return $strNome === 'METAS_SELECIONADAS';
            }

            public function getAtributo($strNome)
            {
                return $this->arrMetas;
            }

            public function getStrSiglaOrgaoUsuarioExterno()
            {
                return 'ORGAO';
            }
        });
    }

    #[DataProvider('objetivosConsultados')]
    public function testConsultarObjetivoRecusaIdentificadorDeObjetivoQueNaoEInteiroPositivo(string $strIdObjetivo, bool $bolRecusaEsperada): void
    {
        // Arrange
        $this->objBanco->responder('/FROM md_ia_adm_objetivo_ods\b/', [['iconeods' => 'SDG-1.svg', 'idmdiaadmobjetivoods' => 1, 'nomeods' => 'Objetivo', 'descricaoods' => 'Descricao']]);

        // Act
        $strErro = '';
        try {
            $strHtml = MdIaAdmObjetivoOdsINT::consultarObjetivo(['idObjetivo' => $strIdObjetivo]);
        } catch (InfraException $e) {
            $strHtml = '';
            $strErro = InfraException::inspecionar($e);
        }

        // Assert
        self::assertSame($bolRecusaEsperada, str_contains($strErro, 'Objetivo ODS não informado.'));
        self::assertStringNotContainsString("onmouseover='alert(1)", $strHtml);
    }

    /** @return iterable<string, array{string, bool}> */
    public static function objetivosConsultados(): iterable
    {
        yield 'inteiro positivo' => ['1', false];
        yield 'atributo injetado no campo oculto' => ["1' onmouseover='alert(1)", true];
        yield 'texto' => ['abc', true];
        yield 'vazio' => ['', true];
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function racionais(): iterable
    {
        yield 'tag que fecha o campo e executa script' => ['</textarea><img src=x onerror=alert(1)>', '&lt;/textarea&gt;&lt;img src=x onerror=alert(1)&gt;', '<img src=x'];
        yield 'script' => ['<script>alert(1)</script>', '&lt;script&gt;alert(1)&lt;/script&gt;', '<script>alert'];
        yield 'acentos gravados como entidade HTML' => ['Situa&ccedil;&atilde;o do processo', 'Situação do processo', '&amp;ccedil;'];
        yield 'texto com acentos' => ['Meta atendida, conforme instrução', 'Meta atendida, conforme instrução', '&amp;'];
    }
}
