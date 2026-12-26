"""Login no SEI: pela tela do SIP, com o usuário interno, e pelo acesso externo, com o usuário externo do seed."""
import os
import re

from playwright.sync_api import Page, expect

# Usuário e senha da imagem de desenvolvimento do SEI (README do ops/docker-sei-localhost). Nunca use credencial de produção.
USUARIO = os.environ.get("SEI_USUARIO", "teste")
SENHA = os.environ.get("SEI_SENHA", "teste")
# Órgão do login; em base com mais de um órgão, informe SEI_ORGAO para escolhê-lo na tela.
ORGAO = os.environ.get("SEI_ORGAO", "ABC")


def entrar_no_sei(page: Page) -> None:
    """Entra no SEI pela tela de login do SIP e espera o Controle de Processos."""
    page.goto(f"/sip/login.php?sigla_orgao_sistema={ORGAO}&sigla_sistema=SEI&infra_url=L3NlaS8=")
    page.locator("#txtUsuario").fill(USUARIO)
    page.locator("#pwdSenha").fill(SENHA)
    # Base com um órgão só esconde o select; o órgão já vem pela URL.
    if "SEI_ORGAO" in os.environ and page.locator("#selOrgao").is_visible():
        page.locator("#selOrgao").select_option(label=ORGAO)
    page.locator("#sbmAcessar").click()
    # O login no SEI local leva mais de 20 segundos nesta configuração.
    expect(page.locator("#divControleProcessosConteudo")).to_be_visible(timeout=60_000)


# Usuário externo que o tests/e2e/seeds/peticionamento/seed.php grava no SEI do e2e.
USUARIO_EXTERNO = "e2e.usuario.externo@exemplo.gov.br"
# Segundo usuário externo do seed, que pede a alteração do responsável legal da empresa vinculada ao primeiro.
SEGUNDO_USUARIO_EXTERNO = "e2e.usuario.externo2@exemplo.gov.br"
SENHA_USUARIO_EXTERNO = "teste2026"


def entrar_no_acesso_externo(page: Page, usuario: str = USUARIO_EXTERNO) -> None:
    """Entra no acesso externo do SEI com um usuário externo do seed e espera o Controle de Acessos Externos."""
    page.goto("/sei/controlador_externo.php?acao=usuario_externo_logar&id_orgao_acesso_externo=0")
    page.locator("#txtEmail").fill(usuario)
    page.locator("#pwdSenha").fill(SENHA_USUARIO_EXTERNO)
    page.locator("#sbmLogin").click()
    expect(page).to_have_url(re.compile("acao=usuario_externo_controle_acessos"), timeout=60_000)
