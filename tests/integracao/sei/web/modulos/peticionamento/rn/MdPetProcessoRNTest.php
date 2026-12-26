<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Peticionamento de Processo Novo com banco real (ADR-PET-002, ADR-PET-007 e ADR-PET-008): qualquer falha depois da
 * primeira etapa exclui o processo e os documentos, mostra o resultado ao usuário, avisa o administrador do SEI e não
 * manda e-mail ao usuário; a nova tentativa conclui.
 */
#[CoversClass(MdPetProcessoRN::class)]
final class MdPetProcessoRNTest extends BaseIntegracaoTest
{
    private const MSG_NAO_CONCLUIDO = 'Não foi possível concluir o Peticionamento de Processo Novo, e nenhum processo foi criado. Tente novamente. Se o erro continuar, entre em contato com a gestão do SEI deste órgão.';
    private const MSG_NAO_DESFEITO = 'Não foi possível concluir o Peticionamento de Processo Novo. Não tente novamente. Entre em contato com a gestão do SEI deste órgão e informe o processo <processo>.';
    private const AVISO_ACIONADO = 'SEI Peticionamento: rollback acionado (Peticionamento de Processo Novo)';
    private const AVISO_FALHOU = 'SEI Peticionamento: rollback falhou (Peticionamento de Processo Novo)';

    /**
     * RT-PET-018, RT-PET-019 e RT-PET-021: com e sem arquivos anexados, nada do processo fica no banco.
     *
     * @param array{pontos: list<string>, serie_do_recibo: string, arquivos: int} $preparar
     * @param array{sobras: string, causa: string} $resultadoEsperado
     */
    #[DataProvider('falhasDesfeitas')]
    public function testFalhaExcluiOProcessoEANovaTentativaConclui(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->logarUsuarioExterno(self::USUARIO_A);
        $parametros = $this->montarParametrosDoProcessoNovo('1', $this->gravarArquivosTemporarios($preparar['arquivos']));
        $this->trocarSerieDoReciboSePedido($preparar['serie_do_recibo']);
        $this->fotografar();
        $objRN = new MdPetProcessoRNComFalha($preparar['pontos']);

        // Act
        $objValidacao = self::capturarInfraException(fn() => $objRN->gerarProcedimento($parametros));

        // Assert
        $this->restaurarParametros();
        self::assertSame([self::MSG_NAO_CONCLUIDO], self::listarValidacoes($objValidacao));
        self::assertStringContainsString($resultadoEsperado['causa'], self::lerCausas($objValidacao));
        self::assertSame($resultadoEsperado['sobras'], $this->listarSobras());
        self::assertSame([self::AVISO_ACIONADO], $this->listarEmailsNovos());

        // Act: nova tentativa, sem falha
        $this->fotografar();
        $arrRetorno = (new MdPetProcessoRN())->gerarProcedimento($this->montarParametrosDoProcessoNovo('1', $this->gravarArquivosTemporarios($preparar['arquivos'])));

        // Assert
        self::assertNotNull($arrRetorno[0]->getNumIdReciboPeticionamento());
        self::assertStringContainsString('procedimento+1', $this->listarSobras());
    }

    /** @return iterable<string, array{preparar: array{pontos: list<string>, serie_do_recibo: string, arquivos: int}, resultadoEsperado: array{sobras: string, causa: string}}> */
    public static function falhasDesfeitas(): iterable
    {
        yield 'início da etapa 2' => ['preparar' => ['pontos' => ['etapa 2 inicio'], 'serie_do_recibo' => '', 'arquivos' => 0], 'resultadoEsperado' => ['sobras' => 'protocolo_idx+1', 'causa' => 'Falha forcada em etapa 2 inicio']];
        yield 'fim da etapa 2' => ['preparar' => ['pontos' => ['etapa 2 fim'], 'serie_do_recibo' => '', 'arquivos' => 0], 'resultadoEsperado' => ['sobras' => 'protocolo_idx+1', 'causa' => 'Falha forcada em etapa 2 fim']];
        yield 'core recusa o tipo do recibo na etapa 3' => ['preparar' => ['pontos' => [], 'serie_do_recibo' => self::TIPO_DE_DOCUMENTO_INEXISTENTE, 'arquivos' => 0], 'resultadoEsperado' => ['sobras' => 'lixeira+1 protocolo_idx+2', 'causa' => 'Tipo de documento [999999]']];
        yield 'fim da etapa 2 com três arquivos anexados' => ['preparar' => ['pontos' => ['etapa 2 fim'], 'serie_do_recibo' => '', 'arquivos' => 3], 'resultadoEsperado' => ['sobras' => 'protocolo_idx+1', 'causa' => 'Falha forcada em etapa 2 fim']];
        yield 'core recusa o recibo com três arquivos anexados' => ['preparar' => ['pontos' => [], 'serie_do_recibo' => self::TIPO_DE_DOCUMENTO_INEXISTENTE, 'arquivos' => 3], 'resultadoEsperado' => ['sobras' => 'anexo+3 lixeira+4 protocolo_idx+5', 'causa' => 'Tipo de documento [999999]']];
    }

    /**
     * RT-PET-019 e RT-PET-021: com o desfazimento recusado, nada é desfeito pela metade, a mensagem pede o contato com a
     * gestão do SEI e informa o processo, e o administrador recebe o aviso da falha.
     *
     * @param array{pontos: list<string>} $preparar
     * @param array{sobras: string, causa: string} $resultadoEsperado
     */
    #[DataProvider('falhasAoDesfazer')]
    public function testFalhaAoDesfazerPedeContatoEAvisaOAdministrador(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->logarUsuarioExterno(self::USUARIO_A);
        $parametros = $this->montarParametrosDoProcessoNovo('1');
        $this->fotografar();
        $objRN = new MdPetProcessoRNComFalha($preparar['pontos']);

        // Act
        $objValidacao = self::capturarInfraException(fn() => $objRN->gerarProcedimento($parametros));

        // Assert
        self::assertSame([self::MSG_NAO_DESFEITO], preg_replace(self::PROCESSO_NA_MENSAGEM, '<processo>', self::listarValidacoes($objValidacao)));
        self::assertStringContainsString($resultadoEsperado['causa'], self::lerCausas($objValidacao));
        self::assertSame($resultadoEsperado['sobras'], $this->listarSobras());
        self::assertSame([self::AVISO_FALHOU], $this->listarEmailsNovos());
    }

    /** @return iterable<string, array{preparar: array{pontos: list<string>}, resultadoEsperado: array{sobras: string, causa: string}}> */
    public static function falhasAoDesfazer(): iterable
    {
        yield 'falha na etapa 2 e no desfazimento' => ['preparar' => ['pontos' => ['etapa 2 fim', 'desfazimento fim']], 'resultadoEsperado' => ['sobras' => 'atividade+1 atributo_andamento+1 md_pet_rel_recibo_protoc+1 participante+1 procedimento+1 protocolo+1 protocolo_idx+1 rel_protocolo_assunto+1', 'causa' => 'Falha forcada em desfazimento fim']];
    }

    /**
     * RF-PET-037: no tipo com indicação de interessado, a conclusão sem interessado é recusada com a mensagem da tela, sem
     * gravar nada; com o interessado informado, o processo é aberto.
     *
     * @param array{interessado: string} $preparar
     * @param array{validacoes: list<string>, sobras: string} $resultadoEsperado
     */
    #[DataProvider('listasDeInteressados')]
    public function testTipoComIndicacaoDeInteressadoExigeOInteressado(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->logarUsuarioExterno(self::USUARIO_A);
        $parametros = $this->montarParametrosDoProcessoNovo($this->obterIdTipoDePeticionamento('Distrital'));
        $parametros['hdnListaInteressados'] = $preparar['interessado'] === '' ? '' : (string) $this->obterIdContatoDoUsuario($preparar['interessado']);
        $this->fotografar();

        // Act
        $arrValidacoes = [];
        try {
            (new MdPetProcessoRN())->gerarProcedimento($parametros);
        } catch (InfraException $objValidacao) {
            $arrValidacoes = self::listarValidacoes($objValidacao);
        }

        // Assert
        self::assertSame($resultadoEsperado['validacoes'], $arrValidacoes);
        self::assertMatchesRegularExpression($resultadoEsperado['sobras'], $this->listarSobras());
    }

    /** @return iterable<string, array{preparar: array{interessado: string}, resultadoEsperado: array{validacoes: list<string>, sobras: string}}> */
    public static function listasDeInteressados(): iterable
    {
        yield 'lista de interessados vazia' => ['preparar' => ['interessado' => ''], 'resultadoEsperado' => ['validacoes' => ['Informe o(s) Interessado(s).'], 'sobras' => '/^NADA$/']];
        yield 'um interessado indicado' => ['preparar' => ['interessado' => self::USUARIO_B], 'resultadoEsperado' => ['validacoes' => [], 'sobras' => '/\bprocedimento\+1\b/']];
    }

    /** @return list<string> */
    private function gravarArquivosTemporarios(int $numArquivos): array
    {
        return array_map(fn(int $numIndice): string => $this->gravarArquivoTemporario(), $numArquivos > 0 ? range(1, $numArquivos) : []);
    }

    private function trocarSerieDoReciboSePedido(string $strSerie): void
    {
        if ($strSerie !== '') {
            $this->trocarParametro(self::PARAMETRO_SERIE_RECIBO, $strSerie);
        }
    }
}
