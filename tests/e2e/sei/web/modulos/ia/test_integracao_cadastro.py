"""Mapeamento das Integrações do módulo IA: alteração da URL do Servidor de Soluções de IA sem o campo de token.

Usa a integração que o instalador do módulo grava no banco do e2e. Cobre a remoção do token de autenticação
reversível da tela e do salvamento (MdIaAdmIntegracaoINT::gerenciaDadosRestritos e MdIaAdmIntegracaoRN::$INFO_RESTRITO).
"""
import re

import pytest
from playwright.sync_api import Page, expect

from helpers.login import entrar_no_sei

INTEGRACAO = "Autenticação junto à Solução de Inteligência Artificial do SEI"
INTEGRACAO_LLM = "API Interna de interface entre SEI IA e LLM de IA Generativa"


def abrir_acao_da_integracao(page: Page, acao: str) -> None:
    linha = page.locator("table.infraTable tr", has_text=INTEGRACAO)
    linha.locator(f"a:has(img[title='{acao} Integração'])").click()


def test_mapeamento_da_transcricao_aparece_na_integracao_do_assistente(page: Page) -> None:
    entrar_no_sei(page)
    page.get_by_role("button", name="Administração", exact=True).click()
    page.get_by_role("button", name="Inteligência Artificial", exact=True).click()
    page.get_by_role("link", name="Mapeamento das Integrações", exact=True).click()

    linha = page.locator("table.infraTable tr", has_text=INTEGRACAO_LLM)
    linha.locator("a:has(img[title='Consultar Integração'])").click()

    expect(page.locator("input[name='linkTranscricao']")).to_be_visible()
    expect(page.locator("input[name='linkTranscricao']")).not_to_have_value("")


@pytest.mark.parametrize("url_servidor", [pytest.param("https://servidor-ia-e2e.exemplo.gov.br", id="url https sem barra final")])
def test_administrador_altera_url_do_servidor_de_ia_sem_campo_de_token(page: Page, url_servidor: str) -> None:
    erros_javascript = []
    page.on("pageerror", lambda erro: erros_javascript.append(str(erro)))
    entrar_no_sei(page)
    page.get_by_role("button", name="Administração", exact=True).click()
    page.get_by_role("button", name="Inteligência Artificial", exact=True).click()
    page.get_by_role("link", name="Mapeamento das Integrações", exact=True).click()
    expect(page).to_have_url(re.compile("acao=md_ia_adm_integracao_listar"))
    abrir_acao_da_integracao(page, "Alterar")
    expect(page).to_have_url(re.compile("acao=md_ia_adm_integracao_alterar"))

    page.locator("#txtUrlServico").fill(url_servidor)
    page.locator("button[name='sbmAlterarMdIaAdmIntegracao']").first.click()

    expect(page).to_have_url(re.compile("acao=md_ia_adm_integracao_listar"))
    abrir_acao_da_integracao(page, "Consultar")
    expect(page).to_have_url(re.compile("acao=md_ia_adm_integracao_consultar"))
    expect(page.locator("#txtUrlServico")).to_have_value(url_servidor)
    expect(page.locator("#rowTokenAut, [name^='txtTokenAut'], [name^='hdnTokenAut']")).to_have_count(0)
    assert erros_javascript == []
