import re

from playwright.sync_api import Page, expect

from helpers.login import entrar_no_sei


# Mesmo início do teste de Selenium em ops/docker-sei-localhost/tests: login e Controle de Processos.
def test_usuario_entra_no_sei_e_ve_o_controle_de_processos(page: Page) -> None:
    entrar_no_sei(page)

    expect(page).to_have_url(re.compile("acao=procedimento_controlar"))
    expect(page.locator("#divControleProcessosConteudo")).to_contain_text("Processos")
