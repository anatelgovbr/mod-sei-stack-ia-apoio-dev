<?php

/**
 * Configuração do SEI usada só pelos testes unitários.
 *
 * O container qa do ops/docker-qa/docker-compose.yml monta este arquivo por cima de /opt/sei/config/ConfiguracaoSEI.php.
 * Assim os testes não dependem do conteúdo da ConfiguracaoSEI.php de cada máquina e carregam só os módulos listados aqui.
 * A análise do PHPStan e do Psalm, no mesmo container, também lê este arquivo.
 * Os dados do banco nunca são usados: cada teste troca o BancoSEI por um test double sem conexão.
 */
class ConfiguracaoSEI extends InfraConfiguracao
{
    private static ?ConfiguracaoSEI $instance = null;

    public static function getInstance(): ConfiguracaoSEI
    {
        return self::$instance ??= new ConfiguracaoSEI();
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function getArrConfiguracoes(): array
    {
        return [
            'SEI' => [
                'URL' => 'http://localhost/sei',
                'Producao' => false,
                'Modulos' => [
                    'MdAptIntegracao' => 'apoio-plano-trabalho',
                ],
            ],
            'BancoSEI' => [
                'Servidor' => 'sem-banco-nos-testes',
                'Porta' => '3306',
                'Banco' => 'sei',
                'Usuario' => 'sei_testes',
                'Tipo' => 'MySql',
            ],
            'InfraMail' => ['Tipo' => '0', 'Servidor' => '', 'Porta' => '', 'Codificacao' => '8bit', 'Autenticar' => false, 'Usuario' => '', 'Senha' => '', 'Protegido' => ''],
        ];
    }
}
