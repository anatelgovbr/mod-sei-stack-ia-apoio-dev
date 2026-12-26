<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once '/opt/sei/web/modulos/peticionamento/int/MdPetVincRepresentantINT.php';

/**
 * CPF ou CNPJ do outorgante (MdPetVincRepresentantINT::formatarCpfCnpjOutorgante), usado pela tela Procurações
 * Eletrônicas do acesso externo (md_pet_vinc_usu_ext_lista.php) na coluna CPF/CNPJ Outorgante. O módulo permite
 * desativar o contato do outorgante depois que a procuração deixa de estar ativa; antes, a tela encerrava com "Call to a
 * member function getStrCnpj() on null" (issue 261 do mod-sei-peticionamento). O banco e a sessão são test doubles.
 */
#[CoversClass(MdPetVincRepresentantINT::class)]
final class MdPetVincRepresentantINTTest extends BaseTest
{
    /**
     * @param array{id_contato_outorg: int, linhas_do_banco: list<array<string, mixed>>, sin_ativo: string, recurso_negado: string|null, erro_do_banco: string|null} $preparar
     * @param array{cpf_cnpj: string|null, erro: string|null} $resultadoEsperado
     */
    #[DataProvider('outorgantes')]
    public function testFormatarCpfCnpjOutorgante(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->responderContato($preparar['linhas_do_banco'], $preparar['sin_ativo']);
        $this->negarRecurso($preparar['recurso_negado']);
        $this->programarErroDoBanco($preparar['erro_do_banco']);

        // Act
        $arrResultado = self::formatarCapturandoErro($preparar['id_contato_outorg']);

        // Assert
        self::assertSame($resultadoEsperado, $arrResultado);
    }

    /** @return iterable<string, array{preparar: array<string, mixed>, resultadoEsperado: array<string, mixed>}> */
    public static function outorgantes(): iterable
    {
        yield 'outorgante pessoa fisica ativo' => [
            'preparar' => [
                'id_contato_outorg' => 14,
                'linhas_do_banco' => [['cpf' => '52998224725', 'cnpj' => null]],
                'sin_ativo' => 'S',
                'recurso_negado' => null,
                'erro_do_banco' => null,
            ],
            'resultadoEsperado' => ['cpf_cnpj' => '529.982.247-25', 'erro' => null],
        ];
        yield 'outorgante pessoa fisica desativado depois do fim da procuracao, como na issue 261' => [
            'preparar' => [
                'id_contato_outorg' => 14,
                'linhas_do_banco' => [['cpf' => '52998224725', 'cnpj' => null]],
                'sin_ativo' => 'N',
                'recurso_negado' => null,
                'erro_do_banco' => null,
            ],
            'resultadoEsperado' => ['cpf_cnpj' => '529.982.247-25', 'erro' => null],
        ];
        yield 'outorgante com CNPJ' => [
            'preparar' => [
                'id_contato_outorg' => 15,
                'linhas_do_banco' => [['cpf' => null, 'cnpj' => '11222333000181']],
                'sin_ativo' => 'S',
                'recurso_negado' => null,
                'erro_do_banco' => null,
            ],
            'resultadoEsperado' => ['cpf_cnpj' => '11.222.333/0001-81', 'erro' => null],
        ];
        yield 'sem permissao de consultar contato' => [
            'preparar' => [
                'id_contato_outorg' => 14,
                'linhas_do_banco' => [],
                'sin_ativo' => 'S',
                'recurso_negado' => 'contato_consultar',
                'erro_do_banco' => null,
            ],
            'resultadoEsperado' => ['cpf_cnpj' => null, 'erro' => 'Acesso negado a este recurso (contato_consultar)'],
        ];
        yield 'falha do banco' => [
            'preparar' => [
                'id_contato_outorg' => 14,
                'linhas_do_banco' => [],
                'sin_ativo' => 'S',
                'recurso_negado' => null,
                'erro_do_banco' => 'Falha simulada no banco.',
            ],
            'resultadoEsperado' => ['cpf_cnpj' => null, 'erro' => 'Erro listando registros de contato.'],
        ];
    }

    /**
     * Programa o contato no banco. Como no banco real, com a exclusão lógica do ContatoDTO, o contato desativado só volta
     * na consulta que não filtra o sin_ativo.
     *
     * @param list<array<string, mixed>> $arrLinhas
     * @param string $strSinAtivo
     * @return void
     */
    private function responderContato(array $arrLinhas, string $strSinAtivo): void
    {
        if ($strSinAtivo === 'S') {
            $this->objBanco->responder('/ FROM contato /', $arrLinhas);
            return;
        }

        $this->objBanco->responder('/^(?!.*sin_ativo).* FROM contato /s', $arrLinhas);
    }

    /**
     * Nega o recurso na sessão, quando o caso informa um.
     *
     * @param string|null $strRecurso
     * @return void
     */
    private function negarRecurso(?string $strRecurso): void
    {
        if ($strRecurso === null) {
            return;
        }

        $this->objSessao->negarPermissao($strRecurso);
    }

    /**
     * Faz o banco lançar a exceção na consulta, quando o caso informa o erro.
     *
     * @param string|null $strErroDoBanco
     * @return void
     */
    private function programarErroDoBanco(?string $strErroDoBanco): void
    {
        if ($strErroDoBanco === null) {
            return;
        }

        $this->objBanco->falharCom(new Exception($strErroDoBanco));
    }

    /**
     * Formata o CPF ou CNPJ do outorgante e devolve o texto e a mensagem da InfraException lançada, se houver.
     *
     * @param int $numIdContatoOutorg
     * @return array{cpf_cnpj: string|null, erro: string|null}
     */
    private static function formatarCapturandoErro(int $numIdContatoOutorg): array
    {
        try {
            return ['cpf_cnpj' => MdPetVincRepresentantINT::formatarCpfCnpjOutorgante($numIdContatoOutorg), 'erro' => null];
        } catch (InfraException $objInfraExceptionConsultaRecusada) {
            return ['cpf_cnpj' => null, 'erro' => $objInfraExceptionConsultaRecusada->getMessage()];
        }
    }
}
