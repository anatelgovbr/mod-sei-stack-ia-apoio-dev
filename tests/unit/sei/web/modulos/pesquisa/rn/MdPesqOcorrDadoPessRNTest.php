<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

// O módulo não está na ConfiguracaoSEI dos testes: o diretório entra no autoload da InfraPHP só aqui.
infraAdicionarPath('/opt/sei/web/modulos/pesquisa');

/**
 * RF-PESQ-031: o alerta só considera o documento público de processo público com detecção concluída, porque a
 * detecção que deixou de valer continua gravada.
 * RF-PESQ-054: a nova detecção herda as justificativas de falso positivo. O banco e a sessão são test doubles.
 */
#[CoversClass(MdPesqOcorrDadoPessRN::class)]
final class MdPesqOcorrDadoPessRNTest extends BaseTest
{
    private const AUTOR = ['IdUsuario' => 11, 'IdUnidade' => 22, 'DataJustificativa' => '2026-01-02 03:04:05'];

    /** @param callable(MdPesqOcorrDadoPessRN): mixed $fnConsulta */
    #[DataProvider('consultasDoAlerta')]
    public function testConsultaDoAlertaSoTrazDeteccaoVigenteDeDocumentoPublico(callable $fnConsulta): void
    {
        $fnConsulta(new MdPesqOcorrDadoPessRN());

        $arrSql = array_values(array_filter(array_column($this->objBanco->arrConsultas, 'sql'), static fn(string $strSql): bool => str_contains($strSql, ' FROM md_pesq_ocorr_dado_pess')));
        self::assertNotEmpty($arrSql);
        self::assertMatchesRegularExpression('/\bdoc\.sta_nivel_acesso_local\s*=/', $arrSql[0]);
        self::assertMatchesRegularExpression('/\bprocedimento\.sta_nivel_acesso_local\s*=/', $arrSql[0]);
        self::assertMatchesRegularExpression('/\bctrl\.sta_status\s*=/', $arrSql[0]);
        self::assertMatchesRegularExpression('/\bfila\.id_md_pesq_fila_dado_pess\s+IS NULL/i', $arrSql[0]);
    }

    /** @return iterable<string, array{callable(MdPesqOcorrDadoPessRN): mixed}> */
    public static function consultasDoAlerta(): iterable
    {
        yield 'ícones e aviso da árvore' => [static fn(MdPesqOcorrDadoPessRN $objRN) => $objRN->listarSituacaoDocumentos([20])];
        yield 'página de alertas' => [static fn(MdPesqOcorrDadoPessRN $objRN) => $objRN->listarPorProcedimento(20)];
    }

    /**
     * @param list<array{0: string, 1: string, 2: string|null}> $arrAntigas entidade, trecho e justificativa, na ordem do documento
     * @param list<array{0: string, 1: string}> $arrNovas entidade e trecho, na ordem do documento
     * @param list<string|null> $arrEsperado justificativa de cada ocorrência nova
     */
    #[DataProvider('novasDeteccoes')]
    public function testNovaDeteccaoHerdaAsJustificativas(array $arrAntigas, array $arrNovas, array $arrEsperado): void
    {
        $this->prepararAntigas($arrAntigas);

        (new MdPesqOcorrDadoPessRN())->substituirPorDocumento(self::montarDeteccao($arrNovas));

        self::assertSame($arrEsperado, $this->listarJustificativasGravadas(count($arrNovas)));
        self::assertSame(['abrir', 'confirmar'], $this->objBanco->arrTransacoes);
    }

    /** @return iterable<string, array{list<array{0: string, 1: string, 2: string|null}>, list<array{0: string, 1: string}>, list<string|null>}> */
    public static function novasDeteccoes(): iterable
    {
        $arrJoao = ['PESSOA', 'João', 'A'];
        $arrMaria = ['PESSOA', 'Maria', 'B'];

        yield 'trechos mudaram de posição' => [[$arrJoao, $arrMaria], [['PESSOA', 'Maria'], ['PESSOA', 'João']], ['B', 'A']];
        yield 'maiúsculas e espaços diferentes' => [[['PESSOA', 'João da  Silva', 'A']], [['PESSOA', 'JOÃO DA SILVA']], ['A']];
        yield 'trecho novo fica pendente' => [[$arrJoao], [['PESSOA', 'José'], ['PESSOA', 'João']], [null, 'A']];
        yield 'texto alterado fica pendente' => [[$arrJoao], [['PESSOA', 'João Souza']], [null]];
        yield 'mesmo texto em outra entidade fica pendente' => [[$arrJoao], [['ENDERECO', 'João']], [null]];
        yield 'todas justificadas e mais repetições' => [[['PESSOA', 'João', 'A'], ['PESSOA', 'João', 'B']], array_fill(0, 4, ['PESSOA', 'João']), ['A', 'B', 'B', 'B']];
        yield 'só parte justificada mantém a ordem' => [[['PESSOA', 'João', null], ['PESSOA', 'João', 'A'], ['PESSOA', 'João', null]], array_fill(0, 5, ['PESSOA', 'João']), [null, 'A', null, null, null]];
        yield 'só parte justificada e menos repetições mantém a quantidade' => [[['PESSOA', 'João', null], ['PESSOA', 'João', 'A'], ['PESSOA', 'João', 'B']], [['PESSOA', 'João'], ['PESSOA', 'João']], ['B', 'A']];
        yield 'nada justificado' => [[['PESSOA', 'João', null]], [['PESSOA', 'João']], [null]];
        yield 'nova detecção sem ocorrência' => [[$arrJoao], [], []];
    }

    #[DataProvider('novasDeteccoesComFalha')]
    public function testFalhaAoGravarCancelaATroca(string $strEntidade): void
    {
        $this->prepararAntigas([['PESSOA', 'João', 'A']]);
        $objCtrlDadoPessDTO = self::montarDeteccao([['PESSOA', 'João'], [$strEntidade, 'João']]);

        try {
            (new MdPesqOcorrDadoPessRN())->substituirPorDocumento($objCtrlDadoPessDTO);
            self::fail('A troca deveria falhar.');
        } catch (InfraException $objInfraException) {
            self::assertSame(['abrir', 'cancelar'], $this->objBanco->arrTransacoes);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function novasDeteccoesComFalha(): iterable
    {
        yield 'ocorrência sem entidade' => [''];
    }

    /** @param list<array{0: string, 1: string, 2: string|null}> $arrAntigas */
    private function prepararAntigas(array $arrAntigas): void
    {
        $arrOcorrencias = [];
        $arrJustificativas = [];
        foreach ($arrAntigas as $numOrdem => [$strEntidade, $strTrecho, $strJustificativa]) {
            $numId = 100 + $numOrdem;
            $arrOcorrencias[] = self::montarLinha(MdPesqOcorrDadoPessDTO::class, ['IdMdPesqOcorrDadoPess' => $numId, 'Entidade' => $strEntidade, 'Trecho' => $strTrecho, 'LabelPosition' => $numOrdem]);
            if ($strJustificativa !== null) {
                $arrJustificativas[] = self::montarLinha(MdPesqJustFalsoPosDTO::class, ['IdMdPesqOcorrDadoPess' => $numId, 'Justificativa' => $strJustificativa] + self::AUTOR);
            }
        }
        // O banco devolve as ocorrências sem ordem garantida.
        $this->objBanco->responder('/ FROM md_pesq_ocorr_dado_pess\b/', array_reverse($arrOcorrencias));
        $this->objBanco->responder('/ FROM .*\bmd_pesq_just_falso_pos\b/', $arrJustificativas);
    }

    /** @param list<array{0: string, 1: string}> $arrNovas */
    private static function montarDeteccao(array $arrNovas): MdPesqCtrlDadoPessDTO
    {
        $arrObjOcorrDadoPessDTO = [];
        foreach ($arrNovas as $numOrdem => [$strEntidade, $strTrecho]) {
            $objOcorrDadoPessDTO = new MdPesqOcorrDadoPessDTO();
            $objOcorrDadoPessDTO->setDblIdProtocolo(30);
            $objOcorrDadoPessDTO->setDblIdProcedimento(20);
            $objOcorrDadoPessDTO->setStrEntidade($strEntidade);
            $objOcorrDadoPessDTO->setStrTrecho($strTrecho);
            $objOcorrDadoPessDTO->setNumLabelPosition($numOrdem);
            $arrObjOcorrDadoPessDTO[] = $objOcorrDadoPessDTO;
        }

        $objCtrlDadoPessDTO = new MdPesqCtrlDadoPessDTO();
        $objCtrlDadoPessDTO->setDblIdProtocolo(30);
        $objCtrlDadoPessDTO->setDblIdProcedimento(20);
        $objCtrlDadoPessDTO->setStrHashConteudo('hash-novo');
        $objCtrlDadoPessDTO->setArrObjMdPesqOcorrDadoPessDTO($arrObjOcorrDadoPessDTO);

        return $objCtrlDadoPessDTO;
    }

    /**
     * Justificativa gravada para cada ocorrência nova, na ordem do documento. Confere também o autor original.
     *
     * @return list<string|null>
     */
    private function listarJustificativasGravadas(int $numNovas): array
    {
        $arrInclusoes = array_filter($this->objBanco->arrComandos, static fn(array $arrComando): bool => str_starts_with($arrComando['sql'], 'INSERT'));
        $arrIdNova = [];
        $arrRet = [];
        foreach (array_map(self::lerComando(...), $arrInclusoes) as ['tabela' => $strTabela, 'colunas' => $arrColunas]) {
            if ($strTabela === 'md_pesq_ocorr_dado_pess') {
                $arrIdNova[$arrColunas['id_md_pesq_ocorr_dado_pess']] = count($arrIdNova);
                $arrRet[] = null;
            } elseif ($strTabela === 'md_pesq_just_falso_pos') {
                self::assertSame(['11', '22'], [$arrColunas['id_usuario'], $arrColunas['id_unidade']]);
                self::assertStringContainsString('2026', $arrColunas['dth_justificativa']);
                $arrRet[$arrIdNova[$arrColunas['id_md_pesq_ocorr_dado_pess']]] = $arrColunas['justificativa'];
            }
        }
        self::assertCount($numNovas, $arrIdNova);

        return $arrRet;
    }
}
