"""Testes do Controle de Demandas. Gravam no processo de teste (SEI_RI_PROCESSO) pela tela, como um usuário.

Usuário com acesso ao Controle de Demandas na unidade SEI_RI_UNIDADE: SEI_USUARIO, SEI_SENHA e SEI_ORGAO.
"""
import pytest
from playwright.sync_api import Dialog, Page


@pytest.fixture(scope="session")
def browser_context_args(browser_context_args: dict) -> dict:
    # Tela alta o bastante para o formulário do cadastro sair inteiro nos prints.
    return {**browser_context_args, "viewport": {"width": 1400, "height": 1100}}


@pytest.fixture
def alertas(page: Page) -> list:
    """Textos dos alert() e confirm() da página, aceitos na ordem em que aparecem."""
    textos = []

    def ao_abrir(dialogo: Dialog) -> None:
        textos.append(dialogo.message)
        dialogo.accept()

    page.on("dialog", ao_abrir)
    return textos
