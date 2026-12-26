"""Navegação do módulo Controle Litigioso (litigioso) nos processos que o tests/e2e/seeds/litigioso/seed.php grava.

Cada teste usa um processo próprio, achado pela especificação na unidade TESTE: o módulo não tem tela para excluir um
controle, e o banco do e2e é recriado a cada rodada do executar_testes_e2e.
"""
import time

from playwright.sync_api import Frame, Page, expect

from helpers.controle_demandas import entrar_na_unidade_de_teste, frame_com

PROCESSO_CADASTRO = "E2E Litigioso Cadastro"
PROCESSO_SITUACAO = "E2E Litigioso Situação"
PROCESSO_DECISAO = "E2E Litigioso Decisão"
PROCESSO_LOG_SIGEC = "E2E Litigioso Log SIGEC"
PROCESSO_MULTAS_MESMA_INFRACAO = "E2E Litigioso Multas na Mesma Infração"

ICONE_CADASTRO_CONTROLE = "img[title='Cadastrar/Alterar Controle Litigioso']"
ICONE_CADASTRO_SITUACOES = "img[title='Controle Litigioso - Cadastro de Situações']"


def abrir_processo(page: Page, especificacao: str) -> None:
    """Abre o processo do seed pela especificação, no Controle de Processos da unidade TESTE."""
    entrar_na_unidade_de_teste(page)
    page.locator(f'#divControleProcessosConteudo a[aria-label*="{especificacao}"]').first.click()
    # Os ícones do módulo só respondem depois que a árvore termina de carregar.
    page.wait_for_load_state("networkidle")


def numero_do_documento(page: Page, serie: str) -> str:
    """Número SEI do documento da série na árvore do processo aberto, como "0000012"."""
    texto = frame_com(page, f"a:has-text('{serie}')").locator(f"a:has-text('{serie}')").first.inner_text()
    return texto.split("(")[1].split(")")[0]


def abrir_cadastro_controle(page: Page) -> Frame:
    """Abre o cadastro do controle pelo ícone do processo."""
    frame_com(page, ICONE_CADASTRO_CONTROLE).locator(ICONE_CADASTRO_CONTROLE).click()
    return frame_com(page, "#sbmValidarNumeroSei")


def abrir_cadastro_situacoes(page: Page, serie: str) -> Frame:
    """Seleciona o documento da série na árvore e abre o cadastro de situações pelo ícone do documento."""
    # O clique na árvore recarrega a barra de ícones do documento; o ícone só vale na barra nova.
    barra = page.frame(name="ifrConteudoVisualizacao")
    with barra.expect_navigation():
        page.frame(name="ifrArvore").locator(f"a:has-text('{serie}')").first.click()
    barra.locator(ICONE_CADASTRO_SITUACOES).first.click()
    return frame_com(page, "#selFases")


def adicionar_situacao(page: Page, cadastro: Frame, serie: str, situacao: str) -> None:
    """Valida o documento da série, escolhe a situação da fase do seed e adiciona a linha na lista de situações."""
    cadastro.locator("#txtNumeroSei").fill(numero_do_documento(page, serie))
    cadastro.locator("#btnValidarNumeroSei").click()
    expect(cadastro.locator("#txtTipoDocumento")).to_have_value(serie)
    cadastro.locator("#selFases").select_option(label="E2E Instrução")
    # As situações da fase chegam por Ajax depois da escolha da fase.
    expect(cadastro.locator("#selSituacoes option", has_text=situacao)).to_be_attached()
    cadastro.locator("#selSituacoes").select_option(label=situacao)
    cadastro.locator("#btnAdicionar").click()
    expect(cadastro.locator("#tbSituacao")).to_contain_text(situacao)


def esperar_visualizacao_do_documento(page: Page, timeout: int = 60_000) -> None:
    """Espera a árvore recarregada mostrar um documento: depois de salvar, as telas do módulo recriam os iframes."""
    fim = time.monotonic() + timeout / 1000
    while time.monotonic() < fim:
        if any("acao=documento_visualizar" in frame.url for frame in page.frames):
            # A árvore também recarrega; os ícones do módulo só respondem depois disso.
            page.wait_for_load_state("networkidle")
            return
        page.wait_for_timeout(300)
    raise AssertionError("A visualização do documento não abriu depois de salvar.")


def salvar_situacoes(page: Page, cadastro: Frame) -> None:
    """Salva o cadastro de situações; a tela volta para a visualização do documento."""
    cadastro.locator("#sbmCadastrarSituacao").first.click()
    esperar_visualizacao_do_documento(page)
