import pytest
from playwright.sync_api import Page, expect

from helpers.login import entrar_no_sei
from helpers.peticionamento import abrir_item_do_menu

CPF = "2"
# Integração de CNPJ, sem webservice, que o tests/e2e/seeds/peticionamento/seed.php grava; com ela, o CNPJ não aparece no Novo.
INTEGRACAO_CNPJ = "E2E Consulta de CNPJ"

# Campos obrigatórios do mapeamento pelo estado da linha: o navegador recusa o envio quando um campo com required está
# vazio numa linha oculta, sem conseguir mostrá-lo. O prazo do cache tem regra própria e fica de fora das duas listas.
LER_OBRIGATORIOS = """() => {
    const oculta = campo => getComputedStyle(campo.closest('tr')).display === 'none';
    const campos = [...document.querySelectorAll('#blcEntradaWs select[data-obrigatorio="true"], #blcSaidaWs select[data-obrigatorio="true"]')]
        .filter(campo => campo.id !== 'selCachePrazoExpiracao');
    return {
        ocultosComRequired: campos.filter(campo => oculta(campo) && campo.required).map(campo => campo.id),
        visiveisSemRequired: campos.filter(campo => !oculta(campo) && !campo.required).map(campo => campo.id),
        prazoDoCacheComRequired: document.getElementById('selCachePrazoExpiracao').required,
    };
}"""

CENARIOS = [
    pytest.param({"funcionalidade": "CNPJ", "tipo": "Soap", "numero_separado": False}, id="CNPJ SOAP"),
    pytest.param({"funcionalidade": "CNPJ", "tipo": "Soap", "numero_separado": True}, id="CNPJ SOAP com número separado"),
    pytest.param({"funcionalidade": "CNPJ", "tipo": "Rest", "numero_separado": False}, id="CNPJ REST"),
    pytest.param({"funcionalidade": "CNPJ", "tipo": "Rest", "numero_separado": True}, id="CNPJ REST com número separado"),
    pytest.param({"funcionalidade": "CPF", "tipo": "Soap", "numero_separado": False}, id="CPF SOAP"),
    pytest.param({"funcionalidade": "CPF", "tipo": "Rest", "numero_separado": False}, id="CPF REST"),
]


def abrir_cadastro(page: Page, funcionalidade: str) -> None:
    """Abre o Alterar da integração de CNPJ do seed ou o Novo, com a funcionalidade CPF escolhida."""
    abrir_item_do_menu(page, "md_pet_integracao_listar")
    if funcionalidade == "CNPJ":
        page.locator("table.infraTable tr", has_text=INTEGRACAO_CNPJ).locator("a:has(img[title^='Alterar'])").click()
        expect(page.locator("#selMdPetIntegFuncionalid")).to_be_visible()
        return
    page.locator("#btnNovo").first.click()
    page.locator("#selMdPetIntegFuncionalid").select_option(CPF)


# Módulo Peticionamento, Mapeamento das Integrações. Só lê a tela de cadastro, sem salvar.
@pytest.mark.parametrize("preparar", CENARIOS)
def test_cadastro_de_integracao_exige_so_os_obrigatorios_visiveis(page: Page, preparar: dict) -> None:
    entrar_no_sei(page)
    abrir_cadastro(page, preparar["funcionalidade"])

    # Clique, e não check: no CPF a tela já marca Com Integração, e o clique do usuário roda o onclick de novo.
    page.locator("#rdStaUtilizarWsSim").evaluate("radio => radio.click()")
    page.locator(f"#rdStaTpClienteWs{preparar['tipo']}").evaluate("radio => radio.click()")
    if preparar["numero_separado"]:
        # A caixa fica no bloco que só aparece com a operação escolhida, e o e2e não tem WSDL: o clique dispara o mesmo onchange.
        page.locator("#chkSinNumero").evaluate("caixa => caixa.click()")
    estado = page.evaluate(LER_OBRIGATORIOS)

    assert estado == {"ocultosComRequired": [], "visiveisSemRequired": [], "prazoDoCacheComRequired": False}
