"""Testes do Controle Litigioso. Gravam pela tela, como um usuário, cada um no próprio processo do seed."""
import pytest
from playwright.sync_api import Dialog, Page


@pytest.fixture(scope="session")
def browser_context_args(browser_context_args: dict) -> dict:
    # Tela alta o bastante para os formulários do módulo saírem inteiros no retrato da falha.
    return {**browser_context_args, "viewport": {"width": 1400, "height": 1300}}


@pytest.fixture
def alertas(page: Page) -> list:
    """Textos dos alert() e confirm() da página, aceitos na ordem em que aparecem."""
    textos = []

    def ao_abrir(dialogo: Dialog) -> None:
        textos.append(dialogo.message)
        dialogo.accept()

    page.on("dialog", ao_abrir)
    return textos
