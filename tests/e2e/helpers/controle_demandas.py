"""Navegação do módulo Controle de Demandas (relacionamento-institucional) e registro das evidências por história."""
import os
import re
import time
import unicodedata
from pathlib import Path

from playwright.sync_api import Error, Frame, Locator, Page, expect

# Processo com Controle de Demandas que o seed.php grava na unidade TESTE. O número é gerado na hora, e o processo
# é achado pela especificação. SEI_RI_PROCESSO abre outro processo pelo número.
PROCESSO_TESTE = os.environ.get("SEI_RI_PROCESSO", "")
ESPECIFICACAO_TESTE = "E2E Controle de Demandas"
UNIDADE_TESTE = os.environ.get("SEI_RI_UNIDADE", "TESTE")
PASTA_EVIDENCIAS = Path(os.environ.get("SEI_EVIDENCIAS", "test-results/evidencias"))


def frame_com(page: Page, seletor: str, timeout: int = 30_000) -> Frame:
    """Devolve o frame que contém o seletor; as telas do módulo abrem em iframes aninhados do processo."""
    fim = time.monotonic() + timeout / 1000
    while time.monotonic() < fim:
        for frame in page.frames:
            try:
                if frame.locator(seletor).count() > 0:
                    return frame
            except Error:
                continue
        page.wait_for_timeout(300)
    raise AssertionError(f"Nenhum frame tem o seletor {seletor}")


def entrar_na_unidade_de_teste(page: Page) -> None:
    """Troca para a unidade do teste; o SEI reabre na última unidade usada."""
    unidade = page.locator("#lnkInfraUnidade:visible")
    if unidade.inner_text().strip() == UNIDADE_TESTE:
        return
    unidade.click()
    page.locator(f'label[title="{UNIDADE_TESTE}"]').click()
    expect(page.locator("#lnkInfraUnidade:visible")).to_have_text(UNIDADE_TESTE)


def abrir_listagem(page: Page, protocolo: str = PROCESSO_TESTE) -> Frame:
    """Abre o processo e a listagem "Controles de Demandas do Processo" pelo ícone da árvore."""
    entrar_na_unidade_de_teste(page)
    link = f'a:has-text("{protocolo}")' if protocolo else f'a[aria-label*="{ESPECIFICACAO_TESTE}"]'
    page.locator(f"#divControleProcessosConteudo {link}").first.click()
    return abrir_listagem_do_processo_aberto(page)


def abrir_listagem_do_processo_aberto(page: Page) -> Frame:
    """Clica no ícone do Controle de Demandas na árvore do processo já aberto."""
    # O ícone só abre a listagem depois que a árvore termina de carregar.
    page.wait_for_load_state("networkidle")
    icone = 'a:has(img[title^="Controle de Demandas:"])'
    frame_com(page, icone).locator(icone).first.click()
    return frame_com(page, 'th:has-text("Documentos Principais da Demanda")')


def esperar_alerta(page: Page, alertas: list, texto: str, timeout: int = 60_000) -> None:
    """Espera um alert() com o texto; o aviso de gravação da Infra sai como alert() ao recarregar a tela."""
    fim = time.monotonic() + timeout / 1000
    while time.monotonic() < fim:
        if any(texto in alerta for alerta in alertas):
            return
        page.wait_for_timeout(300)
    raise AssertionError(f"Alerta '{texto}' não apareceu. Alertas recebidos: {alertas}")


def abrir_cadastro(page: Page, protocolo: str = PROCESSO_TESTE) -> Frame:
    """Abre a tela de cadastro do Controle de Demandas do processo."""
    abrir_listagem(page, protocolo).locator('a[href*="md_ri_cadastro_cadastrar"]').first.click()
    return frame_com(page, "#txtNumeroSei")


def salvar(page: Page, frame: Frame, mensagem: str) -> Frame:
    """Clica no Salvar visível da tela e devolve o frame recarregado com a mensagem de gravação."""
    with frame.expect_navigation(timeout=60_000):
        frame.locator('button:visible:has-text("Salvar")').first.click()
    return frame_com(page, f':text("{mensagem}")')


def trocar_tela(page: Page, frame: Frame, botao: str, marca: str) -> Frame:
    """Troca entre Cadastro, Respostas e Solicitações, que abrem no mesmo frame."""
    frame.locator(f'button:visible:has-text("{botao}")').first.click()
    return frame_com(page, marca)


def modal(page: Page) -> Frame:
    """Frame do modal aberto por infraAbrirJanelaModal."""
    frame_com(page, 'button[name="btnFechar"]')
    return page.frame(name="modal-frame")


def mostrar_alerta(frame: Frame, texto: str) -> None:
    """Reproduz na tela o texto de um alert() nativo, que não sai no print do navegador headless."""
    frame.evaluate(
        """texto => {
            const faixa = document.createElement('div');
            faixa.className = 'evidencia-alerta';
            faixa.style.cssText = 'position:fixed;top:8px;left:8px;right:8px;z-index:99999;padding:10px;'
                + 'background:#fff3cd;border:2px dashed #b38600;font:bold 15px sans-serif;color:#000';
            faixa.textContent = 'Registro do teste. Alerta exibido pelo sistema: ' + texto;
            document.body.appendChild(faixa);
        }""",
        texto,
    )


def esconder_alertas(frame: Frame) -> None:
    frame.evaluate("() => document.querySelectorAll('.evidencia-alerta').forEach(e => e.remove())")


class Evidencias:
    """Prints numerados de uma história, em <SEI_EVIDENCIAS>/<história>/<história>_NN_<passo>.png."""

    _contadores: dict = {}

    def __init__(self, historia: str) -> None:
        self.historia = historia
        self.pasta = PASTA_EVIDENCIAS / historia
        self.pasta.mkdir(parents=True, exist_ok=True)

    def registrar(self, alvo: Page | Locator, passo: str) -> Path:
        numero = Evidencias._contadores.get(self.historia, 0) + 1
        Evidencias._contadores[self.historia] = numero
        sem_acento = unicodedata.normalize("NFKD", passo.lower()).encode("ascii", "ignore").decode()
        nome = re.sub(r"[^a-z0-9]+", "_", sem_acento).strip("_")
        caminho = self.pasta / f"{self.historia}_{numero:02d}_{nome}.png"
        if isinstance(alvo, Locator):
            alvo.scroll_into_view_if_needed()
        alvo.screenshot(path=str(caminho))
        return caminho
