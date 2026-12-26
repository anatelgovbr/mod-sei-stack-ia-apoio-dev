"""Valores fixos de texto das telas de administração do SEI IA lidos com conversão (relatório 12/09, IA-003).

Os sinalizadores S/N das telas Configurações do Assistente IA, Pesquisa de Documentos e ODSs da ONU chegam no POST
como botões de opção. A página lê o valor com MdIaParametroINT::lerValorPermitido, que troca o valor fora da lista
por vazio, e a RN recusa o vazio com a mensagem "<Campo> não informado(a).". Os testes cobrem o envio do valor
gravado, aceito sem mensagem, e o valor adulterado, recusado sem alterar o que está gravado.
Exigem o usuário de teste com perfil Administrador e os registros que o instalador do módulo grava no banco do e2e.
"""
import re

import pytest
from playwright.sync_api import Browser, Page, expect

from helpers.login import entrar_no_sei


def abrir_pelo_menu(page: Page, url: str, caminho: list[str], item: str, acao: str) -> None:
    page.goto(url)
    for botao in ["Administração", "Inteligência Artificial", *caminho]:
        page.get_by_role("button", name=botao, exact=True).click()
    page.get_by_role("link", name=item, exact=True).click()
    expect(page).to_have_url(re.compile(f"acao={acao}&infra_item_menu="))


def abrir_configuracoes_do_assistente(page: Page, url: str) -> None:
    abrir_pelo_menu(page, url, ["Assistente IA"], "Configurações do Assistente IA", "md_ia_adm_config_assistente_ia")


def abrir_pesquisa_de_documentos(page: Page, url: str) -> None:
    abrir_pelo_menu(page, url, [], "Pesquisa de Documentos", "md_ia_adm_pesq_doc_cadastro")


def abrir_ods_da_onu(page: Page, url: str) -> None:
    abrir_pelo_menu(page, url, [], "ODSs da ONU", "md_ia_adm_ods_onu")


TELAS = [
    pytest.param(abrir_configuracoes_do_assistente, "rdnBuscarWeb", "sbmAlterarMdIaAdmConfigAssistIA", "Buscar na Web não informado.", id="buscar na web do assistente"),
    pytest.param(abrir_pesquisa_de_documentos, "rdnExibirFuncionalidade", "sbmAlterarMdIaAdmPesqDoc", "Exibir Funcionalidade não informado.", id="exibir pesquisa de documentos"),
    pytest.param(abrir_ods_da_onu, "rdnExibirAvaliacao", "sbmAlterarMdIaAdmOdsOnu", "Fase de Avaliação Especializada por Racional não informada.", id="avaliacao por racional dos ods"),
]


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
    yield page, url, mensagens
    page.remove_listener("dialog", registrar_dialogo)


@pytest.mark.parametrize(("abrir", "campo", "botao", "mensagem"), TELAS)
@pytest.mark.parametrize("adulterar", [pytest.param(False, id="valor gravado"), pytest.param(True, id="valor adulterado")])
def test_sinalizador_fora_de_s_ou_n_e_recusado_sem_alterar_o_valor_gravado(pagina, abrir, campo: str, botao: str, mensagem: str, adulterar: bool) -> None:
    # Arrange
    page, url, mensagens = pagina
    abrir(page, url)
    opcao_marcada = page.locator(f"input[name='{campo}']:checked")
    valor_gravado = opcao_marcada.get_attribute("value")
    if adulterar:
        opcao_marcada.evaluate("(opcao) => { opcao.value = 'X'; }")

    # Act
    with page.expect_navigation():
        page.locator(f"button[name='{botao}']").first.click()
    page.wait_for_load_state("load")

    # Assert
    # A validação da RN aparece em alert; a página pode também repetir o texto no corpo.
    texto_exibido = " ".join(mensagens) + " " + page.locator("body").inner_text()
    assert (mensagem in texto_exibido) is adulterar
    abrir(page, url)
    expect(page.locator(f"input[name='{campo}']:checked")).to_have_attribute("value", valor_gravado)
