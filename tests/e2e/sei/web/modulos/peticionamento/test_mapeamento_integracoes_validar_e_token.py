import pytest
from playwright.sync_api import Page, expect

from helpers.login import entrar_no_sei
from helpers.peticionamento import abrir_item_do_menu

# Integração de CNPJ, sem webservice, que o tests/e2e/seeds/peticionamento/seed.php grava.
INTEGRACAO_CNPJ = "E2E Consulta de CNPJ"
OPERACAO = "POST /receita/obterpessoajuridica"

# O e2e não tem documento OpenAPI: as duas chamadas Ajax da tela respondem com o XML que o módulo monta na descoberta.
SIMULAR_DESCOBERTA = """() => {
    window.$.ajax = function (opcoes) {
        const xml = opcoes.url.includes('busca_operacao_wsdl')
            ? "<operacoes><success>true</success><operacao key='0'>POST /receita/obterpessoajuridica</operacao><sugestao>https://servico.exemplo.gov.br</sugestao></operacoes>"
            : "<parametros><success>true</success><parametro key='cnpj' local='B'>cnpj</parametro><parametro key='token' local='B'>token</parametro></parametros>";
        if (opcoes.beforeSend) opcoes.beforeSend();
        opcoes.success(new DOMParser().parseFromString(xml, 'text/xml'));
        if (opcoes.complete) opcoes.complete();
    };
}"""

LER_MAPEAMENTO = """() => ({
    linhasDeHeader: document.getElementById('tblHeaders').rows.length - 1,
    headersNoCampo: document.getElementById('hdnTbHeaders').value,
    operacao: document.getElementById('selOperacaoWsdl').value,
    opcoesDoCnpj: document.getElementById('nomeFuncionalDadosEntrada_cnpjEmpresa').options.length,
    opcoesDaRazaoSocial: document.getElementById('nomeFuncionalDadosSaida_razaoSocial').options.length,
    entradaVisivel: getComputedStyle(document.getElementById('blcEntradaWs')).display !== 'none',
    enderecoDeExecucao: document.getElementById('txtEnderecoExecucao').value,
    metodo: document.getElementById('selMetodoAutenticacao').value,
})"""


def abrir_rest(page: Page) -> None:
    """Abre o Alterar da integração do seed com Com Integração e REST escolhidos e a descoberta simulada."""
    entrar_no_sei(page)
    abrir_item_do_menu(page, "md_pet_integracao_listar")
    page.locator("table.infraTable tr", has_text=INTEGRACAO_CNPJ).locator("a:has(img[title^='Alterar'])").click()
    expect(page.locator("#selMdPetIntegFuncionalid")).to_be_visible()
    page.evaluate(SIMULAR_DESCOBERTA)
    page.locator("#rdStaUtilizarWsSim").evaluate("radio => radio.click()")
    page.locator("#rdStaTpClienteWsRest").evaluate("radio => radio.click()")
    page.locator("#txtEnderecoWsdl").fill("https://servico.exemplo.gov.br/swagger.json")


def validar_e_escolher_operacao(page: Page) -> None:
    page.locator("#btnValidar").click()
    page.locator("#selOperacaoWsdl").select_option(OPERACAO)


# Módulo Peticionamento, Mapeamento das Integrações, item 1 da fase 8. Só lê a tela de cadastro, sem salvar.
@pytest.mark.parametrize("preparar", [pytest.param({"metodo": "H"}, id="REST com header e mapeamento")])
def test_validar_limpa_os_headers_e_os_campos_de_destino(page: Page, preparar: dict) -> None:
    abrir_rest(page)
    validar_e_escolher_operacao(page)
    page.locator("#nomeFuncionalDadosEntrada_cnpjEmpresa").select_option("cnpj")
    page.locator("#selMetodoAutenticacao").select_option(preparar["metodo"])
    page.locator("#txtAtributoHeader").fill("X-Origem")
    page.locator("#txtConteudoHeader").fill("SEI")
    page.locator("#btnAdicionarHeader").click()

    page.locator("#btnValidar").click()

    assert page.evaluate(LER_MAPEAMENTO) == {
        "linhasDeHeader": 0,
        "headersNoCampo": "",
        "operacao": "",
        "opcoesDoCnpj": 0,
        "opcoesDaRazaoSocial": 0,
        "entradaVisivel": False,
        "enderecoDeExecucao": "https://servico.exemplo.gov.br",
        "metodo": preparar["metodo"],
    }


# Módulo Peticionamento, Mapeamento das Integrações, item 3 da fase 8 (ADR-PET-013). Só lê a tela, sem salvar.
@pytest.mark.parametrize("preparar", [
    pytest.param({"metodo": "B", "soap": False, "visivel": True}, id="REST com Body Authentication by Token"),
    pytest.param({"metodo": "H", "soap": False, "visivel": False}, id="REST com Header Authentication by Token"),
    pytest.param({"metodo": "N", "soap": False, "visivel": False}, id="REST sem autenticação"),
    pytest.param({"metodo": "B", "soap": True, "visivel": False}, id="SOAP depois de escolher o token no corpo"),
])
def test_linha_authorization_so_aparece_no_token_no_corpo(page: Page, preparar: dict) -> None:
    abrir_rest(page)
    validar_e_escolher_operacao(page)

    page.locator("#selMetodoAutenticacao").select_option(preparar["metodo"])
    if preparar["soap"]:
        page.locator("#rdStaTpClienteWsSoap").evaluate("radio => radio.click()")

    # A troca de tipo também oculta o bloco de entrada; a conferência é do estado da própria linha.
    linha_visivel = page.locator("#paramEntradaTable_authorization").evaluate("linha => getComputedStyle(linha).display !== 'none'")
    assert linha_visivel == preparar["visivel"]


# Módulo Peticionamento, Mapeamento das Integrações, item 3 da fase 8 (ADR-PET-013). O alerta barra o envio.
@pytest.mark.parametrize("preparar", [
    pytest.param({"campo": "", "conteudo": "", "alerta": "Indique o dado de entrada no webservice para Authorization."}, id="sem o campo do serviço"),
    pytest.param({"campo": "token", "conteudo": "", "alerta": "Informe o conteúdo do Authorization."}, id="sem o conteúdo"),
])
def test_salvar_exige_o_campo_e_o_conteudo_do_authorization(page: Page, preparar: dict) -> None:
    abrir_rest(page)
    validar_e_escolher_operacao(page)
    page.locator("#selMetodoAutenticacao").select_option("B")
    page.locator("#nomeFuncionalDadosEntrada_authorization").select_option(preparar["campo"])
    page.locator("#txtTokenAutenticacao").fill(preparar["conteudo"])
    alertas = []
    page.on("dialog", lambda dialogo: (alertas.append(dialogo.message), dialogo.accept()))

    resultado = page.evaluate("() => validarCadastro()")

    assert {"enviado": resultado, "alertas": alertas} == {"enviado": False, "alertas": [preparar["alerta"]]}
