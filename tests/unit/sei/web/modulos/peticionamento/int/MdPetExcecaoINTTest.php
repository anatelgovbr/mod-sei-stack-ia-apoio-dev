<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once '/opt/sei/web/modulos/peticionamento/int/MdPetExcecaoINT.php';

/**
 * Conversão de exceções em validação para o usuário externo (ADR-PET-007): as conhecidas do core e, depois do
 * desfazimento, a falha técnica. Também lê a mensagem do usuário e o tipo da falha para o rastro e o aviso do rollback
 * (ADR-PET-009). O conversor só lê a exceção recebida; não usa banco nem sessão.
 */
#[CoversClass(MdPetExcecaoINT::class)]
final class MdPetExcecaoINTTest extends BaseTest
{
    private const MSG_XSS_USUARIO = 'O documento possui conteúdo não permitido por restrição de segurança. Revise o conteúdo e tente novamente.';
    private const MSG_FALHA_USUARIO = 'Não foi possível concluir a operação.';

    /** @param Closure(): Throwable $fnCriarExcecao */
    #[DataProvider('excecoesConhecidas')]
    public function testConverteExcecaoConhecidaEmValidacaoComOriginalAnexada(Closure $fnCriarExcecao): void
    {
        $objOriginal = $fnCriarExcecao();

        $objConvertida = MdPetExcecaoINT::converter($objOriginal);

        self::assertInstanceOf(InfraException::class, $objConvertida);
        self::assertSame([self::MSG_XSS_USUARIO], self::listarValidacoes($objConvertida));
        self::assertSame($objOriginal, $objConvertida->getObjException());
    }

    /** @return iterable<string, array{Closure(): Throwable}> */
    public static function excecoesConhecidas(): iterable
    {
        yield 'recusa do filtro XSS do core' => [fn() => self::criarRecusaXss()];
        yield 'recusa encadeada na falha da certidão' => [fn() => new InfraException('Erro gerando certidão de intimação.', self::criarRecusaXss())];
        yield 'recusa encadeada em exceção do PHP' => [fn() => new RuntimeException('Falha na etapa de documentos.', 0, self::criarRecusaXss())];
    }

    /** @param Closure(): Throwable $fnCriarExcecao */
    #[DataProvider('excecoesMantidas')]
    public function testDevolveSemMudancaValidacaoEExcecaoForaDaLista(Closure $fnCriarExcecao): void
    {
        $objOriginal = $fnCriarExcecao();

        $objResultado = MdPetExcecaoINT::converter($objOriginal);

        self::assertSame($objOriginal, $objResultado);
    }

    /** @return iterable<string, array{Closure(): Throwable}> */
    public static function excecoesMantidas(): iterable
    {
        yield 'validação do módulo' => [fn() => self::criarValidacao('', 'Informe o tipo de documento.')];
        yield 'validação que repete o texto da recusa do core' => [fn() => self::criarValidacao(SeiINT::$MSG_ERRO_XSS . ' (documento 123).', 'Mensagem do módulo.')];
        yield 'falha de banco fora da lista' => [fn() => new InfraException('Erro de conexão com o banco de dados.')];
        yield 'exceção do PHP fora da lista' => [fn() => new RuntimeException('Falha inesperada.')];
        yield 'erro do PHP fora da lista' => [fn() => new Error('Chamada a método indefinido.')];
    }

    /**
     * RT-PET-019: depois do desfazimento, a falha técnica vira validação com a mensagem informada e a original anexada.
     *
     * @param Closure(): Throwable $fnCriarExcecao
     */
    #[DataProvider('falhasTecnicas')]
    public function testConverteFalhaTecnicaEmValidacaoComOriginalAnexada(Closure $fnCriarExcecao): void
    {
        $objOriginal = $fnCriarExcecao();

        $objConvertida = MdPetExcecaoINT::converterFalhaTecnica($objOriginal, self::MSG_FALHA_USUARIO);

        self::assertInstanceOf(InfraException::class, $objConvertida);
        self::assertSame([self::MSG_FALHA_USUARIO], self::listarValidacoes($objConvertida));
        self::assertSame($objOriginal, $objConvertida->getObjException());
    }

    /** @return iterable<string, array{Closure(): Throwable}> */
    public static function falhasTecnicas(): iterable
    {
        yield 'falha de banco' => [fn() => new InfraException('Erro de conexão com o banco de dados.')];
        yield 'exceção do PHP' => [fn() => new RuntimeException('Falha inesperada.')];
        yield 'erro do PHP' => [fn() => new Error('Chamada a método indefinido.')];
    }

    /**
     * RT-PET-019: validação e recusa XSS dizem o que corrigir e não recebem a mensagem da falha técnica.
     *
     * @param Closure(): Throwable $fnCriarExcecao
     * @param list<string> $arrMensagens
     */
    #[DataProvider('excecoesComMensagemPropria')]
    public function testFalhaTecnicaNaoSubstituiMensagemPropria(Closure $fnCriarExcecao, array $arrMensagens): void
    {
        $objOriginal = $fnCriarExcecao();

        $objConvertida = MdPetExcecaoINT::converterFalhaTecnica($objOriginal, self::MSG_FALHA_USUARIO);

        self::assertInstanceOf(InfraException::class, $objConvertida);
        self::assertSame($arrMensagens, self::listarValidacoes($objConvertida));
    }

    /** @return iterable<string, array{Closure(): Throwable, list<string>}> */
    public static function excecoesComMensagemPropria(): iterable
    {
        yield 'validação do módulo' => [fn() => self::criarValidacao('', 'Informe o tipo de documento.'), ['Informe o tipo de documento.']];
        yield 'recusa do filtro XSS do core' => [fn() => self::criarRecusaXss(), [self::MSG_XSS_USUARIO]];
    }

    /**
     * ADR-PET-009: só a exceção que chega ao usuário com a mensagem genérica é falha técnica.
     *
     * @param Closure(): Throwable $fnCriarExcecao
     */
    #[DataProvider('tiposDeFalha')]
    public function testIsFalhaTecnicaSoParaExcecaoSemMensagemPropria(Closure $fnCriarExcecao, bool $bolTecnica): void
    {
        // Arrange
        $objExcecao = $fnCriarExcecao();

        // Act
        $bolResultado = MdPetExcecaoINT::isFalhaTecnica($objExcecao);

        // Assert
        self::assertSame($bolTecnica, $bolResultado);
    }

    /** @return iterable<string, array{Closure(): Throwable, bool}> */
    public static function tiposDeFalha(): iterable
    {
        yield 'validação do módulo' => [fn() => self::criarValidacao('', 'Informe o tipo de documento.'), false];
        yield 'recusa do filtro XSS do core encadeada' => [fn() => new RuntimeException('Falha na etapa.', 0, self::criarRecusaXss()), false];
        yield 'falha de banco' => [fn() => new InfraException('Erro de conexão com o banco de dados.'), true];
        yield 'erro do PHP' => [fn() => new Error('Chamada a método indefinido.'), true];
    }

    /**
     * ADR-PET-009: o motivo do rastro e do aviso é o texto que a tela mostra ao usuário.
     *
     * @param Closure(): Throwable $fnCriarExcecao
     */
    #[DataProvider('mensagensDaTela')]
    public function testLerMensagemDevolveOTextoQueATelaMostra(Closure $fnCriarExcecao, string $strMensagem): void
    {
        // Arrange
        $objExcecao = $fnCriarExcecao();

        // Act
        $strLida = MdPetExcecaoINT::lerMensagem($objExcecao);

        // Assert
        self::assertSame($strMensagem, $strLida);
    }

    /** @return iterable<string, array{Closure(): Throwable, string}> */
    public static function mensagensDaTela(): iterable
    {
        yield 'uma validação' => [fn() => self::criarValidacao('', 'Informe o tipo de documento.'), 'Informe o tipo de documento.'];
        yield 'duas validações em sequência' => [
            static function (): InfraException {
                $objValidacao = self::criarValidacao('', 'Informe o tipo de documento.');
                $objValidacao->adicionarValidacao('Informe o nível de acesso.');

                return $objValidacao;
            },
            'Informe o tipo de documento. Informe o nível de acesso.',
        ];
        yield 'falha técnica convertida' => [
            fn() => MdPetExcecaoINT::converterFalhaTecnica(new RuntimeException('Falha inesperada.'), self::MSG_FALHA_USUARIO),
            self::MSG_FALHA_USUARIO,
        ];
        yield 'exceção sem validação' => [fn() => new RuntimeException('Falha inesperada.'), 'Falha inesperada.'];
    }

    private static function criarRecusaXss(): InfraException
    {
        return new InfraException(SeiINT::$MSG_ERRO_XSS . ' (documento 123).', null, 'Nível A, encontrado <form>.');
    }

    private static function criarValidacao(string $strDescricao, string $strValidacao): InfraException
    {
        $objInfraException = new InfraException($strDescricao);
        $objInfraException->adicionarValidacao($strValidacao);
        return $objInfraException;
    }
}
