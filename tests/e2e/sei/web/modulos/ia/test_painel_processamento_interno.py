"""Painel "Processamento interno" da resposta do Assistente IA, com os passos e a reflexão do modelo.

A resposta do servidor ao selecionar o tópico é substituída por uma interação fixa, para o teste não
depender do Servidor de IA nem do histórico do usuário. Exige o Assistente IA exibido na Administração
e o usuário de teste com acesso ao chat.
"""
import json

import pytest
from playwright.sync_api import Browser, Page, expect

from helpers.login import entrar_no_sei

PASSOS = ["Analisando a pergunta", "Consultando documentos", "Gerando a resposta"]
REFLEXAO = "O usuário pediu um resumo."


@pytest.fixture(scope="module")
def pagina_chat(browser: Browser, base_url: str):
    contexto = browser.new_context(base_url=base_url, viewport={"width": 1600, "height": 900})
    pagina = contexto.new_page()
    entrar_no_sei(pagina)
    pagina.wait_for_function("typeof selecionaTopico === 'function'")
    pagina.evaluate("abrirChat(); expandirAssistente();")
    yield pagina
    contexto.close()


def carregar_resposta(pagina: Page, id_interacao: int, passos: list[str], reflexao: str | None) -> None:
    interacao = {
        "id_interacao": id_interacao,
        "id_mensagem": id_interacao,
        "pergunta": "Resuma o processo.",
        "dadosCitacoes": "",
        "favorito": False,
        "dth_cadastro": "22/12/2026 10:00",
        "upload": [],
        "status_requisicao": "200",
        "resposta": f"Resposta {id_interacao}.",
        "feedback": "0",
        "reasoning": reflexao,
        "status_execucao_historico": passos,
        "tempo_execucao": 1,
    }
    rota = "**/controlador_ajax.php?acao_ajax=md_ia_selecionar_topico*"
    pagina.unroute(rota)
    pagina.route(rota, lambda route: route.fulfill(content_type="application/json", body=json.dumps([interacao])))
    pagina.evaluate("selecionaTopico('', false)")
    expect(pagina.locator("#conversa .output", has_text=f"Resposta {id_interacao}.")).to_be_visible()


@pytest.mark.parametrize(
    ("id_interacao", "passos", "reflexao", "secoes"),
    [
        pytest.param(990201, PASSOS, None, ["Processamento Interno"], id="passos sem reflexao"),
        pytest.param(990202, PASSOS, REFLEXAO, ["Processamento Interno", "Reflexão interna da IA"], id="passos com reflexao"),
        pytest.param(990203, [], REFLEXAO, [], id="reflexao sem passos"),
    ],
)
def test_painel_exibe_o_que_foi_registrado_na_interacao(
    pagina_chat: Page, id_interacao: int, passos: list[str], reflexao: str | None, secoes: list[str]
) -> None:
    carregar_resposta(pagina_chat, id_interacao, passos, reflexao)
    painel = pagina_chat.locator("#conversa .reasoning-live")

    expect(painel).to_be_visible()
    painel.locator(".reasoning-toggle").click()

    expect(painel.locator(".reasoning-content")).to_be_visible()
    expect(painel.locator(".reasoning-status-item")).to_have_text(passos)
    expect(painel.locator(".reasoning-section-label")).to_have_text(secoes)
    expect(painel.locator(".reasoning-text")).to_have_text([reflexao] if reflexao else [])


@pytest.mark.parametrize("id_interacao", [pytest.param(990204, id="interacao sem passos nem reflexao")])
def test_painel_fica_oculto_quando_nada_foi_registrado(pagina_chat: Page, id_interacao: int) -> None:
    carregar_resposta(pagina_chat, id_interacao, [], None)

    painel = pagina_chat.locator("#conversa .reasoning-live")

    expect(painel).to_have_count(1)
    expect(painel).to_be_hidden()
