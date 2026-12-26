import re

from playwright.sync_api import Page, expect

from helpers.login import entrar_no_sei


# Módulo Apoio a Plano de Trabalho (APT). Só leitura: não grava nem altera associação.
def test_administrador_abre_o_apt_ve_os_planos_ativos_e_detalha_um_plano(page: Page) -> None:
    entrar_no_sei(page)

    page.get_by_role("button", name="Administração", exact=True).click()
    page.get_by_role("link", name="Apoio a Plano de Trabalho", exact=True).click()

    # RF-APT-001: a tela lista os planos de trabalho ativos.
    expect(page).to_have_url(re.compile("acao=md_apt_etapa_pl_doc_modelo_listar"))
    tabela_planos = page.locator("table.infraTable", has=page.locator("caption", has_text="Planos de Trabalho"))
    primeiro_plano = tabela_planos.locator("td:first-child a").first
    expect(primeiro_plano).to_be_visible()
    nome_plano = primeiro_plano.inner_text().strip()

    # RF-APT-002: ao escolher o plano, a tela passa a mostrar esse plano.
    primeiro_plano.click()
    expect(page.locator("#divInfraBarraLocalizacao")).to_contain_text(nome_plano)
    expect(page.locator("#btnVoltar")).to_be_visible()
