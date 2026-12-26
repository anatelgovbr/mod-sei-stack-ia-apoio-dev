<?php

/**
 * Helpers de serviço SOAP: grava um WSDL temporário para o cliente SOAP do código testado.
 *
 * O endereço do serviço no WSDL decide a resposta: com file://, o cURL lê a resposta SOAP de um arquivo,
 * sem rede; com uma porta fechada, a conexão falha na hora.
 */
trait ServicoSoapHelper
{
    /** @var list<string> */
    private array $arrWsdlTemporarios = [];

    /**
     * Grava um WSDL rpc/encoded com uma única operação, de um parâmetro, e devolve o caminho do arquivo.
     *
     * @param string $strOperacao
     * @param string $strEndereco endereço do serviço, como file:///caminho/resposta.xml ou http://127.0.0.1:9/
     * @return string
     */
    protected function criarWsdl(string $strOperacao, string $strEndereco): string
    {
        $strCaminho = tempnam(sys_get_temp_dir(), 'wsdl');
        $strEnderecoXml = htmlspecialchars($strEndereco, ENT_XML1);
        file_put_contents($strCaminho, <<<XML
            <?xml version="1.0" encoding="UTF-8"?>
            <definitions xmlns="http://schemas.xmlsoap.org/wsdl/" xmlns:soap="http://schemas.xmlsoap.org/wsdl/soap/"
                xmlns:tns="urn:testes" xmlns:xsd="http://www.w3.org/2001/XMLSchema" targetNamespace="urn:testes" name="Testes">
              <message name="{$strOperacao}Request"><part name="parametros" type="xsd:anyType"/></message>
              <message name="{$strOperacao}Response"><part name="return" type="xsd:anyType"/></message>
              <portType name="TestesPort">
                <operation name="{$strOperacao}"><input message="tns:{$strOperacao}Request"/><output message="tns:{$strOperacao}Response"/></operation>
              </portType>
              <binding name="TestesBinding" type="tns:TestesPort">
                <soap:binding style="rpc" transport="http://schemas.xmlsoap.org/soap/http"/>
                <operation name="{$strOperacao}">
                  <soap:operation soapAction="urn:testes#{$strOperacao}"/>
                  <input><soap:body use="encoded" namespace="urn:testes" encodingStyle="http://schemas.xmlsoap.org/soap/encoding/"/></input>
                  <output><soap:body use="encoded" namespace="urn:testes" encodingStyle="http://schemas.xmlsoap.org/soap/encoding/"/></output>
                </operation>
              </binding>
              <service name="TestesService">
                <port name="TestesPort" binding="tns:TestesBinding"><soap:address location="{$strEnderecoXml}"/></port>
              </service>
            </definitions>
            XML);
        $this->arrWsdlTemporarios[] = $strCaminho;
        return $strCaminho;
    }

    /**
     * Apaga os WSDL gravados pelo teste. Chamar no tearDown.
     *
     * @return void
     */
    protected function removerWsdlTemporarios(): void
    {
        foreach ($this->arrWsdlTemporarios as $strCaminho) {
            if (file_exists($strCaminho)) {
                unlink($strCaminho);
            }
        }
        $this->arrWsdlTemporarios = [];
    }
}
