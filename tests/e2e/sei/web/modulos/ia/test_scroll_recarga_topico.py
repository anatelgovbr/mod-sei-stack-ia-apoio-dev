"""Posição de leitura da conversa do Assistente IA quando o tópico é recarregado ao fim de uma resposta.

O tópico é recarregado por selecionaTopico com preservarScrollConversa. A resposta do servidor é
substituída por um tópico fixo com prompts longos, que são recolhidos na tela, para o teste não depender
do Servidor de IA nem do histórico do usuário. Exige o Assistente IA exibido na Administração e o
usuário de teste com acesso ao chat.
"""
import json

import pytest
from playwright.sync_api import Browser, Page, Route

from helpers.login import entrar_no_sei

PROMPT_LONGO = "\n".join(f"Linha {numero} do prompt longo enviado ao assistente." for numero in range(1, 41))


def topico_com_prompts_longos(quantidade: int) -> list:
    return [
        {
            "id_interacao": 990100 + indice,
            "id_mensagem": 990100 + indice,
            "pergunta": PROMPT_LONGO,
            "dadosCitacoes": "",
            "favorito": False,
            "dth_cadastro": "10/11/2026 10:00",
            "upload": [],
            "status_requisicao": "200",
            "resposta": f"Resposta {indice}.",
            "feedback": "0",
            "status_execucao_historico": None,
            "tempo_execucao": 1,
        }
        for indice in range(quantidade)
    ]


RECARREGAR_E_MEDIR = """(posicao) => new Promise((resolve) => {
    selecionaTopico('', false);
    const conversa = document.getElementById('conversa');
    setTimeout(() => {
        if (posicao === 'fim') {
            conversa.scrollTop = conversa.scrollHeight;
        } else {
            conversa.scrollTop = Math.floor(conversa.scrollHeight / 2);
        }
        const referencia = [...conversa.querySelectorAll('.interaction.agent')]
            .find((e) => e.getBoundingClientRect().top >= conversa.getBoundingClientRect().top);
        const indice = [...conversa.querySelectorAll('.interaction.agent')].indexOf(referencia);
        const deslocamentoAntes = referencia.getBoundingClientRect().top - conversa.getBoundingClientRect().top;

        selecionaTopico('', false, true);
        setTimeout(() => {
            const elementoDepois = conversa.querySelectorAll('.interaction.agent')[indice];
            resolve({
                distanciaAteFim: conversa.scrollHeight - (conversa.scrollTop + conversa.clientHeight),
                deslocamentoAntes: deslocamentoAntes,
                deslocamentoDepois: elementoDepois.getBoundingClientRect().top - conversa.getBoundingClientRect().top,
            });
        }, 1500);
    }, 1500);
})"""


@pytest.fixture(scope="module")
def pagina_chat(browser: Browser, base_url: str):
    contexto = browser.new_context(base_url=base_url, viewport={"width": 1600, "height": 900})
    pagina = contexto.new_page()
    entrar_no_sei(pagina)
    pagina.wait_for_function("typeof selecionaTopico === 'function'")
    pagina.evaluate("abrirChat(); expandirAssistente();")
    pagina.route(
        "**/controlador_ajax.php?acao_ajax=md_ia_selecionar_topico*",
        lambda route: route.fulfill(content_type="application/json", body=json.dumps(topico_com_prompts_longos(12))),
    )
    yield pagina
    contexto.close()


@pytest.mark.parametrize("posicao", [pytest.param("fim", id="usuario no fim da conversa")])
def test_recarga_do_topico_mantem_o_usuario_no_fim_da_conversa(pagina_chat: Page, posicao: str) -> None:
    # Arrange: pagina_chat com o tópico de prompts longos no lugar da resposta do servidor.

    # Act
    resultado = pagina_chat.evaluate(RECARREGAR_E_MEDIR, posicao)

    # Assert
    assert resultado["distanciaAteFim"] <= 80


@pytest.mark.parametrize("posicao", [pytest.param("meio", id="usuario no meio da conversa")])
def test_recarga_do_topico_mantem_o_mesmo_trecho_na_tela(pagina_chat: Page, posicao: str) -> None:
    # Arrange: pagina_chat com o tópico de prompts longos no lugar da resposta do servidor.

    # Act
    resultado = pagina_chat.evaluate(RECARREGAR_E_MEDIR, posicao)

    # Assert
    assert abs(resultado["deslocamentoDepois"] - resultado["deslocamentoAntes"]) <= 5


@pytest.mark.parametrize("tolerancia_px", [pytest.param(1, id="usuario no fim da conversa")])
def test_nova_medicao_da_conversa_nao_move_a_posicao_de_leitura(pagina_chat: Page, tolerancia_px: int) -> None:
    # Arrange
    pagina_chat.evaluate(
        """() => new Promise((resolve) => {
            selecionaTopico('', false);
            setTimeout(() => {
                const conversa = document.getElementById('conversa');
                conversa.scrollTop = conversa.scrollHeight;
                resolve();
            }, 1500);
        })"""
    )

    # Act
    distancia = pagina_chat.evaluate(
        """() => {
            controlaTamanhoConteudoChat('', false);
            const conversa = document.getElementById('conversa');
            return conversa.scrollHeight - (conversa.scrollTop + conversa.clientHeight);
        }"""
    )

    # Assert
    assert distancia <= tolerancia_px


@pytest.mark.parametrize("biblioteca", [pytest.param("modulos/ia/lib/purify/purify.js?", id="DOMPurify")])
def test_biblioteca_de_sanitizacao_e_pedida_com_versao_para_renovar_o_cache(pagina_chat: Page, biblioteca: str) -> None:
    # Arrange: pagina_chat com o Assistente IA carregado.

    # Act
    enderecos = pagina_chat.evaluate("[...document.scripts].map((s) => s.getAttribute('src') || '')")

    # Assert
    assert any(endereco.startswith(biblioteca) for endereco in enderecos)
