<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

// O módulo IA não está na ConfiguracaoSEI.php dos testes; carrega as classes dele sob demanda.
spl_autoload_register(static function (string $strClasse): void {
    foreach (['dto', 'rn', 'bd', 'int'] as $strPasta) {
        $strArquivo = '/opt/sei/web/modulos/ia/' . $strPasta . '/' . $strClasse . '.php';
        if (is_file($strArquivo)) {
            require_once $strArquivo;
            return;
        }
    }
});

/**
 * Sinalizadores da configuração do Assistente só aceitam S ou N (relatório 12/09, IA-003). O banco e a sessão são test doubles.
 */
#[CoversClass(MdIaAdmConfigAssistIARN::class)]
final class MdIaAdmConfigAssistIARNTest extends BaseTest
{
    #[DataProvider('valoresDeBuscarNaWeb')]
    public function testAlterarRecusaSinBuscarWebForaDosValoresPermitidos(?string $strValor, bool $bolRecusaEsperada): void
    {
        // Arrange
        $objDTO = new MdIaAdmConfigAssistIADTO();
        $objDTO->setNumIdMdIaAdmConfigAssistIA(1);
        $objDTO->setStrSinBuscarWeb($strValor);

        // Act
        $strErro = '';
        try {
            (new MdIaAdmConfigAssistIARN())->alterar($objDTO);
        } catch (InfraException $e) {
            $strErro = InfraException::inspecionar($e);
        }

        // Assert
        self::assertSame($bolRecusaEsperada, str_contains($strErro, 'Buscar na Web não informado.'));
    }

    /** @return iterable<string, array{?string, bool}> */
    public static function valoresDeBuscarNaWeb(): iterable
    {
        yield 'sim' => ['S', false];
        yield 'não' => ['N', false];
        yield 'minúscula' => ['s', true];
        yield 'outro texto' => ['X', true];
        yield 'vazio' => [null, true];
    }

    #[DataProvider('valoresDeExibirFuncionalidade')]
    public function testAlterarRecusaSinExibirFuncionalidadeForaDosValoresPermitidos(?string $strValor, bool $bolRecusaEsperada): void
    {
        // Arrange
        $objDTO = new MdIaAdmConfigAssistIADTO();
        $objDTO->setNumIdMdIaAdmConfigAssistIA(1);
        $objDTO->setStrSinExibirFuncionalidade($strValor);

        // Act
        $strErro = '';
        try {
            (new MdIaAdmConfigAssistIARN())->alterar($objDTO);
        } catch (InfraException $e) {
            $strErro = InfraException::inspecionar($e);
        }

        // Assert
        self::assertSame($bolRecusaEsperada, str_contains($strErro, 'Exibir Funcionalidade não informado.'));
    }

    /** @return iterable<string, array{?string, bool}> */
    public static function valoresDeExibirFuncionalidade(): iterable
    {
        yield 'sim' => ['S', false];
        yield 'não' => ['N', false];
        yield 'minúscula' => ['s', true];
        yield 'outro texto' => ['X', true];
        yield 'vazio' => [null, true];
    }

    #[DataProvider('configuracoesDeModelosAssistente')]
    public function testAlterarValidaConfiguracaoDeModelosEEsforcos(?string $strJson, ?string $strTrechoErroEsperado): void
    {
        // Arrange
        $objDTO = new MdIaAdmConfigAssistIADTO();
        $objDTO->setNumIdMdIaAdmConfigAssistIA(1);
        $objDTO->setStrModelosAssistente($strJson);

        // Act
        $strErro = '';
        try {
            (new MdIaAdmConfigAssistIARN())->alterar($objDTO);
        } catch (InfraException $e) {
            $strErro = InfraException::inspecionar($e);
        }

        // Assert
        if ($strTrechoErroEsperado === null) {
            self::assertSame('', $strErro);
        } else {
            self::assertStringContainsString($strTrechoErroEsperado, $strErro);
        }
    }

    /** @return iterable<string, array{?string, ?string}> */
    public static function configuracoesDeModelosAssistente(): iterable
    {
        yield 'valido com esforco renomeado por modelo' => [
            '{"modelos":[{"modelo":"gpt-6.1-sol","padrao":true,"esforcos":[{"id":"low","nome":"Rápido"},{"id":"medium","nome":"Médio"}]},{"modelo":"gemini-4-carbon","padrao":false,"esforcos":[{"id":"low","nome":"Econômico"}]}]}',
            null,
        ];
        yield 'vazio' => ['', 'não informada'];
        yield 'json malformado' => ['{invalido', 'JSON de modelos do Assistente IA inválido'];
        yield 'lista de modelos vazia' => ['{"modelos":[]}', 'Informe ao menos um modelo ativo'];
        yield 'sem modelo padrao' => [
            '{"modelos":[{"modelo":"gpt-6.1-sol","padrao":false,"esforcos":[{"id":"low","nome":"Baixo"}]}]}',
            'obrigatório definir um modelo padrão',
        ];
        yield 'dois modelos padrao' => [
            '{"modelos":[{"modelo":"gpt-6.1-sol","padrao":true,"esforcos":[{"id":"low","nome":"Baixo"}]},{"modelo":"claude-opus-5-5","padrao":true,"esforcos":[{"id":"low","nome":"Baixo"}]}]}',
            'Apenas um modelo pode ser definido como padrão',
        ];
        yield 'modelo duplicado' => [
            '{"modelos":[{"modelo":"gpt-6.1-sol","padrao":true,"esforcos":[{"id":"low","nome":"Baixo"}]},{"modelo":"gpt-6.1-sol","padrao":false,"esforcos":[{"id":"low","nome":"Baixo"}]}]}',
            'Modelo duplicado',
        ];
        yield 'modelo sem esforcos' => [
            '{"modelos":[{"modelo":"gpt-6.1-sol","padrao":true,"esforcos":[]}]}',
            'Informe ao menos um esforço',
        ];
        yield 'esforco sem nome' => [
            '{"modelos":[{"modelo":"gpt-6.1-sol","padrao":true,"esforcos":[{"id":"low","nome":"   "}]}]}',
            'deve possuir id e nome',
        ];
        yield 'esforco duplicado no modelo' => [
            '{"modelos":[{"modelo":"gpt-6.1-sol","padrao":true,"esforcos":[{"id":"low","nome":"Baixo"},{"id":"low","nome":"Outro"}]}]}',
            'Esforço duplicado',
        ];
        yield 'esforco padrao explicito valido' => [
            '{"modelos":[{"modelo":"gpt-6.1-sol","padrao":true,"esforcos":[{"id":"low","nome":"Baixo","padrao":false},{"id":"medium","nome":"Médio","padrao":true}]}]}',
            null,
        ];
        yield 'dois esforcos padrao no mesmo modelo' => [
            '{"modelos":[{"modelo":"gpt-6.1-sol","padrao":true,"esforcos":[{"id":"low","nome":"Baixo","padrao":true},{"id":"medium","nome":"Médio","padrao":true}]}]}',
            'Apenas um esforço pode ser definido como padrão',
        ];
        yield 'esforco padrao nao booleano' => [
            '{"modelos":[{"modelo":"gpt-6.1-sol","padrao":true,"esforcos":[{"id":"low","nome":"Baixo","padrao":"S"}]}]}',
            'Indicador padrão inválido para o esforço',
        ];
    }
}
