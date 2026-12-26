<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetIntAceiteRN.php';
require_once '/opt/sei/web/modulos/peticionamento/dto/MdPetIntAceiteDTO.php';
require_once '/opt/sei/web/modulos/peticionamento/bd/MdPetIntAceiteBD.php';

#[CoversClass(MdPetIntAceiteRN::class)]
final class MdPetIntAceiteRNTest extends BaseTest
{
    #[DataProvider('cenariosDeAceite')]
    public function testConsultaProcuracoesSoQuandoTodosOsDestinatariosPossuemAceite(
        int $numIntimacoes,
        int $numAceites,
        bool $bolTemVinculo,
        bool $bolTodasAceitas,
        int $numConsultasVinculo
    ): void {
        $this->objSessaoExterna->setAtributo('ID_USUARIO_EXTERNO', 100);
        $this->objBanco->responder('/^SELECT .* FROM usuario\b/i', [['idcontato' => 200]]);
        $this->objBanco->responder('/^SELECT COUNT.* FROM contato\b/i', [['total' => 1]]);
        $this->objBanco->responder('/^SELECT .* FROM contato\b/i', [['idcontato' => 200, 'nome' => 'Contato', 'email' => null]]);
        $this->objBanco->responder('/^SELECT COUNT.* FROM md_pet_int_rel_dest\b/i', [['total' => $numIntimacoes]]);
        $arrLinhas = [];
        foreach (range(1, $numIntimacoes) as $numIdIntimacao) {
            $arrLinhas[] = [
                'idmdpetintreldestinatario' => 500 + $numIdIntimacao,
                'iddocumento' => 300,
                'idprotocolo' => 300,
                'idcontato' => 400 + $numIdIntimacao,
                'datacadastro' => null,
                'sinpessoajuridica' => 'S',
                'cnpjcontato' => null,
                'nomecontato' => 'Representada',
            ];
        }
        $this->objBanco->responder('/^SELECT .* FROM md_pet_int_rel_dest\b/i', $arrLinhas);
        $this->objBanco->responder('/^SELECT COUNT.* FROM md_pet_int_aceite\b/i', [['total' => $numAceites]]);
        if ($bolTemVinculo) {
            $this->objBanco->responder('/^SELECT .* FROM md_pet_vinculo\b/i', [['idmdpetvinculo' => 701]]);
            $this->objBanco->responder('/^SELECT .* FROM md_pet_vinculo_represent\b/i', [
                self::montarLinha(MdPetVincRepresentantDTO::class, ['IdContato' => 401]),
            ]);
        }

        $arrResultado = (new MdPetIntAceiteRN())->todasIntimacoesAceitas(range(1, $numIntimacoes));

        self::assertSame(['todasAceitas' => $bolTodasAceitas, 'qntDestinatario' => $numIntimacoes], $arrResultado);
        self::assertCount($numConsultasVinculo, preg_grep('/^SELECT .* FROM md_pet_vinculo\b/i', $this->listarConsultas()));
        self::assertSame([], $this->listarComandos());
    }

    public static function cenariosDeAceite(): iterable
    {
        yield '100 pendentes' => [100, 0, true, false, 0];
        yield 'um aceite e uma pendente' => [2, 1, true, false, 0];
        yield 'todas aceitas com vinculo' => [2, 2, true, true, 1];
        yield 'toda aceita sem vinculo' => [1, 1, false, false, 1];
    }
}
