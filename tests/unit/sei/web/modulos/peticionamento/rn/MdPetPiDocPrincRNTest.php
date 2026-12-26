<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once '/opt/sei/web/modulos/peticionamento/dto/MdPetPiDocPrincDTO.php';
require_once '/opt/sei/web/modulos/peticionamento/bd/MdPetPiDocPrincBD.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetPiTpProcessoRN.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetPiDocPrincRN.php';

/**
 * Documento Principal do tipo de processo do Peticionamento Interno (MdPetPiDocPrincRN). O formulário do documento vem
 * da série: a tabela não guarda o id_tipo_formulario, que o script 5.0.0 apaga. O banco e a sessão são test doubles.
 */
#[CoversClass(MdPetPiDocPrincRN::class)]
final class MdPetPiDocPrincRNTest extends BaseTest
{
    /**
     * @param array{sta_aplicabilidade: string, id_serie: int, recurso_negado: string|null} $preparar
     * @param array{erro: string|null, comandos: list<array{tabela: string, colunas: array<string, mixed>, filtro: array<string, mixed>}>} $resultadoEsperado valores ligados como texto, como o InfraBD envia
     */
    #[DataProvider('alteracoes')]
    public function testAlterar(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->negarRecurso($preparar['recurso_negado']);
        $objMdPetPiDocPrincDTO = new MdPetPiDocPrincDTO();
        $objMdPetPiDocPrincDTO->setNumIdMdPetPiTpProcesso(7);
        $objMdPetPiDocPrincDTO->setStrStaAplicabilidade($preparar['sta_aplicabilidade']);
        $objMdPetPiDocPrincDTO->setNumIdSerie($preparar['id_serie']);

        // Act
        $strErro = self::executarCapturandoErro(fn() => (new MdPetPiDocPrincRN())->alterar($objMdPetPiDocPrincDTO));

        // Assert
        self::assertSame($resultadoEsperado['erro'], $strErro);
        self::assertSame($resultadoEsperado['comandos'], array_map(fn(array $arrRegistro): array => self::lerComando($arrRegistro), $this->objBanco->arrComandos));
    }

    /** @return iterable<string, array{preparar: array<string, mixed>, resultadoEsperado: array<string, mixed>}> */
    public static function alteracoes(): iterable
    {
        yield 'documento principal gerado' => [
            'preparar' => ['sta_aplicabilidade' => 'G', 'id_serie' => 5, 'recurso_negado' => null],
            'resultadoEsperado' => [
                'erro' => null,
                'comandos' => [[
                    'tabela' => 'md_pet_pi_doc_princ',
                    'colunas' => ['sta_aplicabilidade' => 'G', 'id_serie' => '5'],
                    'filtro' => ['id_md_pet_pi_tp_processo' => '7'],
                ]],
            ],
        ];
        yield 'documento principal formulario' => [
            'preparar' => ['sta_aplicabilidade' => 'F', 'id_serie' => 9, 'recurso_negado' => null],
            'resultadoEsperado' => [
                'erro' => null,
                'comandos' => [[
                    'tabela' => 'md_pet_pi_doc_princ',
                    'colunas' => ['sta_aplicabilidade' => 'F', 'id_serie' => '9'],
                    'filtro' => ['id_md_pet_pi_tp_processo' => '7'],
                ]],
            ],
        ];
        yield 'sem permissao de alterar' => [
            'preparar' => ['sta_aplicabilidade' => 'G', 'id_serie' => 5, 'recurso_negado' => 'md_pet_pi_doc_princ_alterar'],
            'resultadoEsperado' => [
                'erro' => 'Acesso negado a este recurso (md_pet_pi_doc_princ_alterar)',
                'comandos' => [],
            ],
        ];
    }

    /**
     * @param array{linhas_do_documento: list<array<string, mixed>>, linhas_da_serie: list<array<string, mixed>>, recurso_negado: string|null} $preparar
     * @param array{erro: string|null, id_serie: int|null, nome_serie: string|null} $resultadoEsperado
     */
    #[DataProvider('consultas')]
    public function testConsultar(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->negarRecurso($preparar['recurso_negado']);
        $this->objBanco->responder('/ FROM md_pet_pi_doc_princ /', $preparar['linhas_do_documento']);
        $this->objBanco->responder('/ FROM serie /', $preparar['linhas_da_serie']);
        $objMdPetPiDocPrincDTO = new MdPetPiDocPrincDTO();
        $objMdPetPiDocPrincDTO->retNumIdMdPetPiTpProcesso();
        $objMdPetPiDocPrincDTO->retStrStaAplicabilidade();
        $objMdPetPiDocPrincDTO->retNumIdSerie();
        $objMdPetPiDocPrincDTO->setNumIdMdPetPiTpProcesso(7);

        // Act
        $arrResultado = self::consultarCapturandoErro($objMdPetPiDocPrincDTO);

        // Assert
        self::assertSame($resultadoEsperado, $arrResultado);
    }

    /** @return iterable<string, array{preparar: array<string, mixed>, resultadoEsperado: array<string, mixed>}> */
    public static function consultas(): iterable
    {
        yield 'documento gerado volta como esta no banco' => [
            'preparar' => [
                'linhas_do_documento' => [['idmdpetpitpprocesso' => 7, 'staaplicabilidade' => 'G', 'idserie' => 5]],
                'linhas_da_serie' => [],
                'recurso_negado' => null,
            ],
            'resultadoEsperado' => ['erro' => null, 'id_serie' => 5, 'nome_serie' => null],
        ];
        yield 'formulario traz o nome da serie ativa' => [
            'preparar' => [
                'linhas_do_documento' => [['idmdpetpitpprocesso' => 7, 'staaplicabilidade' => 'F', 'idserie' => 9]],
                'linhas_da_serie' => [['idserie' => 9, 'idtipoformulario' => 3, 'nome' => 'Requerimento de Teste']],
                'recurso_negado' => null,
            ],
            'resultadoEsperado' => ['erro' => null, 'id_serie' => 9, 'nome_serie' => 'Requerimento de Teste'],
        ];
        yield 'formulario sem serie ativa' => [
            'preparar' => [
                'linhas_do_documento' => [['idmdpetpitpprocesso' => 7, 'staaplicabilidade' => 'F', 'idserie' => 9]],
                'linhas_da_serie' => [],
                'recurso_negado' => null,
            ],
            'resultadoEsperado' => [
                'erro' => 'O Tipo de Formulário configurado no Documento Principal precisa corresponder a um único Tipo de Documento ativo.',
                'id_serie' => null,
                'nome_serie' => null,
            ],
        ];
        yield 'formulario com mais de uma serie' => [
            'preparar' => [
                'linhas_do_documento' => [['idmdpetpitpprocesso' => 7, 'staaplicabilidade' => 'F', 'idserie' => 9]],
                'linhas_da_serie' => [
                    ['idserie' => 9, 'idtipoformulario' => 3, 'nome' => 'Requerimento de Teste'],
                    ['idserie' => 10, 'idtipoformulario' => 3, 'nome' => 'Requerimento de Teste 2'],
                ],
                'recurso_negado' => null,
            ],
            'resultadoEsperado' => [
                'erro' => 'O Tipo de Formulário configurado no Documento Principal precisa corresponder a um único Tipo de Documento ativo.',
                'id_serie' => null,
                'nome_serie' => null,
            ],
        ];
        yield 'formulario sem serie informada' => [
            'preparar' => [
                'linhas_do_documento' => [['idmdpetpitpprocesso' => 7, 'staaplicabilidade' => 'F', 'idserie' => null]],
                'linhas_da_serie' => [],
                'recurso_negado' => null,
            ],
            'resultadoEsperado' => ['erro' => 'Tipo do Documento Principal não informado.', 'id_serie' => null, 'nome_serie' => null],
        ];
        yield 'documento principal inexistente' => [
            'preparar' => [
                'linhas_do_documento' => [],
                'linhas_da_serie' => [],
                'recurso_negado' => null,
            ],
            'resultadoEsperado' => ['erro' => null, 'id_serie' => null, 'nome_serie' => null],
        ];
        yield 'sem permissao de consultar' => [
            'preparar' => [
                'linhas_do_documento' => [['idmdpetpitpprocesso' => 7, 'staaplicabilidade' => 'G', 'idserie' => 5]],
                'linhas_da_serie' => [],
                'recurso_negado' => 'md_pet_pi_doc_princ_consultar',
            ],
            'resultadoEsperado' => ['erro' => 'Acesso negado a este recurso (md_pet_pi_doc_princ_consultar)', 'id_serie' => null, 'nome_serie' => null],
        ];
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
     * Executa a operação e devolve a mensagem da InfraException lançada, ou null quando a operação passa.
     *
     * @param callable $fnOperacao
     * @return string|null
     */
    private static function executarCapturandoErro(callable $fnOperacao): ?string
    {
        try {
            $fnOperacao();
            return null;
        } catch (InfraException $objInfraExceptionOperacaoRecusada) {
            return $objInfraExceptionOperacaoRecusada->getMessage();
        }
    }

    /**
     * Consulta o documento principal e devolve a série, o nome da série e a mensagem da InfraException lançada, se houver.
     *
     * @param MdPetPiDocPrincDTO $objMdPetPiDocPrincDTO
     * @return array{erro: string|null, id_serie: int|null, nome_serie: string|null}
     */
    private static function consultarCapturandoErro(MdPetPiDocPrincDTO $objMdPetPiDocPrincDTO): array
    {
        try {
            $objMdPetPiDocPrincDTORetorno = (new MdPetPiDocPrincRN())->consultar($objMdPetPiDocPrincDTO);
        } catch (InfraException $objInfraExceptionConsultaRecusada) {
            return ['erro' => $objInfraExceptionConsultaRecusada->getMessage(), 'id_serie' => null, 'nome_serie' => null];
        }

        if ($objMdPetPiDocPrincDTORetorno === null) {
            return ['erro' => null, 'id_serie' => null, 'nome_serie' => null];
        }

        return [
            'erro' => null,
            'id_serie' => $objMdPetPiDocPrincDTORetorno->getNumIdSerie(),
            'nome_serie' => $objMdPetPiDocPrincDTORetorno->isSetStrNomeSerie() ? $objMdPetPiDocPrincDTORetorno->getStrNomeSerie() : null,
        ];
    }
}
