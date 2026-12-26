<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

// O modulo IA nao esta na ConfiguracaoSEI.php dos testes; carrega as classes dele sob demanda.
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
 * Gravacoes de prompts favoritos passam pela auditoria do SEI com o recurso do Assistente IA, o metodo e o DTO gravado.
 * Sem o recurso, a gravacao e recusada e nada vai ao banco. O banco e a sessao sao test doubles.
 */
#[CoversClass(MdIaPromptsFavoritosRN::class)]
final class MdIaPromptsFavoritosRNTest extends BaseTest
{
    private const RECURSO = 'md_ia_adm_config_assist_ia_consultar';

    /**
     * @param callable(): mixed $fabricarParametro
     * @param list<array{recurso: string, operacao: string}> $arrAuditoriasEsperadas
     */
    #[DataProvider('gravacoes')]
    public function testGravacaoAuditaComORecursoDoAssistenteOuERecusadaSemPermissao(string $strMetodo, callable $fabricarParametro, bool $bolNegarRecurso, array $arrAuditoriasEsperadas, bool $bolGravacaoEsperada): void
    {
        if ($bolNegarRecurso) {
            $this->objSessao->negarPermissao(self::RECURSO);
        }
        $this->objBanco->responder('/COUNT.* FROM md_ia_prompts_favoritos\b/', [['total' => 1]]);
        $this->objBanco->responder('/COUNT.* FROM md_ia_grupo_prompts_fav\b/', [['total' => 1]]);
        $varParametro = $fabricarParametro();
        $strErro = '';

        try {
            (new MdIaPromptsFavoritosRN())->$strMetodo($varParametro);
        } catch (InfraException $e) {
            $strErro = $e->__toString();
        }

        self::assertSame($arrAuditoriasEsperadas, array_map(
            fn(array $arrAuditoria): array => ['recurso' => $arrAuditoria['recurso'], 'operacao' => $arrAuditoria['operacao']],
            $this->objSessao->arrAuditorias
        ));
        foreach ($this->objSessao->arrAuditorias as $arrAuditoria) {
            self::assertSame(self::descreverParametro($varParametro), self::descreverParametro($arrAuditoria['parametro']));
        }
        self::assertSame($bolGravacaoEsperada, self::houveGravacao($this->objBanco->arrComandos), $strErro);
    }

    /** @return iterable<string, array{string, callable(): mixed, bool, list<array{recurso: string, operacao: string}>, bool}> */
    public static function gravacoes(): iterable
    {
        $fabricarNovo = static function (): MdIaPromptsFavoritosDTO {
            $objDTO = new MdIaPromptsFavoritosDTO();
            $objDTO->setNumIdMdIaGrupoPromptsFav(null);
            $objDTO->setDthAlteracao(null);
            $objDTO->setStrDescricaoPrompt('Resumir o processo');
            return $objDTO;
        };
        $fabricarExistente = static function (): MdIaPromptsFavoritosDTO {
            $objDTO = new MdIaPromptsFavoritosDTO();
            $objDTO->setNumIdMdIaPromptsFavoritos(5);
            $objDTO->setStrDescricaoPrompt('Resumir o processo');
            return $objDTO;
        };
        $fabricarLista = static function (): array {
            $objDTO = new MdIaPromptsFavoritosDTO();
            $objDTO->setNumIdMdIaPromptsFavoritos(5);
            return [$objDTO];
        };

        foreach (['cadastrar' => $fabricarNovo, 'alterar' => $fabricarExistente, 'excluir' => $fabricarLista] as $strMetodo => $fabricar) {
            yield $strMetodo . ' com o recurso do Assistente IA' => [$strMetodo, $fabricar, false, [['recurso' => self::RECURSO, 'operacao' => 'MdIaPromptsFavoritosRN::' . $strMetodo . 'Controlado']], true];
            yield $strMetodo . ' sem o recurso do Assistente IA' => [$strMetodo, $fabricar, true, [], false];
        }
    }

    private static function descreverParametro(mixed $varParametro): string
    {
        return is_array($varParametro) ? 'lista de ' . count($varParametro) . ' ' . get_class($varParametro[0]) : get_class($varParametro);
    }

    /** @param list<array{sql: string, bind: mixed}> $arrComandos */
    private static function houveGravacao(array $arrComandos): bool
    {
        foreach ($arrComandos as $arrComando) {
            if (preg_match('/^\s*(INSERT INTO|UPDATE|DELETE FROM) md_ia_prompts_favoritos\b/', $arrComando['sql'])) {
                return true;
            }
        }
        return false;
    }
}
