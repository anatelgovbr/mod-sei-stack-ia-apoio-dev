<?php

/**
 * Roteador do servidor PHP embutido que simula um serviço REST nos testes do cliente REST. Responde em UTF-8, como o
 * serviço real. Os textos acentuados usam escape Unicode para o arquivo não depender da codificação.
 */
$strCaminho = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
header('Content-Type: application/json; charset=utf-8');

switch ($strCaminho) {
    case '/erro-e01':
        echo json_encode(['cnpj' => '', 'resultado' => "CPF do usu\u{e1}rio n\u{e3}o informado", 'erro' => 'E01']);
        break;

    case '/swagger.json':
        readfile(__DIR__ . '/consulta-cadastral-swagger2.json');
        break;

    case '/swagger-sem-head.json':
        // Como o servidor da Receita, recusa o HEAD e responde ao GET
        if ($_SERVER['REQUEST_METHOD'] === 'HEAD') {
            http_response_code(404);
            break;
        }
        readfile(__DIR__ . '/consulta-cadastral-swagger2.json');
        break;

    case '/http-500':
        http_response_code(500);
        echo '{}';
        break;

    case '/json-invalido':
        echo 'resposta sem JSON';
        break;

    case '/lento':
        sleep(3);
        echo '{}';
        break;

    case '/receita/obterpessoajuridica':
        $arrCorpo = json_decode((string) file_get_contents('php://input'), true) ?: [];
        $strCodigo = ($arrCorpo['cnpj'] ?? '') === '11222333000181' ? '03' : '02';
        echo json_encode(['cnpj' => $arrCorpo['cnpj'] ?? '', 'nomeEmpresarial' => 'A & B LTDA', 'situacaoCadastral' => ['codigo' => $strCodigo, 'valor' => 'Suspensa'], 'responsavel' => ['cpf' => '52998224725', 'nome' => 'RESPONSAVEL FICTICIO'], 'resultado' => 'CNPJ encontrado', 'erro' => '']);
        break;

    case '/receita/validar-cnpj':
    case '/receita/validar-cnpj-alternativo':
    case '/receita/validar-cnpj-sem-opcionais':
        $arrCorpo = json_decode((string) file_get_contents('php://input'), true) ?: [];
        $bolAlternativo = $strCaminho === '/receita/validar-cnpj-alternativo';
        $bolSemOpcionais = $strCaminho === '/receita/validar-cnpj-sem-opcionais';
        $strCnpj = $bolAlternativo ? ($_GET['documento'] ?? '') : ($arrCorpo['cnpj'] ?? '');
        $strCpf = $bolAlternativo ? ($arrCorpo['requerente'] ?? '') : ($arrCorpo['cpfUsuario'] ?? '');
        $strOrigem = $bolAlternativo ? ($_SERVER['HTTP_X_ORIGEM'] ?? '') : ($arrCorpo['origem'] ?? '');
        $strToken = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || $strCnpj === '' ||
            (!$bolSemOpcionais && ($strCpf === '' || $strOrigem !== 'USUARIO_PETICIONAMENTO' || $strToken !== 'Bearer token-ficticio')) ||
            ($bolSemOpcionais && ($strCpf !== '' || $strOrigem !== '' || $strToken !== ''))) {
            http_response_code(400);
            echo json_encode(['erro' => 'Requisicao incompleta']);
            break;
        }
        $strCodigo = $strCnpj === '11222333000181' ? '03' : '02';
        echo json_encode([
            'cnpj' => $strCnpj,
            'nomeEmpresarial' => 'EMPRESA FICTICIA DE TESTE LTDA',
            'situacaoCadastral' => ['codigo' => $strCodigo, 'valor' => $strCodigo === '03' ? 'Suspensa' : 'Ativa'],
            'endereco' => ['logradouro' => 'DAS FLORES', 'numero' => '100', 'cep' => '70040900', 'bairro' => 'CENTRO', 'codigoMunicipio' => 5300108],
            'responsavel' => ['cpf' => '52998224725', 'nome' => trim('RESPONSAVEL FICTICIO ' . $strCpf)],
            'requisicao' => ['cnpj' => $strCnpj, 'cpf' => $strCpf, 'origem' => $strOrigem],
            'resultado' => 'CNPJ encontrado', 'erro' => '',
        ]);
        break;

    case '/obterPessoaFisica':
        $strCodigo = ($_GET['cpf'] ?? '') === '52998224725' ? '3' : '0';
        echo json_encode(['cpf' => $_GET['cpf'] ?? '', 'situacaoCadastral' => ['codigo' => $strCodigo, 'valor' => 'Suspensa'], 'resultado' => '', 'erro' => '']);
        break;

    default:
        $arrHeaders = [];
        foreach (['HTTP_ACCEPT' => 'accept', 'CONTENT_TYPE' => 'content-type', 'HTTP_X_CPF_USUARIO' => 'x-cpf-usuario', 'HTTP_X_ORIGEM' => 'x-origem', 'HTTP_AUTHORIZATION' => 'authorization'] as $strServidor => $strNome) {
            if (isset($_SERVER[$strServidor])) {
                $arrHeaders[$strNome] = $_SERVER[$strServidor];
            }
        }
        echo json_encode([
            'metodo' => $_SERVER['REQUEST_METHOD'],
            'caminho' => $strCaminho,
            'query' => $_GET,
            'headers' => $arrHeaders,
            'corpo' => json_decode((string) file_get_contents('php://input'), true),
            'cidade' => "S\u{e3}o Paulo",
        ]);
}
