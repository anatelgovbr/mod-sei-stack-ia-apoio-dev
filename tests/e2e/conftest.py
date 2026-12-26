"""Configuração comum dos testes de navegador do SEI."""
import os

import pytest
from playwright.sync_api import Browser, expect

# Cada verificação espera até 30 segundos: o SEI local responde devagar nesta configuração.
expect.set_options(timeout=30_000)


# No make assistir_testes_e2e, deixa o MailCatcher aberto em uma janela própria: o e-mail entra na lista quando o SEI envia.
@pytest.fixture(autouse=True)
def janela_de_emails_para_assistir(browser: Browser):
    if "E2E_PAUSA_SEGUNDOS" not in os.environ:
        yield
        return

    contexto = browser.new_context()
    contexto.new_page().goto("http://smtp:1080/")
    yield
    contexto.close()
