<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once '/opt/sei/web/modulos/peticionamento/int/MdPetVincUsuarioExternoINT.php';

/**
 * Consultas de usuário externo das ações Ajax externas do Peticionamento. O PeticionamentoIntegracao repassa o POST para a
 * INT sem filtro pelo usuário da sessão externa. Na sessão externa, a SessaoSEI fica desabilitada e a permissão validada
 * pelas RNs do núcleo não restringe a consulta; aqui, a SessaoSEIFake libera todas as permissões, com o mesmo efeito.
 * O banco é test double.
 */
#[CoversClass(MdPetVincUsuarioExternoINT::class)]
final class MdPetVincUsuarioExternoINTTest extends BaseTest
{
    private const CPF = '123.456.789-09';
    private const NOME = 'E2E Usuario Externo Dois';
    private const EMAIL = 'e2e.usuario.externo2@exemplo.gov.br';
    private const ID_CONTATO = 20;

    /**
     * Ação md_pet_vinc_consulta_usuext_valido: recebe um CPF e devolve o usuário externo dono dele. A resposta traz o nome,
     * o id do contato e a marca de cadastro pendente, mas não a sigla, que no usuário externo é o e-mail de login.
     *
     * @param array{cpf: string, sta_tipo: string|null, erro_do_banco: string|null} $preparar
     * @param array{erro: string|null, resposta: string|null} $resultadoEsperado
     */
    #[DataProvider('consultasPorCpf')]
    public function testConsultaPorCpfNaoDevolveOEmailDeLoginDoUsuarioConsultado(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->responderUsuarioExterno($preparar['sta_tipo']);
        $this->programarErroDoBanco($preparar['erro_do_banco']);

        // Act
        $arrResultado = self::executarCapturandoErro(fn(): string => MdPetVincUsuarioExternoINT::consultarUsuarioValido(['cpf' => $preparar['cpf']]));

        // Assert
        self::assertSame($resultadoEsperado, $arrResultado);
    }

    /** @return iterable<string, array{preparar: array<string, mixed>, resultadoEsperado: array<string, mixed>}> */
    public static function consultasPorCpf(): iterable
    {
        yield 'usuario externo liberado' => [
            'preparar' => ['cpf' => self::CPF, 'sta_tipo' => '3', 'erro_do_banco' => null],
            'resultadoEsperado' => [
                'erro' => null,
                'resposta' => '<dados><contato><nu-cpf>123.456.789-09</nu-cpf><no-usuario>E2E Usuario Externo Dois</no-usuario><nu-contato>20</nu-contato><sucesso>1</sucesso></contato></dados>',
            ],
        ];
        yield 'usuario externo com cadastro pendente' => [
            'preparar' => ['cpf' => self::CPF, 'sta_tipo' => '2', 'erro_do_banco' => null],
            'resultadoEsperado' => [
                'erro' => null,
                'resposta' => '<dados><contato><nu-cpf>123.456.789-09</nu-cpf><no-usuario>E2E Usuario Externo Dois</no-usuario><nu-contato>20</nu-contato><mensagem>pendente</mensagem><sucesso>1</sucesso></contato></dados>',
            ],
        ];
        yield 'CPF sem usuario externo' => [
            'preparar' => ['cpf' => self::CPF, 'sta_tipo' => null, 'erro_do_banco' => null],
            'resultadoEsperado' => ['erro' => null, 'resposta' => '<dados></dados>'],
        ];
        yield 'falha do banco' => [
            'preparar' => ['cpf' => self::CPF, 'sta_tipo' => '3', 'erro_do_banco' => 'Falha simulada no banco.'],
            'resultadoEsperado' => ['erro' => 'Erro listando registros de contato.', 'resposta' => null],
        ];
    }

    /**
     * Ação md_pet_vinc_consulta_usuext_valido_procuracao: recebe um CPF e devolve as contas de usuário externo dele para a
     * lista da Procuração Eletrônica. A descrição traz o nome e só o começo do e-mail de login, que diferencia as contas do
     * mesmo CPF sem expor o endereço (RT-PET-043).
     *
     * @param array{sigla: string, erro_do_banco: string|null} $preparar
     * @param array{erro: string|null, resposta: string|null} $resultadoEsperado
     */
    #[DataProvider('consultasPorCpfDaProcuracao')]
    public function testConsultaPorCpfDaProcuracaoMascaraOEmailDeLogin(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->responderUsuarioExterno('3', $preparar['sigla']);
        $this->programarErroDoBanco($preparar['erro_do_banco']);

        // Act
        $arrResultado = self::executarCapturandoErro(fn(): string => MdPetVincUsuarioExternoINT::consultarUsuarioValidoProcuracao(['cpf' => self::CPF]));

        // Assert
        self::assertSame($resultadoEsperado, $arrResultado);
    }

    /** @return iterable<string, array{preparar: array<string, mixed>, resultadoEsperado: array<string, mixed>}> */
    public static function consultasPorCpfDaProcuracao(): iterable
    {
        $fnResposta = fn(string $strDescricao): string => '<resultado><contato sucesso="1"  id="20" descricao="' . $strDescricao . '" complemento="123.456.789-09"></contato></resultado>';

        yield 'e-mail de login' => [
            'preparar' => ['sigla' => self::EMAIL, 'erro_do_banco' => null],
            'resultadoEsperado' => ['erro' => null, 'resposta' => $fnResposta('E2E Usuario Externo Dois (e2***@exemplo.gov.br)')],
        ];
        yield 'e-mail com um caractere antes da arroba' => [
            'preparar' => ['sigla' => 'e@exemplo.gov.br', 'erro_do_banco' => null],
            'resultadoEsperado' => ['erro' => null, 'resposta' => $fnResposta('E2E Usuario Externo Dois (e***@exemplo.gov.br)')],
        ];
        yield 'sigla sem arroba' => [
            'preparar' => ['sigla' => 'externo', 'erro_do_banco' => null],
            'resultadoEsperado' => ['erro' => null, 'resposta' => $fnResposta('E2E Usuario Externo Dois (ex***)')],
        ];
        yield 'falha do banco' => [
            'preparar' => ['sigla' => self::EMAIL, 'erro_do_banco' => 'Falha simulada no banco.'],
            'resultadoEsperado' => ['erro' => 'Erro listando registros de usuario.', 'resposta' => null],
        ];
    }

    /**
     * Programa no banco o contato e o usuário externo do CPF, com o tipo informado. Sem tipo, o banco não devolve nenhum dos dois.
     *
     * @param string|null $strStaTipo UsuarioRN::$TU_EXTERNO ('3') ou UsuarioRN::$TU_EXTERNO_PENDENTE ('2')
     * @param string $strSigla sigla do usuário externo, que é o e-mail de login
     * @return void
     */
    private function responderUsuarioExterno(?string $strStaTipo, string $strSigla = self::EMAIL): void
    {
        if ($strStaTipo === null) {
            return;
        }

        $this->objBanco->responder('/ FROM contato\b/', [self::montarLinha(ContatoDTO::class, ['IdContato' => self::ID_CONTATO, 'Nome' => self::NOME])]);
        $this->objBanco->responder('/ FROM usuario\b/', [self::montarLinha(UsuarioDTO::class, [
            'IdContato' => self::ID_CONTATO,
            'Nome' => self::NOME,
            'NomeContato' => self::NOME,
            'Sigla' => $strSigla,
            'CpfContato' => '12345678909',
            'StaTipo' => $strStaTipo,
            'SinAtivo' => 'S',
        ])]);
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
     * Executa a consulta e devolve a resposta ou a mensagem do erro lançado, inclusive erro do PHP.
     *
     * @param callable(): string $fnConsulta
     * @return array{erro: string|null, resposta: string|null}
     */
    private static function executarCapturandoErro(callable $fnConsulta): array
    {
        try {
            return ['erro' => null, 'resposta' => $fnConsulta()];
        } catch (Throwable $objThrowableConsulta) {
            return ['erro' => $objThrowableConsulta->getMessage(), 'resposta' => null];
        }
    }
}
