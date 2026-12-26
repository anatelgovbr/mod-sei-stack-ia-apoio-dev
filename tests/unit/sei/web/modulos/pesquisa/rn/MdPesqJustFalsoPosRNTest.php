<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

// O módulo não está na ConfiguracaoSEI dos testes: o diretório entra no autoload da InfraPHP só aqui.
infraAdicionarPath('/opt/sei/web/modulos/pesquisa');

/**
 * RF-PESQ-034 e RF-PESQ-035: a linha da tela de julgamento vale para todas as repetições do trecho no documento.
 * O banco e a sessão são test doubles.
 */
#[CoversClass(MdPesqJustFalsoPosRN::class)]
final class MdPesqJustFalsoPosRNTest extends BaseTest
{
    private const ID_DOCUMENTO = 30;
    private const AUTOR_ORIGINAL = 11;
    private const REPETIDO = ['TELEFONE', '(61)'];
    private const OUTRO = ['ENDERECO', 'Rua A'];

    /**
     * @param list<array{0: string, 1: string}> $arrOcorrencias entidade e trecho, na ordem do documento
     * @param list<string|null> $arrAntes justificativa de cada ocorrência antes de salvar
     * @param list<array{0: int, 1: string|null, 2: string}> $arrLinhas ocorrência da linha, justificativa e se já estava justificada
     * @param list<string|null> $arrEsperado justificativa de cada ocorrência depois; "*" marca a que manteve o autor original
     */
    #[DataProvider('salvamentos')]
    public function testSalvarValeParaTodasAsRepeticoesDoTrecho(array $arrOcorrencias, array $arrAntes, array $arrLinhas, array $arrEsperado): void
    {
        $this->prepararBanco($arrOcorrencias, $arrAntes);

        (new MdPesqJustFalsoPosRN())->salvarPorTrecho(self::montarLinhas($arrLinhas));

        self::assertSame($arrEsperado, $this->apurarJustificativas($arrAntes));
    }

    /** @return iterable<string, array{list<array{0: string, 1: string}>, list<string|null>, list<array{0: int, 1: string|null, 2: string}>, list<string|null>}> */
    public static function salvamentos(): iterable
    {
        $arrOcorrencias = [self::REPETIDO, self::OUTRO, self::REPETIDO, self::REPETIDO];

        yield 'pendente passa a justificado' => [$arrOcorrencias, [null, null, null, null], [[0, 'A', 'N']], ['A', null, 'A', 'A']];
        yield 'mesmo texto com maiúsculas e espaços diferentes' => [[['PESSOA', 'João  Silva'], ['PESSOA', 'JOÃO SILVA']], [null, null], [[0, 'A', 'N']], ['A', 'A']];
        yield 'mesmo texto em outra entidade fica de fora' => [[self::REPETIDO, ['CEP', '(61)']], [null, null], [[0, 'A', 'N']], ['A', null]];
        yield 'justificado em parte e salvo sem mudar o texto completa o que falta' => [$arrOcorrencias, [null, null, 'X', 'Y'], [[2, 'X', 'S']], ['X', null, '*X', '*Y']];
        yield 'justificado em parte e desmarcado' => [$arrOcorrencias, [null, null, 'X', 'Y'], [[2, null, 'S']], [null, null, null, null]];
        yield 'justificado por outro usuário com a tela aberta só completa o que falta' => [$arrOcorrencias, ['X', null, null, 'Y'], [[0, 'A', 'N']], ['*X', null, 'A', '*Y']];
        yield 'texto alterado vale para todas' => [$arrOcorrencias, ['X', null, 'X', 'X'], [[0, 'A', 'S']], ['A', null, 'A', 'A']];
        yield 'texto igual não regrava' => [$arrOcorrencias, ['X', null, 'Y', 'X'], [[0, 'X', 'S']], ['*X', null, '*Y', '*X']];
        yield 'desmarcar remove de todas' => [$arrOcorrencias, ['X', 'Z', 'X', 'X'], [[0, null, 'S']], [null, '*Z', null, null]];
        yield 'duas linhas' => [$arrOcorrencias, [null, 'Z', null, null], [[0, 'A', 'N'], [1, null, 'S']], ['A', null, 'A', 'A']];
        yield 'nenhuma linha' => [$arrOcorrencias, ['X', null, null, null], [], ['*X', null, null, null]];
    }

    /** @param array{0: int, 1: string|null, 2: string} $arrLinha */
    #[DataProvider('salvamentosRecusados')]
    public function testSalvamentoRecusadoNaoGravaNada(array $arrLinha, bool $bolPermitido, string $strMensagem): void
    {
        $this->prepararBanco([self::REPETIDO, self::REPETIDO], [null, null]);
        if (!$bolPermitido) {
            $this->objSessao->negarPermissao(MdPesqJustFalsoPosRN::RECURSO_JUSTIFICAR);
        }

        try {
            (new MdPesqJustFalsoPosRN())->salvarPorTrecho(self::montarLinhas([$arrLinha]));
            self::fail('O salvamento deveria ser recusado.');
        } catch (InfraException $objInfraException) {
            self::assertStringContainsString($strMensagem, (string) $objInfraException);
            self::assertSame([], $this->objBanco->arrComandos);
            self::assertSame(['abrir', 'cancelar'], $this->objBanco->arrTransacoes);
        }
    }

    /** @return iterable<string, array{array{0: int, 1: string|null, 2: string}, bool, string}> */
    public static function salvamentosRecusados(): iterable
    {
        yield 'ocorrência que não é mais do documento' => [[9, 'A', 'N'], true, 'mudou depois que a tela foi aberta'];
        yield 'sem justificativa' => [[0, '', 'N'], true, 'Justificativa não informada'];
        yield 'sem permissão' => [[0, 'A', 'N'], false, 'Acesso negado'];
    }

    /**
     * @param list<array{0: string, 1: string}> $arrOcorrencias
     * @param list<string|null> $arrAntes
     */
    private function prepararBanco(array $arrOcorrencias, array $arrAntes): void
    {
        $arrLinhasOcorrencia = [];
        $arrLinhasJustificativa = [];
        foreach ($arrOcorrencias as $numOrdem => [$strEntidade, $strTrecho]) {
            $arrLinhasOcorrencia[] = self::montarLinha(MdPesqOcorrDadoPessDTO::class, ['IdMdPesqOcorrDadoPess' => 100 + $numOrdem, 'Entidade' => $strEntidade, 'Trecho' => $strTrecho, 'LabelPosition' => $numOrdem]);
            if ($arrAntes[$numOrdem] !== null) {
                $arrJustificativa = self::montarLinha(MdPesqJustFalsoPosDTO::class, ['IdMdPesqJustFalsoPos' => 500 + $numOrdem, 'IdMdPesqOcorrDadoPess' => 100 + $numOrdem, 'Justificativa' => $arrAntes[$numOrdem], 'IdUsuario' => self::AUTOR_ORIGINAL]);
                $arrLinhasJustificativa[] = $arrJustificativa;
                $this->objBanco->responder('/ FROM md_pesq_just_falso_pos WHERE/', [$arrJustificativa], [(string) (100 + $numOrdem)]);
            }
        }
        $this->objBanco->responder('/ FROM md_pesq_ocorr_dado_pess WHERE/', $arrLinhasOcorrencia);
        $this->objBanco->responder('/\bocp\.id_protocolo\s*=/', $arrLinhasJustificativa);
    }

    /**
     * @param list<array{0: int, 1: string|null, 2: string}> $arrLinhas
     * @return list<MdPesqJustFalsoPosDTO>
     */
    private static function montarLinhas(array $arrLinhas): array
    {
        return array_map(static function (array $arrLinha): MdPesqJustFalsoPosDTO {
            $objJustFalsoPosDTO = new MdPesqJustFalsoPosDTO();
            $objJustFalsoPosDTO->setDblIdProtocolo(self::ID_DOCUMENTO);
            $objJustFalsoPosDTO->setNumIdMdPesqOcorrDadoPess(100 + $arrLinha[0]);
            $objJustFalsoPosDTO->setStrJustificativa($arrLinha[1]);
            $objJustFalsoPosDTO->setStrSinJustificadoAntes($arrLinha[2]);

            return $objJustFalsoPosDTO;
        }, $arrLinhas);
    }

    /**
     * Aplica os comandos enviados ao banco sobre as justificativas que existiam.
     *
     * @param list<string|null> $arrAntes
     * @return list<string|null>
     */
    private function apurarJustificativas(array $arrAntes): array
    {
        $arrRet = array_map(static fn(?string $strTexto): ?string => $strTexto === null ? null : '*' . $strTexto, $arrAntes);
        foreach (array_map(self::lerComando(...), $this->objBanco->arrComandos) as $arrComando) {
            self::assertSame('md_pesq_just_falso_pos', $arrComando['tabela']);
            if ($arrComando['filtro'] !== []) {
                $arrRet[$arrComando['filtro']['id_md_pesq_just_falso_pos'] - 500] = null;
                continue;
            }
            $numOrdem = $arrComando['colunas']['id_md_pesq_ocorr_dado_pess'] - 100;
            self::assertNull($arrRet[$numOrdem], 'A ocorrência ficaria com duas justificativas.');
            $arrRet[$numOrdem] = $arrComando['colunas']['justificativa'];
        }

        return $arrRet;
    }
}
