<?php

/**
 * Configuração do SEI usada só pelos testes e2e.
 *
 * O SEI do e2e, no ops/docker-e2e/docker-compose.yml, monta esta pasta por cima de /opt/sei/config.
 * Assim os testes não dependem da ConfiguracaoSEI.php de cada máquina e carregam só os módulos listados aqui.
 * Os valores seguem o modelo da imagem de desenvolvimento do SEI (/ConfiguracaoSEI.php): endereço, banco e
 * chave de acesso vêm das variáveis do .env do ambiente. O e-mail vai para o serviço smtp do compose. O e2e não
 * sobe Solr nem JODConverter; o teste que precisar de um deles exige o serviço no compose.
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
                'URL' => getenv('HOST_URL') . '/sei',
                'Producao' => false,
                'DigitosDocumento' => 7,
                'PermitirAcessoLocalPdf' => '',
                'NumLoginUsuarioExternoSemCaptcha' => 3,
                'TamSenhaUsuarioExterno' => 8,
                'DebugWebServices' => 0,
                'RepositorioArquivos' => '/var/sei/arquivos',
                'Modulos' => [
                    'MdAptIntegracao' => 'apoio-plano-trabalho',
                    'PeticionamentoIntegracao' => 'peticionamento',
                    'RelacionamentoInstitucionalIntegracao' => 'relacionamento-institucional',
                    'IaIntegracao' => 'ia',
                    'LitigiosoIntegracao' => 'litigioso',
                ],
            ],

            'SessaoSEI' => [
                'SiglaOrgaoSistema' => 'ABC',
                'SiglaSistema' => 'SEI',
                'PaginaLogin' => getenv('HOST_URL') . '/sip/login.php',
                'SipWsdl' => getenv('HOST_URL') . '/sip/controlador_ws.php?servico=sip',
                'ChaveAcesso' => getenv('SEI_CHAVE_ACESSO'),
                'https' => false,
            ],

            'PaginaSEI' => [
                'NomeSistema' => 'SEI',
                'NomeSistemaComplemento' => SEI_VERSAO,
                'LogoMenu' => '',
                'Login' => true,
                'Ouvidoria' => true,
                'PublicacaoInterna' => true,
                'UsuariosExternos' => true,
                'ValidacaoDocumentos' => true,
                'ConsultaProcessual' => true,
            ],

            'BancoSEI' => [
                'Servidor' => getenv('DATABASE_HOST'),
                'Porta' => getenv('DATABASE_PORT'),
                'Banco' => getenv('SEI_DATABASE_NAME'),
                'Usuario' => getenv('SEI_DATABASE_USER'),
                'Senha' => getenv('SEI_DATABASE_PASSWORD'),
                'Tipo' => getenv('DATABASE_TYPE'),
                'PesquisaCaseInsensitive' => false,
            ],

            'CacheSEI' => [
                'Servidor' => 'memcached',
                'Porta' => '11211',
                'Timeout' => 1,
                'Tempo' => 3600,
            ],

            'Federacao' => [
                'Habilitado' => false,
                'NumSegundosAcaoRemota' => 10,
                'NumSegundosSincronizacao' => 300,
                'NumDiasTentativasReplicacao' => 3,
                'ReplicarAcessosOnline' => true,
                'NumMaxProtocolosConsulta' => 100,
                'NumMaxAndamentosConsulta' => 100,
            ],

            'Manutencao' => [
                'Ativada' => false,
                'Usuarios' => ['siglaUsuario1/siglaOrgao1', 'siglaUsuario2/siglaOrgao2'],
                'Mensagem' => 'Sistema em Manutenção',
                'Detalhes' => 'Previsão de retorno até as <b>XXhs.</b>',
            ],

            'hCaptcha' => [
                'ChaveSecreta' => '',
                'ChaveSite' => '',
            ],

            'ReCaptchaV2' => [
                'ChaveSecreta' => '',
                'ChaveSite' => '',
            ],

            'ReCaptchaV3' => [
                'ChaveSecreta' => '',
                'ChaveSite' => '',
                'Score' => 0.5,
            ],

            'Cloudflare' => [
                'ChaveSecreta' => '',
                'ChaveSite' => '',
            ],

            'XSS' => [
                'NivelVerificacao' => 'B', // Nivel de todos os ambientes da Anatel
                'ProtocolosExcecoes' => null,
                'NivelBasico' => [
                    'ValoresNaoPermitidos' => null,
                ],
                'NivelAvancado' => [
                    'TagsPermitidas' => null,
                    'TagsAtributosPermitidos' => null,
                ],
            ],

            'Limites' => [
                'Nivel1TempoSeg' => 60,
                'Nivel1MemoriaMb' => 256,
                'Nivel2TempoSeg' => 600,
                'Nivel2MemoriaMb' => 2048,
                'Nivel3TempoSeg' => 0,
                'Nivel3MemoriaMb' => 4096,
            ],

            'RH' => [
                'CargoFuncao' => '',
            ],

            // Sem senha: o e2e não sobe Solr, e o repositório não guarda senha.
            'Solr' => [
                'Servidor' => 'http://solr:8983/solr',
                'Usuario' => 'sei',
                'Senha' => '',
                'CoreProtocolos' => 'sei-protocolos',
                'CoreBasesConhecimento' => 'sei-bases-conhecimento',
                'CorePublicacoes' => 'sei-publicacoes',
                'TempoCommitProtocolos' => 300,
                'TempoCommitBasesConhecimento' => 60,
                'TempoCommitPublicacoes' => 60,
            ],

            'JODConverter' => [
                'Servidor' => 'http://jod:8080/conversion?format=pdf',
            ],

            'InfraMail' => [
                'Tipo' => '2',
                'Servidor' => 'smtp',
                'Porta' => '1025',
                'Codificacao' => '8bit',
                'Autenticar' => false,
                'Usuario' => '',
                'Senha' => '',
                'Seguranca' => '',
                'MaxDestinatarios' => 25,
                'MaxTamAnexosMb' => 15,
                'Protegido' => '',
            ],
        ];
    }
}
