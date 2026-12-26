<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once '/opt/sei/web/modulos/peticionamento/dto/MdPetVincDocumentoDTO.php';
require_once '/opt/sei/web/modulos/peticionamento/bd/MdPetVincDocumentoBD.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetVincDocumentoRN.php';
require_once '/opt/sei/web/modulos/peticionamento/int/MdPetVincDocumentoINT.php';

/**
 * Documento de vinculação ou de procuração de cada representante (MdPetVincDocumentoINT), usado pela tela Vinculações e
 * Procurações Eletrônicas (md_pet_adm_vinc_lista.php) nos links de Consultar, Suspender e Restabelecer. O representante
 * sem documento dos tipos E, P ou N volta com null; antes, a tela encerrava com "Call to a member function
 * getDblIdDocumento() on null". O banco e a sessão são test doubles.
 */
#[CoversClass(MdPetVincDocumentoINT::class)]
final class MdPetVincDocumentoINTTest extends BaseTest
{
    /**
     * @param array{ids_representantes: list<int>, linhas_do_banco: list<array<string, mixed>>, recurso_negado: string|null, erro_do_banco: string|null} $preparar
     * @param array{documentos: array<int, string|null>|null, erro: string|null} $resultadoEsperado
     */
    #[DataProvider('consultas')]
    public function testListarIdDocumentoPorRepresentante(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->objBanco->responder('/ FROM md_pet_vinculo_documento /', $preparar['linhas_do_banco']);
        $this->negarRecurso($preparar['recurso_negado']);
        $this->programarErroDoBanco($preparar['erro_do_banco']);

        // Act
        $arrResultado = self::listarCapturandoErro($preparar['ids_representantes']);

        // Assert
        self::assertSame($resultadoEsperado, $arrResultado);
    }

    /** @return iterable<string, array{preparar: array<string, mixed>, resultadoEsperado: array<string, mixed>}> */
    public static function consultas(): iterable
    {
        yield 'representante com documento' => [
            'preparar' => [
                'ids_representantes' => [10],
                'linhas_do_banco' => [['iddocumento' => 501, 'protocoloformatadoprotocolo' => '0000501', 'idmdpetvinculorepresent' => 10]],
                'recurso_negado' => null,
                'erro_do_banco' => null,
            ],
            'resultadoEsperado' => ['documentos' => [10 => '501'], 'erro' => null],
        ];
        yield 'representante sem documento de vinculacao ou procuracao' => [
            'preparar' => [
                'ids_representantes' => [10],
                'linhas_do_banco' => [],
                'recurso_negado' => null,
                'erro_do_banco' => null,
            ],
            'resultadoEsperado' => ['documentos' => [10 => null], 'erro' => null],
        ];
        yield 'um representante com documento e outro sem' => [
            'preparar' => [
                'ids_representantes' => [10, 20],
                'linhas_do_banco' => [['iddocumento' => 501, 'protocoloformatadoprotocolo' => '0000501', 'idmdpetvinculorepresent' => 10]],
                'recurso_negado' => null,
                'erro_do_banco' => null,
            ],
            'resultadoEsperado' => ['documentos' => [10 => '501', 20 => null], 'erro' => null],
        ];
        yield 'sem permissao de listar documentos' => [
            'preparar' => [
                'ids_representantes' => [10],
                'linhas_do_banco' => [],
                'recurso_negado' => 'md_pet_vinc_documento_listar',
                'erro_do_banco' => null,
            ],
            'resultadoEsperado' => ['documentos' => null, 'erro' => 'Acesso negado a este recurso (md_pet_vinc_documento_listar)'],
        ];
        yield 'falha do banco' => [
            'preparar' => [
                'ids_representantes' => [10],
                'linhas_do_banco' => [],
                'recurso_negado' => null,
                'erro_do_banco' => 'Falha simulada no banco.',
            ],
            'resultadoEsperado' => ['documentos' => null, 'erro' => 'Erro listando registros de md_pet_vinculo_documento.'],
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
     * Lista o documento de cada representante e devolve o mapa e a mensagem da InfraException lançada, se houver.
     *
     * @param list<int> $arrIdRepresentante
     * @return array{documentos: array<int, string|null>|null, erro: string|null}
     */
    private static function listarCapturandoErro(array $arrIdRepresentante): array
    {
        try {
            return ['documentos' => MdPetVincDocumentoINT::listarIdDocumentoPorRepresentante($arrIdRepresentante), 'erro' => null];
        } catch (InfraException $objInfraExceptionListagemRecusada) {
            return ['documentos' => null, 'erro' => $objInfraExceptionListagemRecusada->getMessage()];
        }
    }
}
