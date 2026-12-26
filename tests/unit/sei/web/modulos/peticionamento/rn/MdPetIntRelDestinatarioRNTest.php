<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetIntRelDestinatarioRN.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetIntAcessoExternoDocumentoRN.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetIntAceiteRN.php';
require_once '/opt/sei/web/modulos/peticionamento/dto/MdPetIntAceiteDTO.php';
require_once '/opt/sei/web/modulos/peticionamento/bd/MdPetIntAceiteBD.php';

#[CoversClass(MdPetIntRelDestinatarioRN::class)]
final class MdPetIntRelDestinatarioRNTest extends BaseTest
{
    #[DataProvider('cenariosDeCumprimento')]
    public function testVerificaCumprimentoGeralSemConsultarAlemDeUmaPendenciaDecisiva(
        int $numIntimacoes,
        array $arrIntimacoesAceitas,
        bool $bolRepresenta,
        bool $bolCumprimentoGeral,
        int $numConsultasAceiteEsperado,
        array $arrIntimacoesEmNomeProprio = []
    ): void {
        $this->objSessaoExterna->setAtributo('ID_USUARIO_EXTERNO', 100);
        $this->objBanco->responder('/^SELECT .* FROM usuario\b/i', [['idcontato' => 200]]);
        $this->objBanco->responder('/^SELECT COUNT.* FROM contato\b/i', [['total' => 1]]);
        $this->objBanco->responder('/^SELECT .* FROM contato\b/i', [['idcontato' => 200, 'nome' => 'Contato', 'email' => null]]);
        $arrIntimacoes = [];
        foreach (range(1, $numIntimacoes) as $numIdIntimacao) {
            $arrIntimacoes[] = ['iddocumento' => 300, 'sinprincipal' => 'S', 'idmdpetintimacao' => $numIdIntimacao];
            $this->objBanco->responder('/^SELECT DISTINCT .* FROM md_pet_int_rel_dest\b/i', [[
                'idmdpetintimacao' => $numIdIntimacao,
                'datacadastro' => null,
                'idmdpetintreldestinatario' => 500 + $numIdIntimacao,
                'stasituacaointimacao' => null,
                'sinpessoajuridica' => $numIdIntimacao % 2 ? 'S' : 'N',
                'idcontato' => in_array($numIdIntimacao, $arrIntimacoesEmNomeProprio, true) ? 200 : 400 + $numIdIntimacao,
                'cnpjcontato' => null,
                'cpfcontato' => null,
                'nomecontato' => 'Representada',
                'iddocumento' => 300,
            ]], ['800', (string) $numIdIntimacao, '200']);
        }
        $this->objBanco->responder('/^SELECT .* FROM md_pet_int_protocolo\b/i', $arrIntimacoes);
        foreach ($arrIntimacoesAceitas as $numIdIntimacao) {
            $this->objBanco->responder('/^SELECT .* FROM md_pet_int_aceite\b/i', [
                ['idmdpetintaceite' => 600 + $numIdIntimacao],
            ], [(string) $numIdIntimacao, (string) (500 + $numIdIntimacao)]);
        }
        if ($bolRepresenta) {
            $this->objBanco->responder('/^SELECT .* FROM md_pet_vinculo\b/i', [['idmdpetvinculo' => 701]]);
            $this->objBanco->responder('/^SELECT .* FROM md_pet_vinculo_represent\b/i', [
                self::montarLinha(MdPetVincRepresentantDTO::class, ['IdContato' => 200]),
            ]);
        }

        $bolResultado = (new MdPetIntRelDestinatarioRN())->temCumprimentoGeralUsuarioIntimacao(300, 800);

        self::assertSame($bolCumprimentoGeral, $bolResultado);
        self::assertCount($numConsultasAceiteEsperado, preg_grep('/^SELECT .* FROM md_pet_int_aceite\b/i', $this->listarConsultas()));
        self::assertSame([], $this->listarComandos());
    }

    public static function cenariosDeCumprimento(): iterable
    {
        yield '100 pendentes com poderes de representacao' => [100, [], true, false, 1];
        yield 'pendente sem poderes de representacao' => [1, [], false, false, 1];
        yield 'cumprida com poderes de representacao' => [1, [1], true, true, 1];
        yield 'cumprida sem poderes de representacao' => [1, [1], false, true, 1];
        yield 'pendente para terceiro seguida de cumprida em nome proprio' => [2, [2], false, true, 2, [2]];
    }
}
