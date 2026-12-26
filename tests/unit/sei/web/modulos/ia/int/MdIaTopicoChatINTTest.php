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
 * Trecho do resultado da pesquisa de tópicos: mostra onde o termo foi encontrado, na pergunta, na resposta
 * ou no nome original de um arquivo avulso da interação. O banco e a sessão são test doubles.
 */
#[CoversClass(MdIaTopicoChatINT::class)]
final class MdIaTopicoChatINTTest extends BaseTest
{
    /**
     * @param string $strPalavrasPesquisa
     * @param array<string, mixed>|null $arrTrechoEsperado
     */
    #[DataProvider('identificadoresDeTopico')]
    public function testSelecionarTopicoSoConsultaOBancoComIdentificadorInteiroPositivo(string $strIdTopico, bool $bolConsultaEsperada): void
    {
        // Arrange
        $arrDados = ['id' => $strIdTopico];

        // Act
        MdIaTopicoChatINT::selecionarTopico($arrDados);

        // Assert
        $bolConsultou = false;
        foreach ($this->objBanco->arrConsultas as $arrConsulta) {
            $bolConsultou = $bolConsultou || (bool)preg_match('/ FROM md_ia_topico_chat\b/', $arrConsulta['sql']);
        }
        self::assertSame($bolConsultaEsperada, $bolConsultou);
    }

    /** @return iterable<string, array{string, bool}> */
    public static function identificadoresDeTopico(): iterable
    {
        yield 'inteiro positivo' => ['3', true];
        yield 'notação científica' => ['1e3', false];
        yield 'decimal' => ['1.5', false];
        yield 'espaço antes do número' => [' 3', false];
        yield 'texto' => ['abc', false];
        yield 'vazio' => ['', false];
    }

    #[DataProvider('termosPesquisados')]
    public function testPesquisarTopicosMostraOTrechoOndeOTermoFoiEncontrado(string $strPalavrasPesquisa, ?array $arrTrechoEsperado): void
    {
        // Arrange
        $this->objBanco->responder('/ FROM md_ia_interacao_arq_avulso\b/', [
            ['idmdiainteracaochat' => 7, 'nomeoriginal' => 'roteiro-instalacao.txt'],
        ]);
        $this->objBanco->responder('/ FROM md_ia_interacao_chat\b/', [
            ['idmdiainteracaochat' => 7, 'idmdiatopicochat' => 3, 'pergunta' => 'O que diz este arquivo?', 'resposta' => 'Explica a imagem.', 'dthcadastro' => '2026-11-24 14:51:18'],
        ]);
        $this->objBanco->responder('/ FROM md_ia_topico_chat\b/', [
            ['idmdiatopicochat' => 3, 'nome' => 'Teste de funcionamento', 'dthcadastro' => '2026-11-24 14:50:00'],
        ]);

        // Act
        $arrResultado = MdIaTopicoChatINT::pesquisarTopicos($strPalavrasPesquisa);

        // Assert
        self::assertSame($arrTrechoEsperado, $arrResultado['topicos'][0]['trecho']);
    }

    /** @return iterable<string, array{0: string, 1: array<string, mixed>|null}> */
    public static function termosPesquisados(): iterable
    {
        yield 'termo só no nome do arquivo' => ['roteiro-instala', [
            'inicio' => false,
            'fim' => false,
            'segmentos' => [['texto' => 'roteiro-instala', 'destaque' => true], ['texto' => 'cao.txt', 'destaque' => false]],
        ]];
        yield 'termo na pergunta e no nome do arquivo' => ['arquivo', [
            'inicio' => false,
            'fim' => false,
            'segmentos' => [['texto' => 'O que diz este ', 'destaque' => false], ['texto' => 'arquivo', 'destaque' => true], ['texto' => '?', 'destaque' => false]],
        ]];
        yield 'termo só no nome do tópico' => ['funcionamento', null];
    }

    /**
     * @param int $numTotalTopicos
     * @param mixed $numDeslocamento
     * @param int[] $arrIdsEsperados
     * @param bool $bolTemMaisEsperado
     */
    #[DataProvider('cenariosPaginacaoPesquisaTopicos')]
    public function testPesquisarTopicosRetornaResultadosEmLotesDeQuinze(
        int $numTotalTopicos,
        mixed $numDeslocamento,
        array $arrIdsEsperados,
        bool $bolTemMaisEsperado
    ): void {
        // Arrange
        $arrTopicosBanco = [];
        $arrInteracoesBanco = [];
        for ($i = 1; $i <= $numTotalTopicos; $i++) {
            $arrTopicosBanco[] = [
                'idmdiatopicochat' => $i,
                'nome' => 'Tópico pesquisa ' . $i,
                'dthcadastro' => '2026-11-24 14:50:00',
            ];
            $arrInteracoesBanco[] = [
                'idmdiainteracaochat' => $i * 10,
                'idmdiatopicochat' => $i,
                'pergunta' => 'Pergunta pesquisa ' . $i,
                'resposta' => 'Resposta ' . $i,
                'dthcadastro' => '2026-11-24 14:51:18',
            ];
        }
        $this->objBanco->responder('/ FROM md_ia_interacao_chat\b/', array_reverse($arrInteracoesBanco));
        $this->objBanco->responder('/ FROM md_ia_topico_chat\b/', $arrTopicosBanco);

        // Act
        $arrResultado = MdIaTopicoChatINT::pesquisarTopicos('pesquisa', $numDeslocamento);

        // Assert
        $arrIdsRetornados = array_column($arrResultado['topicos'], 'idTopico');
        self::assertSame($arrIdsEsperados, $arrIdsRetornados);
        self::assertSame($bolTemMaisEsperado, $arrResultado['temMais']);
    }

    /** @return iterable<string, array{int, mixed, int[], bool}> */
    public static function cenariosPaginacaoPesquisaTopicos(): iterable
    {
        yield 'lote inicial de 15 com resultados restantes' => [
            20,
            0,
            range(20, 6),
            true,
        ];
        yield 'segundo lote acrescenta os 5 restantes sem mais resultados' => [
            20,
            15,
            range(5, 1),
            false,
        ];
        yield 'exatamente 15 resultados encerra sem temMais' => [
            15,
            0,
            range(15, 1),
            false,
        ];
        yield 'deslocamento além do total não retorna novos tópicos' => [
            15,
            15,
            [],
            false,
        ];
        yield 'deslocamento em texto numérico válido' => [
            18,
            '15',
            [3, 2, 1],
            false,
        ];
        yield 'deslocamento inválido normalizado para zero' => [
            18,
            'abc',
            range(18, 4),
            true,
        ];
        yield 'deslocamento negativo normalizado para zero' => [
            18,
            -5,
            range(18, 4),
            true,
        ];
    }
}
