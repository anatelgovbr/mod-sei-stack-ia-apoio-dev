"""Identificadores da tela ODSs da ONU lidos pela PaginaSEI com conversão de tipo (relatório 12/09, IA-003).

A tela recebe no POST o identificador da configuração (hdnIdMdIaAdmOdsOnu) e a lista de unidades de alerta
(hdnIdUnidades), fora do link assinado. Os testes cobrem a gravação com unidade válida, a lista com itens inválidos
e repetidos, que grava só as unidades válidas uma vez, e o identificador da configuração adulterado, recusado com a
mensagem "Configuração dos ODS da ONU não informada." (MdIaParametroINT).
Exigem o usuário de teste com perfil Administrador, na unidade 110000001 da imagem de desenvolvimento do SEI.
"""
import re

import pytest
from playwright.sync_api import Browser, Page, expect

from helpers.login import entrar_no_sei

UNIDADE_DE_TESTE = "110000001"


def abrir_ods_da_onu(page: Page, url_do_controle_de_processos: str) -> None:
    page.goto(url_do_controle_de_processos)
    page.get_by_role("button", name="Administração", exact=True).click()
    page.get_by_role("button", name="Inteligência Artificial", exact=True).click()
    page.get_by_role("link", name="ODSs da ONU", exact=True).click()
    expect(page).to_have_url(re.compile("acao=md_ia_adm_ods_onu&infra_item_menu="))


def salvar(page: Page) -> None:
    with page.expect_navigation():
        page.locator("button[name='sbmAlterarMdIaAdmOdsOnu']").first.click()


@pytest.fixture(scope="module")
def contexto_logado(browser: Browser, base_url: str):
    contexto = browser.new_context(base_url=base_url)
    pagina = contexto.new_page()
    entrar_no_sei(pagina)
    yield pagina, pagina.url
    contexto.close()


@pytest.fixture
def pagina(contexto_logado):
    page, url = contexto_logado
    mensagens = []

    def registrar_dialogo(dialogo) -> None:
        mensagens.append(dialogo.message)
        dialogo.accept()

    page.on("dialog", registrar_dialogo)
    abrir_ods_da_onu(page, url)
    yield page, url, mensagens
    page.remove_listener("dialog", registrar_dialogo)


@pytest.mark.parametrize(
    "unidades_enviadas",
    [
        pytest.param(f"{UNIDADE_DE_TESTE}±TESTE", id="unidade valida"),
        pytest.param(f"{UNIDADE_DE_TESTE}±TESTE¥abc±X¥-3±Y¥0±Z¥{UNIDADE_DE_TESTE}±TESTE", id="lista com itens invalidos e repetidos"),
    ],
)
def test_unidades_de_alerta_gravam_somente_identificadores_validos(pagina, unidades_enviadas: str) -> None:
    # Arrange
    page, url, mensagens = pagina
    page.locator("#hdnIdUnidades").evaluate("(campo, valor) => { campo.value = valor; }", unidades_enviadas)

    # Act
    salvar(page)

    # Assert
    abrir_ods_da_onu(page, url)
    # A URL depois de salvar já é a da tela; a opção gravada só aparece quando a tela reabre pelo menu.
    expect(page.locator("#selUnidadeAlerta option")).to_have_count(1)
    expect(page.locator("#selUnidadeAlerta option")).to_have_attribute("value", UNIDADE_DE_TESTE)


def test_identificador_da_configuracao_adulterado_e_recusado(pagina) -> None:
    # Arrange
    page, url, mensagens = pagina
    page.locator("#hdnIdUnidades").evaluate("(campo, valor) => { campo.value = valor; }", f"{UNIDADE_DE_TESTE}±TESTE")
    page.locator("#hdnIdMdIaAdmOdsOnu").evaluate("(campo) => { campo.value = 'abc'; }")

    # Act
    page.locator("button[name='sbmAlterarMdIaAdmOdsOnu']").first.click()

    # Assert
    expect(page.locator("body")).to_contain_text("Configuração dos ODS da ONU não informada.")
