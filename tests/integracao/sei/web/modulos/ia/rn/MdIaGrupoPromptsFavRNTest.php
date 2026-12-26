<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/IntegracaoIaHelper.php';

/**
 * Grupos de Prompts Favoritos com banco real (relatório 12/09, IA-002, grupo 4). A gravação passa por
 * validarAuditarPermissao com o recurso md_ia_adm_config_assist_ia_consultar, que fica fora da regra de auditoria
 * (decisão do P.O.), e só altera ou exclui o grupo do usuário na unidade em que ele foi criado.
 */
#[CoversClass(MdIaGrupoPromptsFavRN::class)]
final class MdIaGrupoPromptsFavRNTest extends TestCase
{
    use IntegracaoIaHelper;

    private const MENSAGEM_DE_OUTRO_DONO = 'Grupo de Prompts Favoritos não encontrado.';

    private ?int $numIdGrupo = null;

    protected function tearDown(): void
    {
        if ($this->numIdGrupo !== null) {
            $this->executar('delete from md_ia_grupo_prompts_fav where id_md_ia_grupo_prompts_fav=' . $this->numIdGrupo);
        }
        parent::tearDown();
    }

    #[DataProvider('nomesDeGrupo')]
    public function testCadastrarGravaOGrupoDoUsuarioSemRegistroNaAuditoria(string $strNome): void
    {
        // Arrange
        $this->simularUsuarioInterno();
        $numAuditoriaAntes = $this->contarAuditoria();

        // Act
        $this->numIdGrupo = $this->cadastrarGrupo($strNome);

        // Assert
        $arrGrupo = $this->linhas('select nome_grupo, id_usuario, id_unidade from md_ia_grupo_prompts_fav where id_md_ia_grupo_prompts_fav=' . $this->numIdGrupo)[0];
        self::assertSame([$strNome, self::USUARIO, self::UNIDADE], [$arrGrupo['nome_grupo'], (int) $arrGrupo['id_usuario'], (int) $arrGrupo['id_unidade']]);
        self::assertSame($numAuditoriaAntes, $this->contarAuditoria());
    }

    /** @return iterable<string, array{string}> */
    public static function nomesDeGrupo(): iterable
    {
        yield 'nome simples' => ['Grupo de integração'];
    }

    #[DataProvider('unidadesDaAlteracao')]
    public function testAlterarSoGravaOGrupoNaUnidadeDoDono(int $numIdUnidade, string $strNomeEsperado, bool $bolRecusaEsperada): void
    {
        // Arrange
        $this->simularUsuarioInterno();
        $this->numIdGrupo = $this->cadastrarGrupo('Grupo original');
        $this->simularUsuarioInterno($numIdUnidade);
        $objMdIaGrupoPromptsFavDTO = new MdIaGrupoPromptsFavDTO();
        $objMdIaGrupoPromptsFavDTO->setNumIdMdIaGrupoPromptsFav($this->numIdGrupo);
        $objMdIaGrupoPromptsFavDTO->setStrNomeGrupo('Grupo alterado');

        // Act
        $strErro = $this->capturarErro(fn() => (new MdIaGrupoPromptsFavRN())->alterar($objMdIaGrupoPromptsFavDTO));

        // Assert
        self::assertSame($bolRecusaEsperada, str_contains($strErro, self::MENSAGEM_DE_OUTRO_DONO), $strErro);
        self::assertSame($strNomeEsperado, $this->linhas('select nome_grupo as n from md_ia_grupo_prompts_fav where id_md_ia_grupo_prompts_fav=' . $this->numIdGrupo)[0]['n']);
    }

    /** @return iterable<string, array{int, string, bool}> */
    public static function unidadesDaAlteracao(): iterable
    {
        yield 'unidade em que o grupo foi criado' => [self::UNIDADE, 'Grupo alterado', false];
        yield 'outra unidade do mesmo usuário' => [self::OUTRA_UNIDADE, 'Grupo original', true];
    }

    #[DataProvider('unidadesDaExclusao')]
    public function testExcluirSoRemoveOGrupoNaUnidadeDoDono(int $numIdUnidade, int $numLinhasEsperadas, bool $bolRecusaEsperada): void
    {
        // Arrange
        $this->simularUsuarioInterno();
        $this->numIdGrupo = $this->cadastrarGrupo('Grupo a excluir');
        $this->simularUsuarioInterno($numIdUnidade);
        $objMdIaGrupoPromptsFavDTO = new MdIaGrupoPromptsFavDTO();
        $objMdIaGrupoPromptsFavDTO->setNumIdMdIaGrupoPromptsFav($this->numIdGrupo);

        // Act
        $strErro = $this->capturarErro(fn() => (new MdIaGrupoPromptsFavRN())->excluir([$objMdIaGrupoPromptsFavDTO]));

        // Assert
        self::assertSame($bolRecusaEsperada, str_contains($strErro, self::MENSAGEM_DE_OUTRO_DONO), $strErro);
        self::assertSame($numLinhasEsperadas, (int) $this->linhas('select count(*) as n from md_ia_grupo_prompts_fav where id_md_ia_grupo_prompts_fav=' . $this->numIdGrupo)[0]['n']);
    }

    /** @return iterable<string, array{int, int, bool}> */
    public static function unidadesDaExclusao(): iterable
    {
        yield 'unidade em que o grupo foi criado' => [self::UNIDADE, 0, false];
        yield 'outra unidade do mesmo usuário' => [self::OUTRA_UNIDADE, 1, true];
    }

    private function cadastrarGrupo(string $strNome): int
    {
        $objMdIaGrupoPromptsFavDTO = new MdIaGrupoPromptsFavDTO();
        $objMdIaGrupoPromptsFavDTO->setNumIdMdIaGrupoPromptsFav(null);
        $objMdIaGrupoPromptsFavDTO->setStrNomeGrupo($strNome);
        $objMdIaGrupoPromptsFavDTO->setNumIdUsuario(SessaoSEI::getInstance()->getNumIdUsuario());
        $objMdIaGrupoPromptsFavDTO->setNumIdUnidade(SessaoSEI::getInstance()->getNumIdUnidadeAtual());
        $numIdGrupo = (int) (new MdIaGrupoPromptsFavRN())->cadastrar($objMdIaGrupoPromptsFavDTO)->getNumIdMdIaGrupoPromptsFav();
        $this->garantirConexao();

        return $numIdGrupo;
    }
}
