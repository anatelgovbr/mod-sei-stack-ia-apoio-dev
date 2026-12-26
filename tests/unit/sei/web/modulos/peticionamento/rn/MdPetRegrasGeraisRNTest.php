<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetRegrasGeraisRN.php';
require_once '/opt/sei/web/modulos/peticionamento/PeticionamentoIntegracao.php';
require_once '/opt/sei/web/modulos/peticionamento/dto/MdPetIndisponibilidadeDocDTO.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetIndisponibilidadeDocRN.php';
require_once '/opt/sei/web/modulos/peticionamento/dto/MdPetIntRelTipoRespDTO.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetIntRelTipoRespRN.php';
require_once '/opt/sei/web/modulos/peticionamento/dto/MdPetIntRelTipoRespDestDTO.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetIntRelTipoRespDestRN.php';
require_once '/opt/sei/web/modulos/peticionamento/dto/MdPetIntDestRespostaDTO.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetIntDestRespostaRN.php';
require_once '/opt/sei/web/modulos/peticionamento/bd/MdPetIntSerieBD.php';
require_once '/opt/sei/web/modulos/peticionamento/bd/MdPetIndisponibilidadeDocBD.php';
require_once '/opt/sei/web/modulos/peticionamento/bd/MdPetIntRelTipoRespBD.php';
require_once '/opt/sei/web/modulos/peticionamento/bd/MdPetIntRelTipoRespDestBD.php';
require_once '/opt/sei/web/modulos/peticionamento/bd/MdPetIntDestRespostaBD.php';
require_once '/opt/sei/web/modulos/peticionamento/bd/MdPetIntRelDestinatarioBD.php';
require_once '/opt/sei/web/modulos/peticionamento/bd/MdPetVincTpProcessoBD.php';

#[CoversClass(MdPetRegrasGeraisRN::class)]
final class MdPetRegrasGeraisRNTest extends BaseTest
{
    #[DataProvider('pendencias')]
    public function testVerificaPendenciasPorDestinatarioETipo(
        string $acao, ?string $aceite, string $modalidade, array $tipos, array $prazos, array $respostas, bool $bloqueia
    ): void {
        $livre = new UnidadeAPI();
        $livre->setIdUnidade(10);
        $livre->setSigla('LIVRE');
        $origem = new UnidadeAPI();
        $origem->setIdUnidade(20);
        $origem->setSigla('ORIGEM');
        $this->objBanco->responder('/^SELECT (?!COUNT).* FROM md_pet_int_rel_dest\b/i', [[
            'idunidade' => 20, 'idmdpetintimacao' => 30, 'idmdpetintreldestinatario' => 40,
            'dataaceite' => $aceite, 'nometiporespostaaceita' => $modalidade,
        ]]);
        $this->objBanco->responder('/ FROM md_pet_int_rel_tipo_resp\b/i', array_map(
            static fn(int $id) => ['idmdpetintimacao' => 30, 'idmdpetintreltiporesp' => $id], $tipos
        ));
        $this->objBanco->responder('/ FROM md_pet_int_rel_tpo_res_des\b/i', array_map(
            static fn(array $p) => ['idmdpetintreldest' => 40, 'idmdpetintreltiporesp' => $p[0],
                'datalimite' => $p[1], 'dataprorrogada' => $p[2]], $prazos
        ));
        $this->objBanco->responder('/ FROM md_pet_int_dest_resposta\b/i', array_map(
            static fn(array $r) => ['idmdpetintreldestinatario' => $r[0], 'idmdpetintreltiporesp' => $r[1]], $respostas
        ));

        $mensagem = (new MdPetRegrasGeraisRN())->verificarExistenciaUnidade([[$livre, $origem], $acao]);

        if ($bloqueia) {
            self::assertStringContainsString('ORIGEM', $mensagem);
            self::assertStringNotContainsString('LIVRE', $mensagem);
        } else {
            self::assertSame('', $mensagem);
        }
        self::assertSame([], $this->listarComandos());
    }

    public static function pendencias(): iterable
    {
        $aceite = '2020-01-01 00:00:00';
        $vencido = '2020-01-02 00:00:00';
        $hoje = date('Y-m-d 00:00:00');
        $futuro = '2099-01-01 00:00:00';
        yield 'sem aceite' => ['desativar', null, 'S', [], [], [], true];
        yield 'sem resposta prevista' => ['desativar', $aceite, 'S', [], [], [], false];
        yield 'obrigatoria vence hoje' => ['desativar', $aceite, 'E', [1], [[1, $hoje, null]], [], true];
        yield 'prazo prorrogado' => ['desativar', $aceite, 'F', [1], [[1, $vencido, $futuro]], [], true];
        yield 'prazo vencido' => ['desativar', $aceite, 'E', [1], [[1, $vencido, null]], [], false];
        yield 'facultativa sem prazo' => ['desativar', $aceite, 'F', [1], [], [], true];
        yield 'resposta parcial' => ['desativar', $aceite, 'F', [1, 2], [], [[40, 1]], true];
        yield 'outra pessoa respondeu' => ['desativar', $aceite, 'E', [1], [], [[41, 1]], true];
        yield 'todos respondidos' => ['desativar', $aceite, 'F', [1, 2], [], [[40, 1], [40, 2]], false];
        yield 'tipo indisponivel' => ['desativar', $aceite, 'F', [], [], [], false];
        yield 'exclusao preservada' => ['excluir', $aceite, 'E', [1], [[1, $futuro, null]], [], false];
    }

    #[DataProvider('desativacoes')]
    public function testDesativacaoNoSeiConsideraTambemOProximoLote(bool $pendente, string $resultado): void
    {
        global $SEI_MODULOS;
        $anteriores = $SEI_MODULOS;
        $unidade = new UnidadeDTO();
        $unidade->setNumIdUnidade(20);
        $this->objBanco->responder('/^SELECT .* FROM unidade\b/i', [[
            'idunidade' => 20, 'idcontato' => 21, 'sigla' => 'ORIGEM', 'descricao' => 'Teste', 'sinativo' => 'N',
        ]]);
        $linha = ['idunidade' => 20, 'idmdpetintimacao' => 30, 'idmdpetintreldestinatario' => 501,
            'dataaceite' => '2020-01-01 00:00:00', 'nometiporespostaaceita' => 'S'];
        $primeiroLote = [];
        foreach (range(1, 500) as $id) {
            $primeiroLote[] = ['idmdpetintreldestinatario' => $id] + $linha;
        }
        $this->objBanco->responder('/ FROM md_pet_int_rel_dest\b.*id_md_pet_int_rel_dest\s*>/i',
            $pendente ? [['nometiporespostaaceita' => 'F'] + $linha] : []);
        $this->objBanco->responder('/^SELECT (?!COUNT).* FROM md_pet_int_rel_dest\b/i', $primeiroLote);
        $this->objBanco->responder('/ FROM md_pet_int_rel_tipo_resp\b/i', [['idmdpetintimacao' => 30, 'idmdpetintreltiporesp' => 1]]);
        $SEI_MODULOS = [new PeticionamentoIntegracao()];
        $erro = null;

        try {
            (new UnidadeRN())->desativarRN0484([$unidade]);
        } catch (InfraException $e) {
            $erro = $e;
        } finally {
            $SEI_MODULOS = $anteriores;
        }

        if ($pendente) {
            self::assertNotNull($erro);
            self::assertStringContainsString('ORIGEM', (string) $erro);
        } else {
            self::assertNull($erro, (string) $erro);
        }
        self::assertSame(['abrir', $resultado], $this->objBanco->arrTransacoes);
    }

    public static function desativacoes(): iterable
    {
        yield 'resposta pendente no segundo lote' => [true, 'cancelar'];
        yield 'nenhuma pendencia' => [false, 'confirmar'];
    }
}
