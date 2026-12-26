<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

// O modulo nao esta na ConfiguracaoSEI dos testes: o diretorio entra no autoload da InfraPHP so aqui.
infraAdicionarPath('/opt/sei/web/modulos/relacionamento-institucional');

/**
 * Botão da tela de Cadastro que o Tipo de Controle de Demandas oculta (Referências).
 *
 * O banco e a sessão são test doubles: o teste programa a linha do Tipo e confere o UPDATE enviado ao banco.
 */
#[CoversClass(MdRiTipoControleDemandaRN::class)]
final class MdRiTipoControleDemandaRNTest extends BaseTest
{
    /**
     * @param array{id_tipo: int, linhas: list<array<string, string>>} $preparar
     * @param array{botoes: array{referencias: bool}, consultas: int} $resultadoEsperado
     */
    #[DataProvider('indicadoresDoTipo')]
    public function testObterBotoesOcultosLeOsIndicadoresDoTipoDeControle(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->objBanco->responder('/FROM md_ri_tp_ctrl_demanda\b/', $preparar['linhas']);

        // Act
        $arrBotoesOcultos = MdRiTipoControleDemandaRN::getInstance()->obterBotoesOcultos($preparar['id_tipo']);

        // Assert
        self::assertSame($resultadoEsperado['botoes'], $arrBotoesOcultos);
        self::assertCount($resultadoEsperado['consultas'], $this->listarConsultas());
    }

    /** @return iterable<string, array{0: array<string, mixed>, 1: array<string, mixed>}> */
    public static function indicadoresDoTipo(): iterable
    {
        yield 'tipo oculta Referências' => [
            ['id_tipo' => 5, 'linhas' => [['ocultarreferencias' => 'S']]],
            ['botoes' => ['referencias' => true], 'consultas' => 1],
        ];
        yield 'tipo sem botão oculto' => [
            ['id_tipo' => 5, 'linhas' => [['ocultarreferencias' => 'N']]],
            ['botoes' => ['referencias' => false], 'consultas' => 1],
        ];
        yield 'tipo inexistente' => [
            ['id_tipo' => 9, 'linhas' => []],
            ['botoes' => ['referencias' => false], 'consultas' => 1],
        ];
        yield 'tipo não informado não consulta o banco' => [
            ['id_tipo' => 0, 'linhas' => [['ocultarreferencias' => 'S']]],
            ['botoes' => ['referencias' => false], 'consultas' => 0],
        ];
    }

    #[DataProvider('indicadoresAceitos')]
    public function testAlterarGravaOIndicadorDeBotaoOculto(string $strOcultarReferencias): void
    {
        // Arrange
        $objTipoControleDemandaDTO = self::criarTipoParaAlterar($strOcultarReferencias);

        // Act
        MdRiTipoControleDemandaRN::getInstance()->alterar($objTipoControleDemandaDTO);

        // Assert
        self::assertSame(
            ['sin_ocultar_referencias' => $strOcultarReferencias],
            self::lerIndicadoresGravados($this->objBanco->arrComandos)
        );
    }

    /** @return iterable<string, array{0: string}> */
    public static function indicadoresAceitos(): iterable
    {
        yield 'oculta Referências' => ['S'];
        yield 'mostra Referências' => ['N'];
    }

    /**
     * @param list<string> $arrMensagensEsperadas
     */
    #[DataProvider('indicadoresRecusados')]
    public function testAlterarRecusaIndicadorDeBotaoOcultoInvalido(string $strOcultarReferencias, array $arrMensagensEsperadas): void
    {
        // Arrange
        $objTipoControleDemandaDTO = self::criarTipoParaAlterar($strOcultarReferencias);

        // Act
        $e = self::capturarInfraException(fn() => MdRiTipoControleDemandaRN::getInstance()->alterar($objTipoControleDemandaDTO));

        // Assert
        self::assertSame($arrMensagensEsperadas, self::listarValidacoes($e));
        self::assertSame([], $this->listarComandos());
    }

    /** @return iterable<string, array{0: string, 1: list<string>}> */
    public static function indicadoresRecusados(): iterable
    {
        yield 'Referências com valor desconhecido' => ['X', ['Indicador de ocultar o botão Referências inválido.']];
        yield 'Referências vazio' => ['', ['Indicador de ocultar o botão Referências inválido.']];
        yield 'Referências em minúscula' => ['s', ['Indicador de ocultar o botão Referências inválido.']];
    }

    /**
     * Indicador de resposta parcial só entre demandas do mesmo documento (sin_parcial_mesmo_doc): grava S ou N e recusa o resto.
     *
     * @param list<string> $arrMensagensEsperadas
     */
    #[DataProvider('indicadoresDeParcialMesmoDocumento')]
    public function testAlterarGravaSoIndicadorValidoDeParcialMesmoDocumento(string $strParcialMesmoDocumento, ?string $strGravadoEsperado, array $arrMensagensEsperadas): void
    {
        // Arrange
        $objTipoControleDemandaDTO = self::criarTipoParaAlterar('N');
        $objTipoControleDemandaDTO->setStrParcialMesmoDocumento($strParcialMesmoDocumento);

        // Act
        $arrMensagens = [];
        try {
            MdRiTipoControleDemandaRN::getInstance()->alterar($objTipoControleDemandaDTO);
        } catch (InfraException $e) {
            $arrMensagens = self::listarValidacoes($e);
        }

        // Assert
        self::assertSame(
            ['gravado' => $strGravadoEsperado, 'mensagens' => $arrMensagensEsperadas],
            ['gravado' => self::lerIndicadoresGravados($this->objBanco->arrComandos, 'sin_parcial_')['sin_parcial_mesmo_doc'] ?? null, 'mensagens' => $arrMensagens]
        );
    }

    /** @return iterable<string, array{0: string, 1: ?string, 2: list<string>}> */
    public static function indicadoresDeParcialMesmoDocumento(): iterable
    {
        $arrInvalido = ['Indicador de resposta parcial só entre demandas do mesmo documento inválido.'];

        yield 'marcado grava S' => ['S', 'S', []];
        yield 'desmarcado grava N' => ['N', 'N', []];
        yield 'valor desconhecido recusado' => ['X', null, $arrInvalido];
        yield 'vazio recusado' => ['', null, $arrInvalido];
    }

    private static function criarTipoParaAlterar(string $strOcultarReferencias): MdRiTipoControleDemandaDTO
    {
        $objTipoControleDemandaDTO = new MdRiTipoControleDemandaDTO();
        $objTipoControleDemandaDTO->setNumIdTipoControleDemanda(5);
        $objTipoControleDemandaDTO->setStrOcultarReferencias($strOcultarReferencias);
        foreach (MdRiTipoControleDemandaDTO::RELACIONAMENTOS_AGREGADOS as $strRelacionamento) {
            $objTipoControleDemandaDTO->{'setArr' . $strRelacionamento}([]);
        }
        return $objTipoControleDemandaDTO;
    }

    /**
     * Indicadores gravados no UPDATE do Tipo de Controle de Demandas.
     *
     * @param list<array{sql: string, bind: mixed}> $arrComandos
     * @return array<string, mixed>
     */
    private static function lerIndicadoresGravados(array $arrComandos, string $strPrefixo = 'sin_ocultar_'): array
    {
        $arrIndicadores = [];
        foreach ($arrComandos as $arrComando) {
            $arrLido = self::lerComando($arrComando);
            if ($arrLido['tabela'] !== 'md_ri_tp_ctrl_demanda') {
                continue;
            }
            foreach ($arrLido['colunas'] as $strColuna => $strValor) {
                $arrNome = explode('.', $strColuna);
                $strNome = end($arrNome);
                if (str_starts_with($strNome, $strPrefixo)) {
                    $arrIndicadores[$strNome] = $strValor;
                }
            }
        }
        ksort($arrIndicadores);
        return $arrIndicadores;
    }
}
