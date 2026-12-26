import re

from playwright.sync_api import Page, expect

from helpers.login import entrar_no_sei

TIPO_PROCESSO = "Arrecadação: Cobrança"


def escolher_no_autocompletar(page: Page, campo: str, texto_digitado: str, sugestao: str) -> None:
    """Digita no campo de autocompletar da InfraPHP e escolhe a sugestão pelo texto exato."""
    page.locator(f"#{campo}").press_sequentially(texto_digitado, delay=50)
    page.locator(f"#divInfraAjax{campo}").get_by_role("link", name=sugestao, exact=True).click()


def abrir_acao_da_linha(page: Page, acao: str) -> None:
    """Abre uma ação (Consultar, Alterar ou Excluir) da linha do tipo de processo na lista."""
    linha = page.locator("table.infraTable tr", has_text=TIPO_PROCESSO)
    linha.locator(f"a:has(img[title^='{acao}'])").click()


# Módulo Peticionamento. Cria um tipo para peticionamento e apaga no fim.
# Consultar e Alterar cobrem a remoção do id_tipo_formulario do MdPetTipoProcessoDTO.
def test_administrador_cadastra_consulta_altera_e_exclui_tipo_para_peticionamento(page: Page) -> None:
    entrar_no_sei(page)

    page.get_by_role("button", name="Administração", exact=True).click()
    page.get_by_role("button", name="Peticionamento Eletrônico", exact=True).click()
    page.get_by_role("link", name="Tipos para Peticionamento", exact=True).click()
    expect(page).to_have_url(re.compile("acao=md_pet_tipo_processo_listar"))

    page.locator("#btnNovo").first.click()
    escolher_no_autocompletar(page, "txtTipoProcesso", "Arrecadação: Cob", TIPO_PROCESSO)
    page.locator("#txtOrientacoes").fill("Gravado pelo teste e2e.")
    page.locator("#rdUnidadeUnica").check(force=True)
    escolher_no_autocompletar(page, "txtUnidade", "TESTE", "TESTE - Unidade de Teste 1")
    page.locator("#rdUsuExterno").check(force=True)
    page.locator("#rdUsuExternoIndicarEntrePermitidos").check(force=True)
    page.locator("#rdDocGerado").check(force=True)
    escolher_no_autocompletar(page, "txtTipoDocPrinc", "Despa", "Despacho")
    page.locator("#sbmCadastrarTpProcessoPeticionamento").first.click()
    expect(page).to_have_url(re.compile("acao=md_pet_tipo_processo_listar"))

    abrir_acao_da_linha(page, "Consultar")
    expect(page).to_have_url(re.compile("acao=md_pet_tipo_processo_consultar"))
    expect(page.locator("#txtTipoProcesso")).to_have_value(TIPO_PROCESSO)
    expect(page.locator("#txtTipoDocPrinc")).to_have_value("Despacho")
    page.locator("#btnCancelar").first.click()

    abrir_acao_da_linha(page, "Alterar")
    expect(page).to_have_url(re.compile("acao=md_pet_tipo_processo_alterar"))
    page.locator("#txtOrientacoes").fill("Alterado pelo teste e2e.")
    page.locator("#sbmAlterarTipoPeticionamento").first.click()
    expect(page).to_have_url(re.compile("acao=md_pet_tipo_processo_listar"))

    abrir_acao_da_linha(page, "Consultar")
    expect(page.locator("#txtOrientacoes")).to_have_value("Alterado pelo teste e2e.")
    page.locator("#btnCancelar").first.click()

    page.once("dialog", lambda dialogo: dialogo.accept())
    abrir_acao_da_linha(page, "Excluir")
    expect(page.locator("table.infraTable tr", has_text=TIPO_PROCESSO)).to_have_count(0)
