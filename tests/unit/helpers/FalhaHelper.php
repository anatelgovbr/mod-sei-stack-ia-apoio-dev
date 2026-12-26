<?php

use PHPUnit\Framework\TestCase;

/**
 * Helper da falha do teste. O PHPUnit mostra só a classe e a mensagem da exceção, e a InfraException de validação chega
 * com a mensagem vazia: o texto fica nas validações, e a InfraRN, ao embrulhar a exceção, copia essa mensagem vazia.
 * Na falha por InfraException, o teste mostra também, em UTF-8, cada exceção da cadeia e as validações.
 */
trait FalhaHelper
{
    /** @var list<string> detalhes das falhas do processo único, impressos depois do resumo do PHPUnit */
    private static array $arrDetalhesDasFalhas = [];

    protected function onNotSuccessfulTest(Throwable $objFalha): never
    {
        if ($objFalha instanceof InfraException) {
            $this->registrarDetalhe(self::descreverInfraException($objFalha));
        }

        parent::onNotSuccessfulTest($objFalha);
    }

    /**
     * Em processo separado, o PHPUnit mostra no lugar do erro o que o teste escreve na saída de erro. No processo único,
     * o detalhe sai depois do resumo, para não se misturar ao progresso.
     */
    private function registrarDetalhe(string $strDescricao): void
    {
        if ((new ReflectionProperty(TestCase::class, 'inIsolation'))->getValue($this)) {
            fwrite(STDERR, $strDescricao);
            return;
        }

        if (self::$arrDetalhesDasFalhas === []) {
            register_shutdown_function(static function (): void {
                fwrite(STDERR, "\nDetalhe das InfraException:\n\n" . implode("\n\n", self::$arrDetalhesDasFalhas) . "\n");
            });
        }
        self::$arrDetalhesDasFalhas[] = mb_convert_encoding($this->toString(), 'UTF-8', 'ISO-8859-1') . "\n" . $strDescricao;
    }

    /** Uma linha por exceção da cadeia, de fora para dentro, e as validações sem repetição, em UTF-8. */
    private static function descreverInfraException(InfraException $objInfraException): string
    {
        $arrLinhas = [];
        $arrValidacoes = [];
        for ($objExcecao = $objInfraException; $objExcecao !== null; $objExcecao = $objExcecao->getPrevious()) {
            $strMensagem = $objExcecao->getMessage() === '' ? '(sem mensagem)' : $objExcecao->getMessage();
            $arrLinhas[] = $objExcecao::class . ' em ' . $objExcecao->getFile() . ':' . $objExcecao->getLine() . ': ' . $strMensagem;
            if (!$objExcecao instanceof InfraException) {
                continue;
            }
            foreach ((array) $objExcecao->getArrObjInfraValidacao() as $objInfraValidacaoDTO) {
                $arrValidacoes[$objInfraValidacaoDTO->getStrDescricao()] = true;
            }
        }

        foreach (array_keys($arrValidacoes) as $strValidacao) {
            $arrLinhas[] = 'Validação: ' . $strValidacao;
        }

        return mb_convert_encoding(implode("\n", $arrLinhas), 'UTF-8', 'ISO-8859-1');
    }
}
