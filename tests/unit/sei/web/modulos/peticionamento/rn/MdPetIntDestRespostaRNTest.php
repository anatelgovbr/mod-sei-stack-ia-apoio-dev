<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once '/opt/sei/web/modulos/peticionamento/PeticionamentoIntegracao.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetProcessoRN.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetIntercorrenteProcessoRN.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetIntDestRespostaRN.php';

/**
 * Resposta a Intimação gravada pela página de ações: os documentos passam pela conferência XSS antes do primeiro
 * comando no banco (ADR-PET-005). O banco e a sessão são test doubles; o nível XSS é o B.
 */
#[CoversClass(MdPetIntDestRespostaRN::class)]
final class MdPetIntDestRespostaRNTest extends BaseTest
{
    private const PREFIXO_CAMPO = 'A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança no texto do campo ';
    private const SUFIXO_CAMPO = '. Revise o que está inserindo e tente novamente.';

    protected function setUp(): void
    {
        parent::setUp();
        // A página real lê o grupo SessaoSEI, que a configuração dos testes não tem; a grade só precisa do parser
        self::definirEstatico(PaginaSEIExterna::class, 'instance', (new ReflectionClass(PaginaSEIExterna::class))->newInstanceWithoutConstructor());
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', 'B');
    }

    protected function tearDown(): void
    {
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', null);
        self::definirEstatico(PaginaSEIExterna::class, 'instance', null);
        parent::tearDown();
    }

    #[DataProvider('documentosRecusados')]
    public function testSalvarRespostaRecusaDocumentoAcusadoSemGravar(string $strNome, string $strComplemento, string $strMensagem): void
    {
        $arrParametros = ['tbDocumentos' => self::montarTabela($strNome, $strComplemento)];

        $e = self::capturarInfraException(fn() => (new MdPetIntDestRespostaRN())->salvarResposta($arrParametros));

        self::assertSame([$strMensagem], self::listarValidacoes($e));
        self::assertSame([], $this->objBanco->arrComandos);
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function documentosRecusados(): iterable
    {
        yield 'nome do arquivo acusado' => ['Registro document.cookie.pdf', 'Contrato social', self::PREFIXO_CAMPO . 'Nome de arquivo enviado' . self::SUFIXO_CAMPO];
        yield 'complemento do tipo de documento acusado' => ['Contrato.pdf', 'Registro: innerHTML', 'A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança no texto do campo Complemento do Tipo de Documento. Revise o que está inserindo e tente novamente.'];
    }

    /**
     * Grade de documentos com um documento, como a tela monta: complemento na coluna 2, arquivo temporário na 7 e
     * nome do arquivo na 9. O arquivo temporário não existe: a recusa vem do nome ou do complemento.
     */
    private static function montarTabela(string $strNome, string $strComplemento): string
    {
        return implode("\xB1", ['', '1', $strComplemento, '0', '', 'Nato-digital', '', 'tmp-inexistente', '1 Kb', $strNome]);
    }
}
