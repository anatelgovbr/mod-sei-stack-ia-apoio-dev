<?php

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Referências estáticas do Peticionamento que o php -l não pega e que encerram a execução no PHP 8: método de
 * instância chamado sem objeto, $this em método estático e membro estático inexistente (método, propriedade ou
 * constante). Foi o caso do self::getNome() em PeticionamentoIntegracao::validarXssFormulario, que encerrava a
 * Revogação e a Renúncia de Procuração Eletrônica quando o filtro XSS do SEI recusava o motivo.
 *
 * O teste lê o código com token_get_all, sem carregar as classes, e confere cada arquivo do módulo e os dois scripts de
 * atualização. O índice de classes vem do núcleo do SEI, da InfraPHP e do módulo, sem as pastas vendor e tests do
 * módulo, que declaram classes falsas do núcleo. Classe fora do índice, com ancestral fora dele, com trait ou que é
 * trait fica de fora, porque os membros dela não podem ser conferidos.
 */
final class ReferenciaEstaticaTest extends BaseTest
{
    private const DIR_MODULO = '/opt/sei/web/modulos/peticionamento';

    private const SCRIPTS_DO_MODULO = [
        '/opt/sei/scripts/sei_atualizar_versao_modulo_peticionamento.php',
        '/opt/sip/scripts/sip_atualizar_versao_modulo_peticionamento.php',
    ];

    private const DIRS_DO_INDICE = ['/opt/sei/web', '/opt/infra/infra_php'];

    /**
     * Propriedades que não existem no SEI 5, citadas em métodos que nenhum código chama. Ficam no módulo por decisão
     * da equipe e entram aqui como resultado esperado, então uma referência nova nesses arquivos quebra o teste. Se uma
     * edição mudar a linha, atualize o número; se o método sair, tire a linha daqui.
     */
    private const REFERENCIAS_EM_CODIGO_SEM_CHAMADOR = [
        'sei/web/modulos/peticionamento/rn/MdPetAtividadeRN.php' => [
            'linha 1261: IndexacaoRN::$TO_ENVIO_PROCESSO não existe',
        ],
        'sei/web/modulos/peticionamento/rn/MdPetProcedimentoRN.php' => [
            'linha 41: TarefaRN::$TI_ACESSO_AUTOMATICO_AO_PROCESSO não existe',
        ],
    ];

    private const TOKENS_IGNORADOS = [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT];

    private const MODIFICADORES = [T_PUBLIC, T_PROTECTED, T_PRIVATE, T_ABSTRACT, T_FINAL, T_STATIC, T_READONLY, T_VAR];

    private const TOKENS_DE_NOME = [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED];

    /** @var array<string, array<string, mixed>>|null índice do núcleo, da InfraPHP e do módulo, montado uma vez */
    private static ?array $arrIndiceDoNucleo = null;

    /**
     * @param array{arquivo: string} $preparar
     * @param array{referencias_indevidas: list<string>} $resultadoEsperado
     */
    #[DataProvider('arquivosDoModulo')]
    public function testArquivoDoModuloNaoTemReferenciaEstaticaIndevida(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $strCodigo = (string) file_get_contents($preparar['arquivo']);

        // Act
        $arrReferenciasIndevidas = self::listarReferenciasIndevidas($strCodigo);

        // Assert
        self::assertSame($resultadoEsperado['referencias_indevidas'], $arrReferenciasIndevidas);
    }

    /**
     * Cada arquivo PHP do módulo, sem as pastas vendor e tests, e os dois scripts de atualização. Só os arquivos de
     * REFERENCIAS_EM_CODIGO_SEM_CHAMADOR esperam referências.
     *
     * @return iterable<string, array{preparar: array{arquivo: string}, resultadoEsperado: array{referencias_indevidas: list<string>}}>
     */
    public static function arquivosDoModulo(): iterable
    {
        foreach (self::listarArquivosDoModulo() as $strArquivo) {
            $strChave = substr($strArquivo, strlen('/opt/'));
            yield $strChave => [
                'preparar' => ['arquivo' => $strArquivo],
                'resultadoEsperado' => ['referencias_indevidas' => self::REFERENCIAS_EM_CODIGO_SEM_CHAMADOR[$strChave] ?? []],
            ];
        }
    }

    /**
     * @param array{codigo: string} $preparar
     * @param array{referencias_indevidas: list<string>} $resultadoEsperado
     */
    #[DataProvider('trechosDeCodigo')]
    public function testListarReferenciasIndevidas(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $strCodigo = $preparar['codigo'];

        // Act
        $arrReferenciasIndevidas = self::listarReferenciasIndevidas($strCodigo);

        // Assert
        self::assertSame($resultadoEsperado['referencias_indevidas'], $arrReferenciasIndevidas);
    }

    /**
     * Trechos com as referências que encerram a execução no PHP 8 e com as que o PHP aceita.
     *
     * @return iterable<string, array{preparar: array{codigo: string}, resultadoEsperado: array{referencias_indevidas: list<string>}}>
     */
    public static function trechosDeCodigo(): iterable
    {
        yield 'self:: chama método de instância em método estático, como em validarXssFormulario' => [
            'preparar' => ['codigo' => <<<'PHP'
                <?php
                class ClasseDeTesteSemObjeto
                {
                    public function getNome() { return 'Peticionamento'; }
                    public static function validar() { return self::getNome(); }
                }
                PHP],
            'resultadoEsperado' => ['referencias_indevidas' => ['linha 5: self::getNome() chama método de instância sem objeto']],
        ];
        yield 'página chama método de instância pelo nome da classe' => [
            'preparar' => ['codigo' => <<<'PHP'
                <?php
                $strNome = PeticionamentoIntegracao::getNome();
                PHP],
            'resultadoEsperado' => ['referencias_indevidas' => ['linha 2: PeticionamentoIntegracao::getNome() chama método de instância sem objeto']],
        ];
        yield 'método de instância chama método de instância de outra classe pelo nome dela' => [
            'preparar' => ['codigo' => <<<'PHP'
                <?php
                class ClasseDeTesteDeOutraHierarquia extends InfraRN
                {
                    public function montar() { return PeticionamentoIntegracao::getNome(); }
                }
                PHP],
            'resultadoEsperado' => ['referencias_indevidas' => ['linha 4: PeticionamentoIntegracao::getNome() chama método de instância sem objeto']],
        ];
        yield '$this em método estático' => [
            'preparar' => ['codigo' => <<<'PHP'
                <?php
                class ClasseDeTesteComThis
                {
                    public static function montar() { return $this->montarTexto(); }
                    private function montarTexto() { return ''; }
                }
                PHP],
            'resultadoEsperado' => ['referencias_indevidas' => ['linha 4: $this em método estático']],
        ];
        yield 'propriedade estática inexistente, como no recibo de vinculação' => [
            'preparar' => ['codigo' => <<<'PHP'
                <?php
                $strTipo = MdPetReciboRN::$TP_RECIBO_VINCULACAO;
                PHP],
            'resultadoEsperado' => ['referencias_indevidas' => ['linha 2: MdPetReciboRN::$TP_RECIBO_VINCULACAO não existe']],
        ];
        yield 'método estático inexistente' => [
            'preparar' => ['codigo' => <<<'PHP'
                <?php
                class ClasseDeTesteSemMetodo
                {
                    public static function montar() { return self::montarTexto(); }
                }
                PHP],
            'resultadoEsperado' => ['referencias_indevidas' => ['linha 4: self::montarTexto() não existe']],
        ];
        yield 'constante inexistente' => [
            'preparar' => ['codigo' => <<<'PHP'
                <?php
                class ClasseDeTesteSemConstante
                {
                    const TIPO_NOVO = 'N';
                    public static function tipo() { return self::TIPO_VINCULACAO; }
                }
                PHP],
            'resultadoEsperado' => ['referencias_indevidas' => ['linha 5: self::TIPO_VINCULACAO não existe']],
        ];
        yield 'objeto criado em método estático, como na correção de validarXssFormulario' => [
            'preparar' => ['codigo' => <<<'PHP'
                <?php
                class ClasseDeTesteComObjeto
                {
                    public function getNome() { return 'Peticionamento'; }
                    public static function validar() { return (new self())->getNome(); }
                }
                PHP],
            'resultadoEsperado' => ['referencias_indevidas' => []],
        ];
        yield 'self:: e static:: chamam método estático e constante que existem' => [
            'preparar' => ['codigo' => <<<'PHP'
                <?php
                class ClasseDeTesteEstatica
                {
                    const TIPO_NOVO = 'N';
                    public static function montar() { return self::tipo() . static::TIPO_NOVO; }
                    public static function tipo() { return self::TIPO_NOVO; }
                }
                PHP],
            'resultadoEsperado' => ['referencias_indevidas' => []],
        ];
        yield 'classe filha chama método de instância da classe mãe' => [
            'preparar' => ['codigo' => <<<'PHP'
                <?php
                class ClasseDeTesteFilha extends PeticionamentoIntegracao
                {
                    public function getNome() { return parent::getNome() . PeticionamentoIntegracao::getNome(); }
                }
                PHP],
            'resultadoEsperado' => ['referencias_indevidas' => []],
        ];
        yield 'membros estáticos que existem no núcleo, na InfraPHP e no módulo' => [
            'preparar' => ['codigo' => <<<'PHP'
                <?php
                $strTexto = ProtocoloRN::$NA_RESTRITO . InfraDTO::$TIPO_ORDENACAO_DESC . MdPetReciboRN::$TP_RECIBO_NOVO . PaginaSEI::getInstance()->getNomeSistema();
                PHP],
            'resultadoEsperado' => ['referencias_indevidas' => []],
        ];
        yield 'classe nativa do PHP com homônima em biblioteca com namespace' => [
            'preparar' => ['codigo' => <<<'PHP'
                <?php
                $objData = DateTime::createFromFormat('d/m/Y', '09/11/2026');
                PHP],
            'resultadoEsperado' => ['referencias_indevidas' => []],
        ];
        yield 'classe fora do índice, chamada dinâmica e Classe::class' => [
            'preparar' => ['codigo' => <<<'PHP'
                <?php
                $strTexto = ClasseForaDoIndice::qualquer() . $strClasse::metodo() . ProtocoloRN::class;
                PHP],
            'resultadoEsperado' => ['referencias_indevidas' => []],
        ];
    }

    /**
     * Referências estáticas que encerram a execução no PHP 8, na ordem do código, no formato "linha N: descrição".
     *
     * @return list<string>
     */
    private static function listarReferenciasIndevidas(string $strCodigo): array
    {
        $arrTokens = token_get_all($strCodigo);
        $arrClasses = self::mapearClasses($arrTokens);
        $arrIndice = self::indexarClasses($arrTokens, $arrClasses) + self::obterIndiceDoNucleo();
        $arrFuncoes = self::mapearFuncoes($arrTokens, $arrClasses);

        $arrReferenciasIndevidas = [];
        foreach (array_keys($arrTokens) as $numPosicao) {
            $strReferencia = self::avaliarThis($arrTokens, $numPosicao, $arrFuncoes)
                ?? self::avaliarAcessoEstatico($arrTokens, $numPosicao, $arrIndice, $arrClasses, $arrFuncoes);
            if ($strReferencia === null) {
                continue;
            }
            $arrReferenciasIndevidas[] = $strReferencia;
        }

        return $arrReferenciasIndevidas;
    }

    /**
     * Acusa $this em método estático, inclusive em closure criada nele.
     *
     * @param list<array{classe: string|null, estatico: bool, inicio: int, fim: int}> $arrFuncoes
     */
    private static function avaliarThis(array $arrTokens, int $numPosicao, array $arrFuncoes): ?string
    {
        $token = $arrTokens[$numPosicao];
        if (!is_array($token) || $token[0] !== T_VARIABLE || $token[1] !== '$this') {
            return null;
        }

        $arrFuncao = self::localizarFuncao($arrFuncoes, $numPosicao);
        if ($arrFuncao === null || !$arrFuncao['estatico']) {
            return null;
        }

        return sprintf('linha %d: $this em método estático', $token[2]);
    }

    /**
     * Confere o membro de Classe::membro: método, propriedade estática ou constante.
     *
     * @param array<string, array<string, mixed>> $arrIndice
     * @param list<array{classe: string, inicio: int, fim: int}> $arrClasses
     * @param list<array{classe: string|null, estatico: bool, inicio: int, fim: int}> $arrFuncoes
     */
    private static function avaliarAcessoEstatico(array $arrTokens, int $numPosicao, array $arrIndice, array $arrClasses, array $arrFuncoes): ?string
    {
        if (!is_array($arrTokens[$numPosicao]) || $arrTokens[$numPosicao][0] !== T_DOUBLE_COLON) {
            return null;
        }

        $tokenAlvo = $arrTokens[self::localizarVizinho($arrTokens, $numPosicao, -1)] ?? null;
        $numMembro = self::localizarVizinho($arrTokens, $numPosicao, 1);
        $tokenMembro = $arrTokens[$numMembro] ?? null;
        if (!is_array($tokenAlvo) || !is_array($tokenMembro) || $tokenMembro[0] === T_CLASS) {
            return null;
        }

        $strClasse = self::resolverClasse($tokenAlvo, self::localizarClasse($arrClasses, $numPosicao), $arrIndice);
        $arrHierarquia = $strClasse === null ? null : self::resolverHierarquia($arrIndice, $strClasse);
        if ($arrHierarquia === null) {
            return null;
        }

        $strReferencia = sprintf('linha %d: %s::%s', $tokenMembro[2], $tokenAlvo[1], $tokenMembro[1]);
        $bolChamada = ($arrTokens[self::localizarVizinho($arrTokens, $numMembro, 1)] ?? null) === '(';
        if ($bolChamada && $tokenMembro[0] === T_VARIABLE) {
            return null; // Classe::$metodo(): o nome do método só existe na execução
        }
        if ($bolChamada) {
            $arrFuncao = self::localizarFuncao($arrFuncoes, $numPosicao);
            return self::avaliarChamada($strReferencia . '()', $tokenAlvo, strtolower($tokenMembro[1]), $strClasse, $arrHierarquia, $arrIndice, $arrFuncao);
        }
        if ($tokenMembro[0] === T_VARIABLE) {
            return self::existeMembro($arrHierarquia, 'propriedades', substr($tokenMembro[1], 1)) ? null : $strReferencia . ' não existe';
        }

        return self::existeConstante($arrIndice, $arrHierarquia, $tokenMembro[1]) === false ? $strReferencia . ' não existe' : null;
    }

    /**
     * Confere Classe::metodo(): o método existe e, se é de instância, a chamada tem objeto.
     *
     * @param array{0: int, 1: string, 2: int} $tokenAlvo
     * @param list<array<string, mixed>> $arrHierarquia
     * @param array<string, array<string, mixed>> $arrIndice
     * @param array{classe: string|null, estatico: bool, inicio: int, fim: int}|null $arrFuncao
     */
    private static function avaliarChamada(string $strReferencia, array $tokenAlvo, string $strMetodo, string $strClasse, array $arrHierarquia, array $arrIndice, ?array $arrFuncao): ?string
    {
        foreach ($arrHierarquia as $arrClasse) {
            if (!isset($arrClasse['metodos'][$strMetodo])) {
                continue;
            }
            if ($arrClasse['metodos'][$strMetodo] || self::temObjeto($tokenAlvo, $strClasse, $arrIndice, $arrFuncao)) {
                return null;
            }
            return $strReferencia . ' chama método de instância sem objeto';
        }

        if (self::existeMembro($arrHierarquia, 'metodos', '__call') || self::existeMembro($arrHierarquia, 'metodos', '__callstatic')) {
            return null;
        }

        return $strReferencia . ' não existe';
    }

    /**
     * Em método de instância, Classe::metodo() usa o objeto atual quando Classe é a própria classe ou um ancestral
     * dela, como em parent::metodo(). Ancestral fora do índice não pode ser conferido e é aceito.
     *
     * @param array{0: int, 1: string, 2: int} $tokenAlvo
     * @param array<string, array<string, mixed>> $arrIndice
     * @param array{classe: string|null, estatico: bool, inicio: int, fim: int}|null $arrFuncao
     */
    private static function temObjeto(array $tokenAlvo, string $strClasse, array $arrIndice, ?array $arrFuncao): bool
    {
        if ($arrFuncao === null || $arrFuncao['estatico'] || $arrFuncao['classe'] === null) {
            return false;
        }
        if (in_array(strtolower($tokenAlvo[1]), ['self', 'static', 'parent'], true)) {
            return true;
        }

        for ($strAncestral = $arrFuncao['classe'], $numNivel = 0; $strAncestral !== null && $numNivel < 30; $numNivel++) {
            if ($strAncestral === $strClasse || !isset($arrIndice[$strAncestral])) {
                return true;
            }
            $strAncestral = $arrIndice[$strAncestral]['pai'];
        }

        return false;
    }

    /**
     * Nome da classe citada antes de ::, em minúsculas; self e static viram a classe atual, e parent, a mãe dela.
     *
     * @param array{0: int, 1: string, 2: int} $tokenAlvo
     * @param array<string, array<string, mixed>> $arrIndice
     */
    private static function resolverClasse(array $tokenAlvo, ?string $strClasseAtual, array $arrIndice): ?string
    {
        if (!in_array($tokenAlvo[0], [...self::TOKENS_DE_NOME, T_STATIC], true)) {
            return null;
        }

        $strAlvo = strtolower(ltrim($tokenAlvo[1], '\\'));
        if ($strAlvo === 'self' || $strAlvo === 'static') {
            return $strClasseAtual;
        }
        if ($strAlvo === 'parent') {
            return $strClasseAtual === null ? null : ($arrIndice[$strClasseAtual]['pai'] ?? null);
        }

        return $strAlvo;
    }

    /**
     * Classe e ancestrais, da classe para cima. Null quando algum está fora do índice, usa trait ou é trait, porque aí
     * os membros não podem ser conferidos.
     *
     * @param array<string, array<string, mixed>> $arrIndice
     * @return list<array<string, mixed>>|null
     */
    private static function resolverHierarquia(array $arrIndice, string $strClasse): ?array
    {
        $arrHierarquia = [];
        for ($strAtual = $strClasse; $strAtual !== null; $strAtual = $arrIndice[$strAtual]['pai']) {
            if (!isset($arrIndice[$strAtual]) || $arrIndice[$strAtual]['trait'] || $arrIndice[$strAtual]['usa_trait'] || count($arrHierarquia) === 30) {
                return null;
            }
            $arrHierarquia[] = $arrIndice[$strAtual];
        }

        return $arrHierarquia;
    }

    /** @param list<array<string, mixed>> $arrHierarquia */
    private static function existeMembro(array $arrHierarquia, string $strTipo, string $strNome): bool
    {
        foreach ($arrHierarquia as $arrClasse) {
            if (isset($arrClasse[$strTipo][$strNome])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Procura a constante na hierarquia e nas interfaces dela. Null quando alguma interface está fora do índice.
     *
     * @param array<string, array<string, mixed>> $arrIndice
     * @param list<array<string, mixed>> $arrHierarquia
     */
    private static function existeConstante(array $arrIndice, array $arrHierarquia, string $strNome): ?bool
    {
        if (self::existeMembro($arrHierarquia, 'constantes', $strNome)) {
            return true;
        }

        $arrPendentes = array_merge(...array_column($arrHierarquia, 'interfaces'));
        $arrVistas = [];
        while ($arrPendentes !== []) {
            $strInterface = array_pop($arrPendentes);
            if (isset($arrVistas[$strInterface])) {
                continue;
            }
            $arrVistas[$strInterface] = true;
            if (!isset($arrIndice[$strInterface])) {
                return null;
            }
            if (isset($arrIndice[$strInterface]['constantes'][$strNome])) {
                return true;
            }
            array_push($arrPendentes, ...$arrIndice[$strInterface]['interfaces']);
        }

        return false;
    }

    /**
     * Classe, interface ou trait com nome: posição da palavra-chave, do nome e das chaves do corpo.
     *
     * @return list<array{palavra: int, nome: int, classe: string, inicio: int, fim: int}>
     */
    private static function mapearClasses(array $arrTokens): array
    {
        $arrClasses = [];
        foreach ($arrTokens as $numPosicao => $token) {
            if (!is_array($token) || !in_array($token[0], [T_CLASS, T_INTERFACE, T_TRAIT], true)) {
                continue;
            }
            $tokenAnterior = $arrTokens[self::localizarVizinho($arrTokens, $numPosicao, -1)] ?? null;
            if (is_array($tokenAnterior) && in_array($tokenAnterior[0], [T_NEW, T_DOUBLE_COLON], true)) {
                continue; // classe anônima ou Classe::class
            }
            $numNome = self::localizarVizinho($arrTokens, $numPosicao, 1);
            if (!is_array($arrTokens[$numNome] ?? null) || $arrTokens[$numNome][0] !== T_STRING) {
                continue;
            }

            $numInicio = self::localizarProximo($arrTokens, $numNome, ['{']);
            $arrClasses[] = [
                'palavra' => $numPosicao,
                'nome' => $numNome,
                'classe' => strtolower($arrTokens[$numNome][1]),
                'inicio' => $numInicio,
                'fim' => self::localizarFechamento($arrTokens, $numInicio),
            ];
        }

        return $arrClasses;
    }

    /**
     * Função ou método com nome e corpo: classe, se é estático e as chaves do corpo. Closure fica no escopo de quem a
     * criou.
     *
     * @param list<array{classe: string, inicio: int, fim: int}> $arrClasses
     * @return list<array{classe: string|null, estatico: bool, inicio: int, fim: int}>
     */
    private static function mapearFuncoes(array $arrTokens, array $arrClasses): array
    {
        $arrFuncoes = [];
        foreach (array_keys($arrTokens) as $numPosicao) {
            $numNome = self::localizarNomeDaFuncao($arrTokens, $numPosicao);
            if ($numNome === null) {
                continue;
            }
            $numInicio = self::localizarProximo($arrTokens, $numNome, ['{', ';']);
            if ($arrTokens[$numInicio] !== '{') {
                continue; // método abstrato ou de interface, sem corpo
            }

            $arrFuncoes[] = [
                'classe' => self::localizarClasse($arrClasses, $numPosicao),
                'estatico' => self::temModificadorEstatico($arrTokens, $numPosicao),
                'inicio' => $numInicio,
                'fim' => self::localizarFechamento($arrTokens, $numInicio),
            ];
        }

        return $arrFuncoes;
    }

    /**
     * Membros declarados no corpo de cada classe, interface ou trait, por nome da classe em minúsculas.
     *
     * @param list<array{palavra: int, nome: int, classe: string, inicio: int, fim: int}> $arrClasses
     * @return array<string, array<string, mixed>>
     */
    private static function indexarClasses(array $arrTokens, array $arrClasses): array
    {
        $arrIndice = [];
        foreach ($arrClasses as $arrClasse) {
            $arrIndice[$arrClasse['classe']] ??= self::lerClasse($arrTokens, $arrClasse);
        }

        return $arrIndice;
    }

    /**
     * @param array{palavra: int, nome: int, classe: string, inicio: int, fim: int} $arrClasse
     * @return array<string, mixed>
     */
    private static function lerClasse(array $arrTokens, array $arrClasse): array
    {
        $numPalavra = $arrTokens[$arrClasse['palavra']][0];
        $arrLida = [
            'pai' => null,
            'interfaces' => [],
            'metodos' => [],
            'propriedades' => [],
            'constantes' => [],
            'trait' => $numPalavra === T_TRAIT,
            'usa_trait' => false,
        ];

        $numHeranca = null;
        for ($numPosicao = $arrClasse['nome'] + 1; $numPosicao < $arrClasse['inicio']; $numPosicao++) {
            $token = $arrTokens[$numPosicao];
            if (is_array($token) && in_array($token[0], [T_EXTENDS, T_IMPLEMENTS], true)) {
                $numHeranca = $token[0];
                continue;
            }
            if (!is_array($token) || !in_array($token[0], self::TOKENS_DE_NOME, true)) {
                continue;
            }
            $strNome = strtolower(ltrim($token[1], '\\'));
            if ($numHeranca === T_EXTENDS && $numPalavra !== T_INTERFACE) {
                $arrLida['pai'] = $strNome;
                continue;
            }
            $arrLida['interfaces'][] = $strNome;
        }

        $numProfundidade = 0;
        for ($numPosicao = $arrClasse['inicio']; $numPosicao <= $arrClasse['fim']; $numPosicao++) {
            $numProfundidade += self::variarProfundidade($arrTokens[$numPosicao]);
            if ($numProfundidade !== 1 || !is_array($arrTokens[$numPosicao])) {
                continue;
            }
            self::registrarMembro($arrLida, $arrTokens, $numPosicao);
        }

        return $arrLida;
    }

    /** @param array<string, mixed> $arrLida */
    private static function registrarMembro(array &$arrLida, array $arrTokens, int $numPosicao): void
    {
        $token = $arrTokens[$numPosicao];
        if ($token[0] === T_USE) {
            $arrLida['usa_trait'] = true;
            return;
        }
        if ($token[0] === T_CONST) {
            foreach (self::lerConstantes($arrTokens, $numPosicao) as $strConstante) {
                $arrLida['constantes'][$strConstante] = true;
            }
            return;
        }
        if ($token[0] === T_VARIABLE && self::ehPropriedadeEstatica($arrTokens, $numPosicao)) {
            $arrLida['propriedades'][substr($token[1], 1)] = true;
            return;
        }

        $numNome = self::localizarNomeDaFuncao($arrTokens, $numPosicao);
        if ($numNome === null) {
            return;
        }
        $arrLida['metodos'][strtolower($arrTokens[$numNome][1])] = self::temModificadorEstatico($arrTokens, $numPosicao);
    }

    /**
     * Nomes declarados por const, até o ponto e vírgula.
     *
     * @return list<string>
     */
    private static function lerConstantes(array $arrTokens, int $numPosicao): array
    {
        $arrNomes = [];
        for ($numAtual = $numPosicao + 1; isset($arrTokens[$numAtual]) && $arrTokens[$numAtual] !== ';'; $numAtual++) {
            $token = $arrTokens[$numAtual];
            if (!is_array($token) || $token[0] !== T_STRING || ($arrTokens[self::localizarVizinho($arrTokens, $numAtual, 1)] ?? null) !== '=') {
                continue;
            }
            $arrNomes[] = $token[1];
        }

        return $arrNomes;
    }

    /** Variável no corpo da classe com static antes dela, na mesma declaração. */
    private static function ehPropriedadeEstatica(array $arrTokens, int $numPosicao): bool
    {
        for ($numAnterior = $numPosicao - 1; $numAnterior >= 0; $numAnterior--) {
            $token = $arrTokens[$numAnterior];
            if (in_array($token, [';', '{', '}', '(', ')'], true)) {
                return false;
            }
            if (is_array($token) && $token[0] === T_STATIC) {
                return true;
            }
        }

        return false;
    }

    /** Modificador static entre os modificadores que vêm antes de function. */
    private static function temModificadorEstatico(array $arrTokens, int $numPosicao): bool
    {
        for ($numAnterior = $numPosicao - 1; $numAnterior >= 0; $numAnterior--) {
            $token = $arrTokens[$numAnterior];
            if (!is_array($token) || !in_array($token[0], [...self::MODIFICADORES, ...self::TOKENS_IGNORADOS], true)) {
                return false;
            }
            if ($token[0] === T_STATIC) {
                return true;
            }
        }

        return false;
    }

    /** Posição do nome depois de function; null para closure e para o que não é function. */
    private static function localizarNomeDaFuncao(array $arrTokens, int $numPosicao): ?int
    {
        if (!is_array($arrTokens[$numPosicao]) || $arrTokens[$numPosicao][0] !== T_FUNCTION) {
            return null;
        }

        $numNome = self::localizarVizinho($arrTokens, $numPosicao, 1);
        $tokenNome = $arrTokens[$numNome] ?? null;
        if ((is_array($tokenNome) ? $tokenNome[1] : $tokenNome) === '&') {
            $numNome = self::localizarVizinho($arrTokens, $numNome, 1);
            $tokenNome = $arrTokens[$numNome] ?? null;
        }
        if (!is_array($tokenNome) || preg_match('/^[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*$/', $tokenNome[1]) !== 1) {
            return null;
        }

        return $numNome;
    }

    /** @param list<array{classe: string, inicio: int, fim: int}> $arrClasses */
    private static function localizarClasse(array $arrClasses, int $numPosicao): ?string
    {
        foreach ($arrClasses as $arrClasse) {
            if ($numPosicao > $arrClasse['inicio'] && $numPosicao < $arrClasse['fim']) {
                return $arrClasse['classe'];
            }
        }

        return null;
    }

    /**
     * Função ou método mais interno que contém a posição.
     *
     * @param list<array{classe: string|null, estatico: bool, inicio: int, fim: int}> $arrFuncoes
     * @return array{classe: string|null, estatico: bool, inicio: int, fim: int}|null
     */
    private static function localizarFuncao(array $arrFuncoes, int $numPosicao): ?array
    {
        $arrEncontrada = null;
        foreach ($arrFuncoes as $arrFuncao) {
            if ($numPosicao <= $arrFuncao['inicio'] || $numPosicao >= $arrFuncao['fim']) {
                continue;
            }
            if ($arrEncontrada !== null && $arrEncontrada['inicio'] > $arrFuncao['inicio']) {
                continue;
            }
            $arrEncontrada = $arrFuncao;
        }

        return $arrEncontrada;
    }

    /** Posição do vizinho que não é espaço nem comentário, para trás (-1) ou para frente (1); -1 quando não há. */
    private static function localizarVizinho(array $arrTokens, int $numPosicao, int $numPasso): int
    {
        for ($numAtual = $numPosicao + $numPasso; isset($arrTokens[$numAtual]); $numAtual += $numPasso) {
            if (!is_array($arrTokens[$numAtual]) || !in_array($arrTokens[$numAtual][0], self::TOKENS_IGNORADOS, true)) {
                return $numAtual;
            }
        }

        return -1;
    }

    /** @param list<string> $arrAlvos */
    private static function localizarProximo(array $arrTokens, int $numPosicao, array $arrAlvos): int
    {
        $numTotal = count($arrTokens);
        for ($numAtual = $numPosicao + 1; $numAtual < $numTotal; $numAtual++) {
            if (in_array($arrTokens[$numAtual], $arrAlvos, true)) {
                return $numAtual;
            }
        }

        return $numTotal - 1;
    }

    private static function localizarFechamento(array $arrTokens, int $numAbertura): int
    {
        $numProfundidade = 0;
        $numTotal = count($arrTokens);
        for ($numPosicao = $numAbertura; $numPosicao < $numTotal; $numPosicao++) {
            $numProfundidade += self::variarProfundidade($arrTokens[$numPosicao]);
            if ($numProfundidade === 0) {
                return $numPosicao;
            }
        }

        return $numTotal - 1;
    }

    /** @param array{0: int, 1: string, 2: int}|string $token */
    private static function variarProfundidade(array|string $token): int
    {
        if ($token === '{' || (is_array($token) && in_array($token[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
            return 1;
        }

        return $token === '}' ? -1 : 0;
    }

    /** @return array<string, array<string, mixed>> */
    private static function obterIndiceDoNucleo(): array
    {
        return self::$arrIndiceDoNucleo ??= self::montarIndiceDoNucleo();
    }

    /** @return array<string, array<string, mixed>> */
    private static function montarIndiceDoNucleo(): array
    {
        $arrIndice = [];
        foreach (self::DIRS_DO_INDICE as $strDiretorio) {
            foreach (self::listarArquivosPhp($strDiretorio) as $strArquivo) {
                $arrTokens = token_get_all((string) file_get_contents($strArquivo));
                if (self::temNamespace($arrTokens)) {
                    continue; // biblioteca com namespace, como Safe\DateTime: o módulo não cita essas classes pelo nome curto
                }
                $arrIndice += self::indexarClasses($arrTokens, self::mapearClasses($arrTokens));
            }
        }

        return $arrIndice;
    }

    private static function temNamespace(array $arrTokens): bool
    {
        foreach ($arrTokens as $token) {
            if (is_array($token) && $token[0] === T_NAMESPACE) {
                return true;
            }
        }

        return false;
    }

    /**
     * Pasta que o índice e a conferência não percorrem: bibliotecas (vendor e vendor_*), os outros módulos e a pasta tests
     * do Peticionamento, que declara classes falsas do núcleo. Sem descer nelas, o teste lê menos arquivos, o que pesa no
     * Windows, onde o código montado no contêiner é lido devagar.
     */
    private static function ehPastaIgnorada(string $strPasta): bool
    {
        if (str_starts_with(basename($strPasta), 'vendor') || $strPasta === self::DIR_MODULO . '/tests') {
            return true;
        }

        return dirname($strPasta) === dirname(self::DIR_MODULO) && $strPasta !== self::DIR_MODULO;
    }

    /** @return list<string> */
    private static function listarArquivosDoModulo(): array
    {
        $arrArquivos = [...self::SCRIPTS_DO_MODULO, ...self::listarArquivosPhp(self::DIR_MODULO)];
        sort($arrArquivos);

        return $arrArquivos;
    }

    /** @return list<string> arquivos .php da pasta, sem descer nas pastas ignoradas */
    private static function listarArquivosPhp(string $strDiretorio): array
    {
        $objFiltro = new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($strDiretorio, FilesystemIterator::SKIP_DOTS),
            static fn(SplFileInfo $objArquivo): bool => $objArquivo->isDir()
                ? !self::ehPastaIgnorada($objArquivo->getPathname())
                : $objArquivo->getExtension() === 'php'
        );
        $arrArquivos = [];
        foreach (new RecursiveIteratorIterator($objFiltro) as $objArquivo) {
            $arrArquivos[] = $objArquivo->getPathname();
        }
        sort($arrArquivos);

        return $arrArquivos;
    }
}
