<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Vinculação de Responsável Legal com banco real (ADR-PET-002, ADR-PET-007 e ADR-PET-008): qualquer falha depois da
 * primeira etapa desfaz o que foi gravado, mostra o resultado ao usuário, avisa o administrador do SEI e não manda e-mail
 * ao usuário; a nova tentativa conclui. A recusa antecipada não grava nada.
 */
#[CoversClass(MdPetVinculoUsuExtRN::class)]
final class MdPetVinculoUsuExtRNTest extends BaseIntegracaoTest
{
    private const MSG_NAO_CONCLUIDA = 'Não foi possível concluir a Vinculação de Responsável Legal, e nenhum processo foi criado. Tente novamente. Se o erro continuar, entre em contato com a gestão do SEI deste órgão.';
    private const MSG_NAO_DESFEITA = 'Não foi possível concluir a Vinculação de Responsável Legal. Não tente novamente. Entre em contato com a gestão do SEI deste órgão e informe o processo <processo>.';
    private const AVISO_ACIONADO = 'SEI Peticionamento: rollback acionado (Vinculação de Responsável Legal)';
    private const AVISO_FALHOU = 'SEI Peticionamento: rollback falhou (Vinculação de Responsável Legal)';
    private const CONTEUDO_PDF = "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 200 200]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";

    /**
     * RT-PET-018, RT-PET-019 e RT-PET-021: cada falha deixa só o contato da empresa e o índice dos protocolos excluídos.
     *
     * @param array{sufixo: int, pontos: list<string>, razao_social: string, tipo_inexistente: bool, serie_do_recibo: string, sem_arquivo: bool} $preparar
     * @param array{mensagem: string, sobras: string, causa: string} $resultadoEsperado
     */
    #[DataProvider('falhasDesfeitas')]
    public function testFalhaDesfazTudoEANovaTentativaConclui(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->logarUsuarioExterno(self::USUARIO_A);
        $strTipoDocumento = $preparar['tipo_inexistente'] ? self::TIPO_DE_DOCUMENTO_INEXISTENTE : $this->obterIdTipoDeDocumentoExterno();
        $strRazaoSocialValida = 'Empresa Integracao ' . $preparar['sufixo'] . ' Ltda';
        $this->fotografar();
        $dados = $this->montarDadosDaVinculacao($preparar['sufixo'], $preparar['razao_social'], $strTipoDocumento, self::CONTEUDO_PDF, 'contrato.pdf');
        $this->removerArquivosSePedido($preparar['sem_arquivo']);
        $this->trocarSerieDoReciboSePedido($preparar['serie_do_recibo']);
        $objRN = new MdPetVinculoUsuExtRNComFalha($preparar['pontos']);

        // Act
        $objValidacao = self::capturarInfraException(fn() => $objRN->gerarProcedimentoVinculo($dados));

        // Assert
        $this->restaurarParametros();
        self::assertSame([$resultadoEsperado['mensagem']], self::listarValidacoes($objValidacao));
        self::assertStringContainsString($resultadoEsperado['causa'], self::lerCausas($objValidacao));
        self::assertSame($resultadoEsperado['sobras'], $this->listarSobras());
        self::assertSame([self::AVISO_ACIONADO], $this->listarEmailsNovos());

        // Act: nova tentativa, sem falha e com os dados corrigidos
        $this->fotografar();
        $dadosCorrigidos = $this->montarDadosDaVinculacao($preparar['sufixo'], $strRazaoSocialValida, $this->obterIdTipoDeDocumentoExterno(), self::CONTEUDO_PDF, 'contrato.pdf');
        $objRecibo = (new MdPetVinculoUsuExtRN())->gerarProcedimentoVinculo($dadosCorrigidos);

        // Assert
        self::assertNotNull($objRecibo->getDblIdDocumento());
        self::assertStringContainsString('documento+3', $this->listarSobras());
    }

    /** @return iterable<string, array{preparar: array<string, mixed>, resultadoEsperado: array{mensagem: string, sobras: string, causa: string}}> */
    public static function falhasDesfeitas(): iterable
    {
        $arrBase = ['razao_social' => 'Empresa Integracao Ltda', 'tipo_inexistente' => false, 'serie_do_recibo' => '', 'sem_arquivo' => false, 'pontos' => []];
        yield 'início da etapa 2' => [
            'preparar' => ['sufixo' => 101, 'pontos' => ['etapa 2 inicio']] + $arrBase,
            'resultadoEsperado' => ['mensagem' => self::MSG_NAO_CONCLUIDA, 'sobras' => 'contato+1 protocolo_idx+1', 'causa' => 'Falha forcada em etapa 2 inicio'],
        ];
        yield 'fim da etapa 2' => [
            'preparar' => ['sufixo' => 102, 'pontos' => ['etapa 2 fim']] + $arrBase,
            'resultadoEsperado' => ['mensagem' => self::MSG_NAO_CONCLUIDA, 'sobras' => 'contato+1 protocolo_idx+1', 'causa' => 'Falha forcada em etapa 2 fim'],
        ];
        yield 'início da etapa 3' => [
            'preparar' => ['sufixo' => 103, 'pontos' => ['etapa 3 inicio']] + $arrBase,
            'resultadoEsperado' => ['mensagem' => self::MSG_NAO_CONCLUIDA, 'sobras' => 'anexo+1 contato+1 lixeira+3 protocolo_idx+4', 'causa' => 'Falha forcada em etapa 3 inicio'],
        ];
        yield 'fim da etapa 3' => [
            'preparar' => ['sufixo' => 104, 'pontos' => ['etapa 3 fim']] + $arrBase,
            'resultadoEsperado' => ['mensagem' => self::MSG_NAO_CONCLUIDA, 'sobras' => 'anexo+1 contato+1 lixeira+3 protocolo_idx+4', 'causa' => 'Falha forcada em etapa 3 fim'],
        ];
        yield 'tipo de documento inexistente' => [
            'preparar' => ['sufixo' => 105, 'tipo_inexistente' => true] + $arrBase,
            'resultadoEsperado' => ['mensagem' => self::MSG_NAO_CONCLUIDA, 'sobras' => 'contato+1 protocolo_idx+1', 'causa' => 'Tipo de documento [999999]'],
        ];
        yield 'arquivo removido da pasta temporária' => [
            'preparar' => ['sufixo' => 106, 'sem_arquivo' => true] + $arrBase,
            'resultadoEsperado' => ['mensagem' => self::MSG_NAO_CONCLUIDA, 'sobras' => 'contato+1 protocolo_idx+1', 'causa' => 'file_get_contents'],
        ];
        yield 'core recusa o tipo do recibo' => [
            'preparar' => ['sufixo' => 107, 'serie_do_recibo' => self::TIPO_DE_DOCUMENTO_INEXISTENTE] + $arrBase,
            'resultadoEsperado' => ['mensagem' => self::MSG_NAO_CONCLUIDA, 'sobras' => 'contato+1 protocolo_idx+1', 'causa' => 'fk_documento_serie'],
        ];
    }

    /**
     * RT-PET-019 e RT-PET-021: com o desfazimento recusado, nada é desfeito pela metade, a mensagem pede o contato com a
     * gestão do SEI e informa o processo, e o administrador recebe o aviso da falha.
     *
     * @param array{sufixo: int, pontos: list<string>} $preparar
     * @param array{mensagem: string, sobras: string, causa: string} $resultadoEsperado
     */
    #[DataProvider('falhasAoDesfazer')]
    public function testFalhaAoDesfazerPedeContatoEAvisaOAdministrador(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->logarUsuarioExterno(self::USUARIO_A);
        $this->fotografar();
        $dados = $this->montarDadosDaVinculacao($preparar['sufixo'], 'Empresa Integracao Ltda', $this->obterIdTipoDeDocumentoExterno(), self::CONTEUDO_PDF, 'contrato.pdf');
        $objRN = new MdPetVinculoUsuExtRNComFalha($preparar['pontos']);

        // Act
        $objValidacao = self::capturarInfraException(fn() => $objRN->gerarProcedimentoVinculo($dados));

        // Assert
        self::assertSame([$resultadoEsperado['mensagem']], preg_replace(self::PROCESSO_NA_MENSAGEM, '<processo>', self::listarValidacoes($objValidacao)));
        self::assertStringContainsString($resultadoEsperado['causa'], self::lerCausas($objValidacao));
        self::assertSame($resultadoEsperado['sobras'], $this->listarSobras());
        self::assertSame([self::AVISO_FALHOU], $this->listarEmailsNovos());
    }

    /** @return iterable<string, array{preparar: array{sufixo: int, pontos: list<string>}, resultadoEsperado: array{mensagem: string, sobras: string, causa: string}}> */
    public static function falhasAoDesfazer(): iterable
    {
        yield 'falha na etapa 3 e no desfazimento' => [
            'preparar' => ['sufixo' => 111, 'pontos' => ['etapa 3 fim', 'desfazimento fim']],
            'resultadoEsperado' => ['mensagem' => self::MSG_NAO_DESFEITA, 'sobras' => 'anexo+1 assinatura+2 atividade+11 atributo_andamento+29 contato+1 documento+3 documento_conteudo+3 md_pet_rel_recibo_docanexo+1 md_pet_rel_recibo_protoc+1 md_pet_vinculo+1 md_pet_vinculo_documento+3 md_pet_vinculo_represent+1 participante+6 procedimento+1 protocolo+4 protocolo_idx+4 rel_protocolo_assunto+1 rel_protocolo_protocolo+3 secao_documento+10 versao_secao_documento+9', 'causa' => 'Falha forcada em desfazimento fim'],
        ];
    }

    /**
     * RF-PET-034 e RT-PET-016: com os dados da pessoa jurídica ou o arquivo recusados, a conclusão feita como na tela, que
     * salva o contato da empresa e depois gera a vinculação, para antes de gravar: não salva o contato, não abre processo,
     * não aciona o desfazimento e não manda e-mail.
     *
     * @param array{sufixo: int, razao_social: string, conteudo_arquivo: string, nome_arquivo: string} $preparar
     * @param array{mensagem: string, sobras: string} $resultadoEsperado
     */
    #[DataProvider('recusasAntecipadas')]
    public function testRecusaAntecipadaNaoGravaNada(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->logarUsuarioExterno(self::USUARIO_A);
        $this->fotografar();
        $dados = $this->montarPostDaVinculacao($preparar['sufixo'], $preparar['razao_social'], $this->obterIdTipoDeDocumentoExterno(), $preparar['conteudo_arquivo'], $preparar['nome_arquivo']);
        $objRN = new MdPetVinculoUsuExtRN();

        // Act
        $objValidacao = self::capturarInfraException(function () use ($objRN, $dados): void {
            $dados['idContato'] = $objRN->salvarDadosContatoCnpj($dados);
            $objRN->gerarProcedimentoVinculo($dados);
        });

        // Assert
        self::assertSame([$resultadoEsperado['mensagem']], self::listarValidacoes($objValidacao));
        self::assertSame($resultadoEsperado['sobras'], $this->listarSobras());
        self::assertSame([], $this->listarEmailsNovos());
    }

    /** @return iterable<string, array{preparar: array{sufixo: int, razao_social: string, conteudo_arquivo: string, nome_arquivo: string}, resultadoEsperado: array{mensagem: string, sobras: string}}> */
    public static function recusasAntecipadas(): iterable
    {
        yield 'razão social com termo do filtro' => [
            'preparar' => ['sufixo' => 108, 'razao_social' => 'Empresa innerHTML Ltda', 'conteudo_arquivo' => self::CONTEUDO_PDF, 'nome_arquivo' => 'contrato.pdf'],
            'resultadoEsperado' => ['mensagem' => 'A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança. Revise o que está inserindo e tente novamente.', 'sobras' => 'NADA'],
        ];
        yield 'arquivo HTML com termo do filtro' => [
            'preparar' => ['sufixo' => 121, 'razao_social' => 'Empresa Integracao Ltda', 'conteudo_arquivo' => '<html><body><script>document.cookie</script></body></html>', 'nome_arquivo' => 'contrato.html'],
            'resultadoEsperado' => ['mensagem' => "A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança no arquivo 'contrato.html'. Revise o que está inserindo e tente novamente.", 'sobras' => 'NADA'],
        ];
    }

    private function removerArquivosSePedido(bool $bolRemover): void
    {
        if ($bolRemover) {
            array_map('unlink', glob(DIR_SEI_TEMP . '/integracao_' . getmypid() . '_*') ?: []);
        }
    }

    private function trocarSerieDoReciboSePedido(string $strSerie): void
    {
        if ($strSerie !== '') {
            $this->trocarParametro(self::PARAMETRO_SERIE_RECIBO, $strSerie);
        }
    }
}
