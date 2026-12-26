<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Alteração de Responsável Legal com banco real (ADR-PET-002, ADR-PET-007 e ADR-PET-008): o usuário B assume a empresa do
 * usuário A. Na falha, o documento sai, o responsável legal anterior volta, o administrador do SEI recebe os avisos dos
 * dois desfazimentos e a nova tentativa conclui.
 */
#[CoversClass(MdPetVincRepresentantRN::class)]
final class MdPetVincRepresentantRNTest extends BaseIntegracaoTest
{
    private const MSG_NAO_CONCLUIDA = 'Não foi possível concluir a alteração do Responsável Legal, e nada foi alterado. Tente novamente. Se o erro continuar, entre em contato com a gestão do SEI deste órgão.';
    private const AVISO_ALTERACAO = 'SEI Peticionamento: rollback acionado (Alteração de Responsável Legal)';
    private const AVISO_ENCERRAMENTO = 'SEI Peticionamento: rollback acionado (Encerramento do Responsável Legal)';
    private const CONTEUDO_PDF = "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 200 200]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";

    /**
     * RT-PET-018, RT-PET-019 e RT-PET-021: a falha real do core na Alteração desfaz os dois lados, e o responsável legal
     * anterior continua ativo.
     *
     * @param array{sufixo: int, tipo_inexistente: bool, serie_do_recibo: string} $preparar
     * @param array{mensagem: string, sobras: string, causa: string, responsaveis: string} $resultadoEsperado
     */
    #[DataProvider('falhasDesfeitas')]
    public function testFalhaDesfazOsDoisLadosEANovaTentativaConclui(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $arrVinculo = $this->vincularEmpresa($preparar['sufixo']);
        $this->logarUsuarioExterno(self::USUARIO_B);
        $strTipoDocumento = $preparar['tipo_inexistente'] ? self::TIPO_DE_DOCUMENTO_INEXISTENTE : $this->obterIdTipoDeDocumentoExterno();
        $dados = $this->montarDadosDaAlteracao($preparar['sufixo'], $arrVinculo['vinculo'], $strTipoDocumento);
        $this->trocarSerieDoReciboSePedido($preparar['serie_do_recibo']);
        $this->fotografar();

        // Act
        $objValidacao = self::capturarInfraException(fn() => (new MdPetVincRepresentantRN())->realizarProcessosAlteracaoResponsavelLegal($dados));

        // Assert
        $this->restaurarParametros();
        self::assertSame([$resultadoEsperado['mensagem']], self::listarValidacoes($objValidacao));
        self::assertStringContainsString($resultadoEsperado['causa'], self::lerCausas($objValidacao));
        self::assertSame($resultadoEsperado['sobras'], $this->listarSobras());
        self::assertSame([self::AVISO_ALTERACAO, self::AVISO_ENCERRAMENTO], $this->listarEmailsNovos());
        self::assertSame($resultadoEsperado['responsaveis'], $this->listarResponsaveis($arrVinculo['vinculo']));

        // Act: nova tentativa, sem falha e com os dados corrigidos
        $dadosCorrigidos = $this->montarDadosDaAlteracao($preparar['sufixo'], $arrVinculo['vinculo'], $this->obterIdTipoDeDocumentoExterno());
        $strRecibo = (new MdPetVincRepresentantRN())->realizarProcessosAlteracaoResponsavelLegal($dadosCorrigidos);

        // Assert
        self::assertNotSame('', (string) $strRecibo);
        self::assertSame('T A', $this->listarResponsaveis($arrVinculo['vinculo']));
    }

    /** @return iterable<string, array{preparar: array<string, mixed>, resultadoEsperado: array{mensagem: string, sobras: string, causa: string, responsaveis: string}}> */
    public static function falhasDesfeitas(): iterable
    {
        yield 'tipo de documento inexistente' => [
            'preparar' => ['sufixo' => 201, 'tipo_inexistente' => true, 'serie_do_recibo' => ''],
            'resultadoEsperado' => ['mensagem' => self::MSG_NAO_CONCLUIDA, 'sobras' => 'NADA', 'causa' => 'Tipo de documento [999999]', 'responsaveis' => 'A'],
        ];
        yield 'core recusa o tipo do recibo' => [
            'preparar' => ['sufixo' => 202, 'tipo_inexistente' => false, 'serie_do_recibo' => self::TIPO_DE_DOCUMENTO_INEXISTENTE],
            'resultadoEsperado' => ['mensagem' => self::MSG_NAO_CONCLUIDA, 'sobras' => 'NADA', 'causa' => 'fk_documento_serie', 'responsaveis' => 'A'],
        ];
    }

    /**
     * RT-PET-018: falha nas etapas da Alteração, depois do encerramento, desfaz o que a etapa confirmou. Os andamentos ficam
     * no histórico, porque o processo continua existindo, e o core mantém o participante do acesso externo cancelado, sem
     * acesso nenhum.
     *
     * @param array{sufixo: int, pontos: list<string>} $preparar
     * @param array{mensagem: string, sobras: string, causa: string, emails: list<string>} $resultadoEsperado
     */
    #[DataProvider('falhasDasEtapas')]
    public function testFalhaNasEtapasDesfazOQueFoiConfirmado(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $arrVinculo = $this->vincularEmpresa($preparar['sufixo']);
        $this->logarUsuarioExterno(self::USUARIO_B);
        $dados = $this->montarDadosDaAlteracao($preparar['sufixo'], $arrVinculo['vinculo'], $this->obterIdTipoDeDocumentoExterno());
        $dadosAlteracao = (new MdPetVincRepresentantRN())->prepararProcessosAlteracaoResponsavelLegal($dados);
        $this->garantirConexao();
        $this->fotografar();
        $objRN = new MdPetVinculoUsuExtRNComFalha($preparar['pontos']);

        // Act
        $objValidacao = self::capturarInfraException(fn() => $objRN->gerarProcedimentoVinculoAlteracaoResponsavelLegal($dadosAlteracao));

        // Assert
        self::assertSame([$resultadoEsperado['mensagem']], self::listarValidacoes($objValidacao));
        self::assertStringContainsString($resultadoEsperado['causa'], self::lerCausas($objValidacao));
        self::assertSame($resultadoEsperado['sobras'], $this->listarSobras());
        self::assertSame($resultadoEsperado['emails'], $this->listarEmailsNovos());
    }

    /** @return iterable<string, array{preparar: array{sufixo: int, pontos: list<string>}, resultadoEsperado: array{mensagem: string, sobras: string, causa: string, emails: list<string>}}> */
    public static function falhasDasEtapas(): iterable
    {
        yield 'fim da etapa 2' => [
            'preparar' => ['sufixo' => 203, 'pontos' => ['etapa 2 fim']],
            'resultadoEsperado' => ['mensagem' => self::MSG_NAO_CONCLUIDA, 'sobras' => 'NADA', 'causa' => 'Falha forcada em etapa 2 fim', 'emails' => [self::AVISO_ALTERACAO]],
        ];
        yield 'início da etapa 3' => [
            'preparar' => ['sufixo' => 204, 'pontos' => ['etapa 3 inicio']],
            'resultadoEsperado' => ['mensagem' => self::MSG_NAO_CONCLUIDA, 'sobras' => 'anexo+1 atividade+13 atributo_andamento+31 lixeira+3 participante+1 protocolo_idx+3', 'causa' => 'Falha forcada em etapa 3 inicio', 'emails' => [self::AVISO_ALTERACAO]],
        ];
        yield 'fim da etapa 3' => [
            'preparar' => ['sufixo' => 205, 'pontos' => ['etapa 3 fim']],
            'resultadoEsperado' => ['mensagem' => self::MSG_NAO_CONCLUIDA, 'sobras' => 'anexo+1 atividade+13 atributo_andamento+31 lixeira+3 participante+1 protocolo_idx+3', 'causa' => 'Falha forcada em etapa 3 fim', 'emails' => [self::AVISO_ALTERACAO]],
        ];
    }

    /** @return array<string, mixed> */
    private function montarDadosDaAlteracao(int $numSufixo, int $numIdVinculo, string $strTipoDocumento): array
    {
        $dados = $this->montarDadosDaVinculacao($numSufixo, 'Empresa Integracao ' . $numSufixo . ' Ltda', $strTipoDocumento, self::CONTEUDO_PDF, 'contrato.pdf');
        $_POST['hdnIdVinculo'] = (string) $numIdVinculo;
        $_POST['txtNumeroCpfResponsavel'] = self::CPF_B;
        $dados['hdnIdVinculo'] = (string) $numIdVinculo;
        $dados['txtNumeroCpfResponsavel'] = self::CPF_B;
        $dados['isAlteracaoCrud'] = true;
        return $dados;
    }

    private function listarResponsaveis(int $numIdVinculo): string
    {
        $arrEstados = array_column($this->linhas('select sta_estado as e from md_pet_vinculo_represent where id_md_pet_vinculo=' . $numIdVinculo . ' order by id_md_pet_vinculo_represent'), 'e');
        return implode(' ', $arrEstados);
    }

    private function trocarSerieDoReciboSePedido(string $strSerie): void
    {
        if ($strSerie !== '') {
            $this->trocarParametro(self::PARAMETRO_SERIE_RECIBO, $strSerie);
        }
    }
}
