"""Identificadores das telas de administração do SEI IA lidos pela PaginaSEI com conversão de tipo (relatório 12/09, IA-003).

As telas Pesquisa de Documentos e Mapeamento das Integrações recebem o identificador do registro alterado no campo
oculto do formulário, fora do link assinado. A Pesquisa de Documentos recebe também a tabela de tipos de documento
(hdnTbTipoDocumento), com o identificador na primeira coluna. Os testes cobrem a tabela com linhas inválidas e
repetidas, que grava só os tipos válidos uma vez (MdIaParametroINT::lerLinhasComId), e o identificador adulterado,
recusado com a mensagem "<Registro> não informado(a)." (MdIaParametroINT::lerIdObrigatorio).
Exigem o usuário de teste com perfil Administrador e os registros que o instalador do módulo grava no banco do e2e.
"""
import re

import pytest
from playwright.sync_api import Browser, Page, expect

from helpers.login import entrar_no_sei

# Tipo de documento "Resolução" da imagem de desenvolvimento do SEI.
TIPO_DE_DOCUMENTO = "1"
INTEGRACAO = "Autenticação junto à Solução de Inteligência Artificial do SEI"


@pytest.fixture(scope="module")
def contexto_logado(browser: Browser, base_url: str):
    contexto = browser.new_context(base_url=base_url)
    pagina = contexto.new_page()
    entrar_no_sei(pagina)
    yield pagina, pagina.url
    contexto.close()


def abrir_pelo_menu(page: Page, url: str, item: str, acao: str) -> None:
    page.goto(url)
    page.get_by_role("button", name="Administração", exact=True).click()
    page.get_by_role("button", name="Inteligência Artificial", exact=True).click()
    page.get_by_role("link", name=item, exact=True).click()
    expect(page).to_have_url(re.compile(f"acao={acao}&infra_item_menu="))


def abrir_pesquisa_de_documentos(page: Page, url: str) -> None:
    abrir_pelo_menu(page, url, "Pesquisa de Documentos", "md_ia_adm_pesq_doc_cadastro")


def abrir_alteracao_da_integracao(page: Page, url: str) -> None:
    abrir_pelo_menu(page, url, "Mapeamento das Integrações", "md_ia_adm_integracao_listar")
    linha = page.locator("table.infraTable tr", has_text=INTEGRACAO)
    linha.locator("a:has(img[title='Alterar Integração'])").click()
    expect(page).to_have_url(re.compile("acao=md_ia_adm_integracao_alterar"))


@pytest.mark.parametrize(
    "tipos_enviados",
    [
        pytest.param(f"{TIPO_DE_DOCUMENTO}±S", id="tipo de documento valido"),
        pytest.param(f"{TIPO_DE_DOCUMENTO}±S¥abc±S¥-1±S¥0±N¥{TIPO_DE_DOCUMENTO}±N", id="tabela com linhas invalidas e repetidas"),
    ],
)
def test_tipos_de_documento_da_pesquisa_gravam_somente_identificadores_validos(contexto_logado, tipos_enviados: str) -> None:
    # Arrange
    page, url = contexto_logado
    abrir_pesquisa_de_documentos(page, url)
    page.locator("#hdnTbTipoDocumento").evaluate("(campo, valor) => { campo.value = valor; }", tipos_enviados)

    # Act
    with page.expect_navigation():
        page.locator("button[name='sbmAlterarMdIaAdmPesqDoc']").first.click()

    # Assert
    abrir_pesquisa_de_documentos(page, url)
    linhas = page.locator("#tbTipoDocumento tr[id]")
    expect(linhas).to_have_count(1)
    expect(linhas).to_have_attribute("id", TIPO_DE_DOCUMENTO)
    expect(linhas).not_to_have_class(re.compile("trVermelha"))


@pytest.mark.parametrize(
    ("abrir", "campo_oculto", "botao", "mensagem"),
    [
        pytest.param(abrir_pesquisa_de_documentos, "#hdnIdMdIaAdmPesqDoc", "sbmAlterarMdIaAdmPesqDoc", "Pesquisa de Documentos não informada.", id="pesquisa de documentos"),
        pytest.param(abrir_alteracao_da_integracao, "#hdnIdMdIaAdmIntegracao", "sbmAlterarMdIaAdmIntegracao", "Integração não informada.", id="mapeamento da integracao"),
    ],
)
def test_alteracao_com_identificador_adulterado_no_campo_oculto_e_recusada(contexto_logado, abrir, campo_oculto: str, botao: str, mensagem: str) -> None:
    # Arrange
    page, url = contexto_logado
    abrir(page, url)
    page.locator(campo_oculto).evaluate("(campo) => { campo.value = 'abc'; }")

    # Act
    page.locator(f"button[name='{botao}']").first.click()

    # Assert
    expect(page.locator("body")).to_contain_text(mensagem)
