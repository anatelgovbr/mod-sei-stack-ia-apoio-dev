"""Sanitização da resposta do Assistente IA antes da exibição (Parecer BBSIA A2 e relatório AWS A6).

Os testes chamam markdownToHTML, a função que monta o HTML da resposta final, do streaming e do
histórico, na página do Controle de Processos, sem depender do Servidor de IA. Exigem o Assistente IA
exibido na Administração e o usuário de teste com acesso ao chat.
"""
import pytest
from playwright.sync_api import Browser, Page

from helpers.login import entrar_no_sei

RENDERIZAR_E_INSPECIONAR = """(markdown) => new Promise((resolve) => {
    window.__xss = 0;
    const resposta = document.createElement('div');
    resposta.innerHTML = markdownToHTML(markdown, 'teste');
    document.body.appendChild(resposta);
    setTimeout(() => {
        const elementos = [...resposta.querySelectorAll('*')];
        const resultado = {
            executou: window.__xss,
            atributosEvento: elementos.flatMap((e) => [...e.attributes].map((a) => a.name)).filter((n) => n.startsWith('on')),
            linksJavascript: elementos.filter((e) => (e.getAttribute('href') || '').trim().toLowerCase().startsWith('javascript:')).length,
            tagsProibidas: elementos.map((e) => e.tagName.toLowerCase()).filter((t) => ['script', 'iframe', 'img', 'svg', 'object', 'embed', 'style', 'form', 'input', 'button'].includes(t)),
        };
        resposta.remove();
        resolve(resultado);
    }, 1000);
})"""

TEXTO_DO_SELETOR = """([markdown, seletor]) => {
    const resposta = document.createElement('div');
    resposta.innerHTML = markdownToHTML(markdown, 'teste');
    const elemento = resposta.querySelector(seletor);
    return elemento ? elemento.textContent : null;
}"""


@pytest.fixture(scope="module")
def pagina_chat(browser: Browser, base_url: str):
    contexto = browser.new_context(base_url=base_url)
    pagina = contexto.new_page()
    entrar_no_sei(pagina)
    pagina.wait_for_function("typeof markdownToHTML === 'function' && typeof DOMPurify !== 'undefined'")
    yield pagina
    contexto.close()


@pytest.mark.parametrize(
    "markdown",
    [
        pytest.param('<img src=x onerror="window.__xss=1">', id="imagem com onerror"),
        pytest.param('<svg onload="window.__xss=1"></svg>', id="svg com onload"),
        pytest.param("<script>window.__xss=1</script>", id="script em bloco de tag"),
        pytest.param('<p><img src=x onerror="window.__xss=1"></p>', id="imagem dentro de bloco de tag"),
        pytest.param('<iframe srcdoc="<script>parent.__xss=1</script>"></iframe>', id="iframe com srcdoc"),
        pytest.param('<a href="#" onmouseover="window.__xss=1">passe o mouse</a>', id="link com atributo de evento"),
        pytest.param("[clique](javascript:window.__xss=1)", id="link javascript em markdown"),
        pytest.param('<a href="javascript:window.__xss=1">clique</a>', id="link javascript em html"),
        pytest.param('Resumo ![](https://exemplo.invalid/coleta?dado=sigiloso)', id="imagem externa para coleta de dados"),
    ],
)
def test_resposta_com_conteudo_executavel_e_exibida_sem_executar_codigo(pagina_chat: Page, markdown: str) -> None:
    # Arrange: pagina_chat com o Assistente IA carregado.

    # Act
    resultado = pagina_chat.evaluate(RENDERIZAR_E_INSPECIONAR, markdown)

    # Assert
    assert resultado == {"executou": 0, "atributosEvento": [], "linksJavascript": 0, "tagsProibidas": []}


@pytest.mark.parametrize(
    "markdown",
    [
        pytest.param('Resumo <img src=x onerror="window.__xss=1"> fim', id="imagem com onerror"),
        pytest.param("Resumo <script>window.__xss=1</script> fim", id="script"),
    ],
)
def test_resposta_exibida_no_chat_nao_executa_codigo_e_mantem_o_texto_puro(pagina_chat: Page, markdown: str) -> None:
    # Arrange: pagina_chat com o Assistente IA carregado.

    # Act
    resultado = pagina_chat.evaluate(
        """(markdown) => new Promise((resolve) => {
            window.__xss = 0;
            const conversa = document.createElement('div');
            const mensagem = document.createElement('div');
            document.body.appendChild(conversa);
            insereResposta({id_mensagem: 990001, resposta: markdown}, mensagem, conversa, 'agora');
            setTimeout(() => {
                const resultado = {executou: window.__xss, textoPuro: document.getElementById('textoPuro990001').textContent};
                conversa.remove();
                resolve(resultado);
            }, 1000);
        })""",
        markdown,
    )

    # Assert
    assert resultado == {"executou": 0, "textoPuro": markdown}


@pytest.mark.parametrize(
    ("markdown", "seletor", "texto_esperado"),
    [
        pytest.param("# Resumo do processo", "h1", "Resumo do processo", id="titulo"),
        pytest.param("O **prazo final** vence hoje", "strong", "prazo final", id="negrito"),
        pytest.param("| Campo | Valor |\n|---|---|\n| Prazo | 10 dias |", "table td:last-child", "10 dias", id="tabela"),
        pytest.param("- item um\n- item dois", "ul li:last-child", "item dois", id="lista"),
        pytest.param("Situa\u00e7\u00e3o: conclu\u00eddo \u2705 com ressalva \u26a0\ufe0f", "p", "Situa\u00e7\u00e3o: conclu\u00eddo \u2705 com ressalva \u26a0\ufe0f", id="emojis e acentos"),
        pytest.param('```python\nprint("olá")\n```', ".code-container code", 'print("olá")', id="bloco de codigo python"),
        pytest.param("[Portal gov.br](https://www.gov.br)", 'a[href="https://www.gov.br"]', "Portal gov.br", id="link externo"),
        pytest.param("<Regras_de_Redacao>Usar ordem direta</Regras_de_Redacao>", "p", "Usar ordem direta", id="tag propria de prompt mantem o texto"),
    ],
)
def test_resposta_valida_mantem_a_formatacao(pagina_chat: Page, markdown: str, seletor: str, texto_esperado: str) -> None:
    # Arrange: pagina_chat com o Assistente IA carregado.

    # Act
    texto = pagina_chat.evaluate(TEXTO_DO_SELETOR, [markdown, seletor])

    # Assert
    assert texto is not None and texto.strip() == texto_esperado


@pytest.mark.parametrize("markdown", [pytest.param('```python\nprint("olá")\n```', id="bloco de codigo python")])
def test_botao_copiar_do_bloco_de_codigo_funciona_sem_atributo_de_evento(pagina_chat: Page, markdown: str) -> None:
    # Arrange
    pagina_chat.evaluate(
        """(markdown) => {
            window.__copiado = null;
            window.copyCode = (id) => { window.__copiado = id; };
            const resposta = document.createElement('div');
            resposta.id = 'resposta-copiar';
            resposta.innerHTML = markdownToHTML(markdown, 'teste');
            document.body.appendChild(resposta);
        }""",
        markdown,
    )
    botao = pagina_chat.locator("#resposta-copiar .code-actions a")

    # Act
    botao.dispatch_event("click")

    # Assert
    assert botao.get_attribute("onclick") is None
    assert pagina_chat.evaluate("window.__copiado") == "teste1"


@pytest.mark.parametrize(
    ("expressao_da_versao", "versao_minima"),
    [
        pytest.param("DOMPurify.version", (3, 5, 1), id="DOMPurify 3.5.1"),
        pytest.param("hljs.versionString", (11, 12, 0), id="highlight.js 11.12.0"),
    ],
)
def test_bibliotecas_da_resposta_tem_a_versao_atualizada(pagina_chat: Page, expressao_da_versao: str, versao_minima: tuple) -> None:
    # Arrange: pagina_chat com as bibliotecas carregadas pelo Assistente IA.

    # Act
    versao = pagina_chat.evaluate(expressao_da_versao)

    # Assert
    assert tuple(int(parte) for parte in versao.split(".")) >= versao_minima


@pytest.mark.parametrize(
    ("markdown", "html_esperado"),
    [
        pytest.param("<p>bloco html</p>\n\ntexto", "<p>bloco html</p><p>texto</p>", id="bloco html seguido de paragrafo"),
    ],
)
def test_marked_atualizado_nao_insere_quebra_entre_blocos(pagina_chat: Page, markdown: str, html_esperado: str) -> None:
    # Arrange: pagina_chat com o marked carregado pelo Assistente IA. A partir da versão 13, o marked não separa
    # com quebra de linha o bloco HTML do parágrafo seguinte; a versão 12 separava.

    # Act
    html = pagina_chat.evaluate("(markdown) => marked.parse(markdown)", markdown)

    # Assert
    assert html.strip() == html_esperado
