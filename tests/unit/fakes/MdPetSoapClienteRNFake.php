<?php

/**
 * Test double do MdPetSoapClienteRN, com o mesmo nome da classe real, para a caracterização da consulta SOAP do
 * Peticionamento (ADR-PET-011).
 *
 * O código testado cria o cliente com new, então o fake só entra no lugar do real antes de a classe real ser carregada:
 * o teste que o usa roda em processo separado e carrega este arquivo no setUp. Registra o endereço e as opções de cada
 * cliente criado e cada operação executada, e devolve a resposta programada.
 */
class MdPetSoapClienteRN
{
    /** @var list<array{endereco: string, opcoes: array<string, mixed>}> */
    public static array $arrClientes = [];

    /** @var list<array{operacao: string, parametros: array<string, mixed>}> */
    public static array $arrOperacoes = [];

    /** @var array<string, mixed> resposta do serviço já convertida em array, como a do objetoParaArray do cliente real */
    public static array $arrResposta = [];

    /**
     * @param string $enderecoWSDL
     * @param array<string, mixed> $options
     */
    public function __construct($enderecoWSDL, $options = [])
    {
        self::$arrClientes[] = ['endereco' => $enderecoWSDL, 'opcoes' => $options];
    }

    /**
     * @param string $strOperacao
     * @param array<string, mixed> $montarParametroEntrada
     * @return array<string, mixed>
     */
    public function execOperacao($strOperacao, $montarParametroEntrada = [])
    {
        self::$arrOperacoes[] = ['operacao' => $strOperacao, 'parametros' => $montarParametroEntrada];
        return self::$arrResposta;
    }
}

if (!function_exists('apache_request_headers')) {
    /**
     * A consulta do acesso externo lê os headers da requisição, função que o PHP de linha de comando não tem.
     *
     * @return array<string, string>
     */
    function apache_request_headers(): array
    {
        return [];
    }
}
