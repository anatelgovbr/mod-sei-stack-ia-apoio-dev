<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Ícones de intimação do Controle de Acessos Externos com banco real (RF-PET-044 e RF-PET-045): cada processo com
 * intimação recebe um único ícone, e a quantidade de consultas ao banco não cresce com as linhas da página nem com as
 * intimações de cada processo. São duas consultas para a página, a do contato do usuário externo e a das intimações, mais
 * uma por processo com ícone, que o core faz ao configurar o acesso externo para assinar o link.
 *
 * Os processos são abertos pelo Processo Novo real, que já concede o acesso externo. As intimações entram direto nas
 * tabelas do módulo, para chegar às quantidades dos casos extremos.
 */
#[CoversClass(PeticionamentoIntegracao::class)]
final class PeticionamentoIntegracaoTest extends BaseIntegracaoTest
{
    private const TIPO_PROCESSO = 'Senado Federal';
    private const PRIMEIRO_ID_INTIMACAO_TESTE = 9000001;
    private const LINHAS_POR_INSERT = 500;
    private const COLUNAS_INTIMACAO = [
        'md_pet_intimacao' => 'id_md_pet_intimacao, id_md_pet_int_tipo_intimacao, sin_tipo_acesso_processo',
        'md_pet_int_protocolo' => 'id_md_pet_int_protocolo, sin_principal, id_md_pet_intimacao, id_protocolo',
        'md_pet_int_rel_dest' => 'id_md_pet_int_rel_dest, sin_ativo, sin_pessoa_juridica, id_md_pet_intimacao, id_contato, id_unidade, data_cadastro, sta_situacao_intimacao',
        'md_pet_rel_int_dest_extern' => 'id_acesso_externo, id_md_pet_int_rel_dest',
    ];

    protected function tearDown(): void
    {
        $this->excluirIntimacoesTeste();
        parent::tearDown();
    }

    /**
     * @param array{processos: int, processos_com_intimacao: int, intimacoes_por_processo: int, processos_com_pendencia: int} $preparar
     * @param array{icones_pendentes: int, icones_cumpridos: int, consultas: int} $resultadoEsperado
     */
    #[DataProvider('paginasControleAcessoExterno')]
    public function testControleAcessoExternoMontaUmIconePorProcessoSemConsultaPorLinhaNemPorIntimacao(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $arrAcessosExternos = $this->garantirProcessosAcessoExterno($preparar['processos']);
        $this->gravarIntimacoes(array_slice($arrAcessosExternos, 0, $preparar['processos_com_intimacao']), $preparar['intimacoes_por_processo'], $preparar['processos_com_pendencia']);
        $this->logarUsuarioExterno(self::USUARIO_A);
        $arrObjAcessoExternoAPI = self::montarAcessosExternosAPI($arrAcessosExternos);
        $numConsultasAntes = $this->contarConsultasSessao();

        // Act
        $arrIcones = (new PeticionamentoIntegracao())->montarAcaoControleAcessoExterno($arrObjAcessoExternoAPI);

        // Assert
        $numConsultas = $this->contarConsultasSessao() - $numConsultasAntes;
        $strIcones = implode('', array_merge([], ...array_values($arrIcones)));
        self::assertSame($resultadoEsperado, [
            'icones_pendentes' => substr_count($strIcones, 'intimacao_controle_de_acessos_externos_pendente.svg'),
            'icones_cumpridos' => substr_count($strIcones, 'intimacao_controle_de_acessos_externos_destaque.svg'),
            'consultas' => $numConsultas,
        ]);
    }

    /** @return iterable<string, array{preparar: array{processos: int, processos_com_intimacao: int, intimacoes_por_processo: int, processos_com_pendencia: int}, resultadoEsperado: array{icones_pendentes: int, icones_cumpridos: int, consultas: int}}> */
    public static function paginasControleAcessoExterno(): iterable
    {
        yield 'página sem processo' => [
            'preparar' => ['processos' => 0, 'processos_com_intimacao' => 0, 'intimacoes_por_processo' => 0, 'processos_com_pendencia' => 0],
            'resultadoEsperado' => ['icones_pendentes' => 0, 'icones_cumpridos' => 0, 'consultas' => 0],
        ];
        yield 'página cheia sem intimação' => [
            'preparar' => ['processos' => 50, 'processos_com_intimacao' => 0, 'intimacoes_por_processo' => 0, 'processos_com_pendencia' => 0],
            'resultadoEsperado' => ['icones_pendentes' => 0, 'icones_cumpridos' => 0, 'consultas' => 2],
        ];
        yield 'página cheia com uma intimação em cada processo' => [
            'preparar' => ['processos' => 50, 'processos_com_intimacao' => 50, 'intimacoes_por_processo' => 1, 'processos_com_pendencia' => 20],
            'resultadoEsperado' => ['icones_pendentes' => 20, 'icones_cumpridos' => 30, 'consultas' => 52],
        ];
        yield 'página cheia com cinquenta intimações em cada processo' => [
            'preparar' => ['processos' => 50, 'processos_com_intimacao' => 50, 'intimacoes_por_processo' => 50, 'processos_com_pendencia' => 20],
            'resultadoEsperado' => ['icones_pendentes' => 20, 'icones_cumpridos' => 30, 'consultas' => 52],
        ];
        yield 'página cheia com mil intimações em um processo' => [
            'preparar' => ['processos' => 50, 'processos_com_intimacao' => 1, 'intimacoes_por_processo' => 1000, 'processos_com_pendencia' => 1],
            'resultadoEsperado' => ['icones_pendentes' => 1, 'icones_cumpridos' => 0, 'consultas' => 3],
        ];
    }

    /**
     * Abre pelo Processo Novo real os processos que faltam para o usuário A ter a quantidade pedida e devolve o acesso
     * externo, o processo e o primeiro documento de cada um.
     *
     * @return list<array{acesso: string, processo: string, documento: string}>
     */
    private function garantirProcessosAcessoExterno(int $numProcessos): array
    {
        $strSql = 'select a.id_acesso_externo as acesso, atv.id_protocolo as processo, min(d.id_documento) as documento'
            . ' from acesso_externo a join participante p on p.id_participante=a.id_participante'
            . ' join atividade atv on atv.id_atividade=a.id_atividade join documento d on d.id_procedimento=atv.id_protocolo'
            . ' where p.id_contato=' . $this->obterIdContatoDoUsuario(self::USUARIO_A)
            . " and a.sta_tipo='" . AcessoExternoRN::$TA_USUARIO_EXTERNO . "' and a.sin_ativo='S'"
            . ' group by a.id_acesso_externo, atv.id_protocolo order by a.id_acesso_externo';

        for ($numProcessosFaltantes = $numProcessos - count($this->linhas($strSql)); $numProcessosFaltantes > 0; $numProcessosFaltantes--) {
            $this->abrirProcessoNovo(self::TIPO_PROCESSO);
        }

        return array_slice($this->linhas($strSql), 0, $numProcessos);
    }

    /**
     * Grava as intimações do usuário A, todas cumpridas, menos a última intimação de cada um dos primeiros processos, que
     * fica pendente de cumprimento.
     *
     * @param list<array{acesso: string, processo: string, documento: string}> $arrAcessosExternos
     */
    private function gravarIntimacoes(array $arrAcessosExternos, int $numIntimacoesProcesso, int $numProcessosPendencia): void
    {
        $this->excluirIntimacoesTeste();
        $numIdContato = $this->obterIdContatoDoUsuario(self::USUARIO_A);
        $numIdTipoIntimacao = (int) $this->linhas('select min(id_md_pet_int_tipo_intimacao) as t from md_pet_int_tipo_intimacao')[0]['t'];
        $numIdIntimacao = self::PRIMEIRO_ID_INTIMACAO_TESTE;
        $arrLinhasTabela = array_fill_keys(array_keys(self::COLUNAS_INTIMACAO), []);

        foreach ($arrAcessosExternos as $numPosicaoProcesso => $arrAcessoExterno) {
            for ($numIntimacao = 1; $numIntimacao <= $numIntimacoesProcesso; $numIntimacao++, $numIdIntimacao++) {
                $bolPendente = $numPosicaoProcesso < $numProcessosPendencia && $numIntimacao === $numIntimacoesProcesso;
                $strSituacao = $bolPendente ? MdPetIntimacaoRN::$INTIMACAO_PENDENTE : MdPetIntimacaoRN::$INTIMACAO_CUMPRIDA_POR_ACESSO;
                $arrLinhasTabela['md_pet_intimacao'][] = '(' . $numIdIntimacao . ', ' . $numIdTipoIntimacao . ", 'I')";
                $arrLinhasTabela['md_pet_int_protocolo'][] = '(' . $numIdIntimacao . ", 'S', " . $numIdIntimacao . ', ' . $arrAcessoExterno['documento'] . ')';
                $arrLinhasTabela['md_pet_int_rel_dest'][] = '(' . $numIdIntimacao . ", 'S', 'N', " . $numIdIntimacao . ', ' . $numIdContato . ', ' . self::UNIDADE . ", now(), '" . $strSituacao . "')";
                $arrLinhasTabela['md_pet_rel_int_dest_extern'][] = '(' . $arrAcessoExterno['acesso'] . ', ' . $numIdIntimacao . ')';
            }
        }

        foreach ($arrLinhasTabela as $strTabela => $arrLinhas) {
            foreach (array_chunk($arrLinhas, self::LINHAS_POR_INSERT) as $arrBlocoLinhas) {
                $this->executar('insert into ' . $strTabela . ' (' . self::COLUNAS_INTIMACAO[$strTabela] . ') values ' . implode(', ', $arrBlocoLinhas));
            }
        }
    }

    private function excluirIntimacoesTeste(): void
    {
        $this->executar('delete from md_pet_rel_int_dest_extern where id_md_pet_int_rel_dest >= ' . self::PRIMEIRO_ID_INTIMACAO_TESTE);
        $this->executar('delete from md_pet_int_rel_dest where id_md_pet_int_rel_dest >= ' . self::PRIMEIRO_ID_INTIMACAO_TESTE);
        $this->executar('delete from md_pet_int_protocolo where id_md_pet_int_protocolo >= ' . self::PRIMEIRO_ID_INTIMACAO_TESTE);
        $this->executar('delete from md_pet_intimacao where id_md_pet_intimacao >= ' . self::PRIMEIRO_ID_INTIMACAO_TESTE);
    }

    /**
     * Linhas da página como o core entrega ao hook: o acesso externo com o processo.
     *
     * @param list<array{acesso: string, processo: string, documento: string}> $arrAcessosExternos
     * @return list<AcessoExternoAPI>
     */
    private static function montarAcessosExternosAPI(array $arrAcessosExternos): array
    {
        $arrObjAcessoExternoAPI = [];
        foreach ($arrAcessosExternos as $arrAcessoExterno) {
            $objProcedimentoAPI = new ProcedimentoAPI();
            $objProcedimentoAPI->setIdProcedimento($arrAcessoExterno['processo']);
            $objAcessoExternoAPI = new AcessoExternoAPI();
            $objAcessoExternoAPI->setIdAcessoExterno($arrAcessoExterno['acesso']);
            $objAcessoExternoAPI->setProcedimento($objProcedimentoAPI);
            $arrObjAcessoExternoAPI[] = $objAcessoExternoAPI;
        }

        return $arrObjAcessoExternoAPI;
    }

    /** Consultas SELECT que a conexão do teste já fez: a diferença entre duas leituras é o que a ação consultou. */
    private function contarConsultasSessao(): int
    {
        return (int) $this->linhas("show session status like 'Com_select'")[0]['Value'];
    }
}
