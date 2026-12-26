"""Popover das fontes citadas na resposta do Assistente IA, com tippy.js no lugar do Bootstrap 4 (relatório AWS 4.4).

O teste monta, na página do Controle de Processos, uma resposta com fontes no formato que o Servidor de IA devolve
(atributo title "título | trecho") e chama insereCitacaoFonte, sem depender do Servidor de IA. Exige o Assistente IA
exibido na Administração e o usuário de teste com acesso ao chat.
"""
import pytest
from playwright.sync_api import Browser, Page

from helpers.login import entrar_no_sei

MONTAR_RESPOSTA = """(fontes) => {
    window.__xss = 0;
    document.querySelectorAll('#respostaComFontes').forEach((antiga) => antiga.remove());
    const resposta = document.createElement('div');
    resposta.id = 'respostaComFontes';
    resposta.innerHTML = fontes.map((titulo, i) => {
        const fonte = document.createElement('span');
        fonte.className = 'AssistenteSEIIAfonteResposta';
        fonte.setAttribute('title', titulo);
        fonte.textContent = '[' + (i + 1) + ']';
        return fonte.outerHTML;
    }).join(' ');
    (document.querySelector('#chat_ia .widget-content') || document.body).appendChild(resposta);
    insereCitacaoFonte(resposta);
}"""

LER_POPOVER = """() => {
    const caixas = [...document.querySelectorAll('.tippy-box[data-theme~="popoverChatIa"]')]
        .filter((caixa) => caixa.getAttribute('data-state') === 'visible');
    return {
        abertos: caixas.length,
        titulo: caixas.length ? caixas[0].querySelector('.popover-header').textContent : null,
        trecho: caixas.length && caixas[0].querySelector('.popover-body') ? caixas[0].querySelector('.popover-body').textContent : null,
        tagsDoTrecho: caixas.length ? [...caixas[0].querySelectorAll('.tippy-content *')].map((e) => e.tagName.toLowerCase()) : [],
        executou: window.__xss,
    };
}"""

FONTE_COM_TRECHO = "Despacho 10/2026 | Trecho do despacho\nsegunda linha"
FONTE_SO_TITULO = "Ofício 5/2026"


@pytest.fixture(scope="module")
def pagina_chat(browser: Browser, base_url: str):
    contexto = browser.new_context(base_url=base_url)
    pagina = contexto.new_page()
    erros_javascript = []
    pagina.on("pageerror", lambda erro: erros_javascript.append(str(erro)))
    entrar_no_sei(pagina)
    pagina.wait_for_function("typeof insereCitacaoFonte === 'function' && typeof tippy === 'function'")
    pagina.locator(".chat-open").first.click()
    pagina.locator("#chat_ia .widget-content").wait_for(state="visible")
    pagina.erros_javascript = erros_javascript
    yield pagina
    contexto.close()


def abrir_fonte(pagina: Page, numero: int, forma: str) -> None:
    fonte = pagina.locator("#respostaComFontes .AssistenteSEIIAfonteResposta").nth(numero - 1)
    if forma == "clique":
        fonte.click()
    else:
        fonte.focus()
        pagina.keyboard.press(forma)
    pagina.wait_for_timeout(500)


@pytest.mark.parametrize("forma", [
    pytest.param("clique", id="clique"),
    pytest.param("Enter", id="tecla Enter"),
    pytest.param(" ", id="tecla Espaço"),
])
def test_fonte_abre_o_popover_com_titulo_e_trecho(pagina_chat: Page, forma: str) -> None:
    # Arrange
    pagina_chat.evaluate(MONTAR_RESPOSTA, [FONTE_COM_TRECHO, FONTE_SO_TITULO])

    # Act
    abrir_fonte(pagina_chat, 1, forma)

    # Assert
    assert pagina_chat.evaluate(LER_POPOVER) == {
        "abertos": 1,
        "titulo": "Despacho 10/2026",
        "trecho": "Trecho do despachosegunda linha",
        "tagsDoTrecho": ["h3", "strong", "div", "div", "br"],
        "executou": 0,
    }


@pytest.mark.parametrize("fechar", [
    pytest.param("Escape", id="tecla Esc"),
    pytest.param("fora", id="clique fora do popover"),
    pytest.param("outra fonte", id="abrir outra fonte"),
])
def test_popover_fecha_e_so_um_fica_aberto(pagina_chat: Page, fechar: str) -> None:
    # Arrange
    pagina_chat.evaluate(MONTAR_RESPOSTA, [FONTE_COM_TRECHO, FONTE_SO_TITULO])
    abrir_fonte(pagina_chat, 1, "clique")
    abertos_antes = pagina_chat.evaluate(LER_POPOVER)["abertos"]

    # Act
    if fechar == "Escape":
        pagina_chat.keyboard.press("Escape")
    elif fechar == "fora":
        pagina_chat.mouse.click(5, 5)
    else:
        abrir_fonte(pagina_chat, 2, "clique")
    pagina_chat.wait_for_timeout(500)

    # Assert
    esperado = {"outra fonte": (1, 1, FONTE_SO_TITULO)}.get(fechar, (1, 0, None))
    resultado = pagina_chat.evaluate(LER_POPOVER)
    assert (abertos_antes, resultado["abertos"], resultado["titulo"]) == esperado


@pytest.mark.parametrize("titulo", [
    pytest.param('Doc <img src=x onerror="window.__xss=1"> | trecho <script>window.__xss=1</script>', id="html no título e no trecho"),
])
def test_popover_exibe_o_html_da_fonte_como_texto(pagina_chat: Page, titulo: str) -> None:
    # Arrange
    pagina_chat.evaluate(MONTAR_RESPOSTA, [titulo])

    # Act
    abrir_fonte(pagina_chat, 1, "clique")

    # Assert
    resultado = pagina_chat.evaluate(LER_POPOVER)
    assert (resultado["titulo"], resultado["trecho"], resultado["executou"], "img" in resultado["tagsDoTrecho"]) == (
        'Doc <img src=x onerror="window.__xss=1">', "trecho <script>window.__xss=1</script>", 0, False)


@pytest.mark.parametrize("expressao", [
    pytest.param("[...document.scripts].filter((s) => /bootstrap@4|jquery-sortable/.test(s.src)).length", id="scripts do Bootstrap 4 e do jquery-sortable"),
])
def test_chat_carrega_sem_bootstrap_4_e_sem_erro_de_javascript(pagina_chat: Page, expressao: str) -> None:
    # Arrange: pagina_chat com o Assistente IA carregado.

    # Act
    scripts = pagina_chat.evaluate(expressao)

    # Assert
    assert (scripts, pagina_chat.erros_javascript) == (0, [])


@pytest.mark.parametrize("caminho", [
    pytest.param("/sei/modulos/ia/lib/bootstrap@4.6.2/bootstrap.bundle.min.js", id="bundle do Bootstrap 4"),
    pytest.param("/sei/modulos/ia/lib/jquery-sortable/jquery-sortable.js", id="jquery-sortable sem uso"),
])
def test_bibliotecas_removidas_nao_sao_mais_servidas(pagina_chat: Page, caminho: str) -> None:
    # Arrange: pagina_chat com a sessão do SEI.

    # Act
    resposta = pagina_chat.request.get(caminho)

    # Assert
    assert resposta.status == 404


ESQUEMAS = ("azul_celeste", "azul_claro", "cereja", "cinza_escuro", "preto", "roxo", "verde_floresta", "verde_mar", "vermelho")

CONTRASTE_DO_POPOVER = """() => {
    const caixa = [...document.querySelectorAll('.tippy-box[data-theme~="popoverChatIa"]')].find((c) => c.getAttribute('data-state') === 'visible');
    function rgb(cor) { return (cor.match(/[\\d.]+/g) || []).map(Number); }
    function fundo(elemento) {
        for (let atual = elemento; atual; atual = atual.parentElement) {
            const cor = rgb(getComputedStyle(atual).backgroundColor);
            if (cor.length >= 3 && (cor.length < 4 || cor[3] === 1)) return cor;
        }
        return [255, 255, 255];
    }
    function luminancia(cor) {
        const canais = cor.slice(0, 3).map((valor) => {
            valor /= 255;
            return valor <= 0.04045 ? valor / 12.92 : ((valor + 0.055) / 1.055) ** 2.4;
        });
        return 0.2126 * canais[0] + 0.7152 * canais[1] + 0.0722 * canais[2];
    }
    function contraste(elemento) {
        const frente = luminancia(rgb(getComputedStyle(elemento).color));
        const atras = luminancia(fundo(elemento));
        return (Math.max(frente, atras) + 0.05) / (Math.min(frente, atras) + 0.05);
    }
    return {
        titulo: contraste(caixa.querySelector('.popover-header strong')),
        trecho: contraste(caixa.querySelector('.quote-text')),
    };
}"""


def salvar_esquema(page: Page, configuracao: str, esquema: str) -> None:
    page.goto(configuracao)
    if page.locator("#selInfraCores").input_value() != esquema:
        with page.expect_navigation():
            page.locator("#selInfraCores").select_option(esquema)
    with page.expect_navigation():
        page.locator("#divInfraBarraComandosSuperior button[name=sbmUsuarioConfigurar]").click()


def test_popover_da_fonte_tem_contraste_em_todos_os_esquemas(page: Page) -> None:
    entrar_no_sei(page)
    inicio = page.url
    configuracao = page.locator("#lnkInfraConfiguracaoSistema:visible").first.evaluate("(elemento) => elemento.href")
    page.goto(configuracao)
    esquema_original = page.locator("#selInfraCores").input_value()
    contrastes = {}

    try:
        for esquema in ESQUEMAS:
            salvar_esquema(page, configuracao, esquema)
            page.goto(inicio)
            page.wait_for_function("typeof insereCitacaoFonte === 'function'")
            page.locator(".chat-open").first.click()
            page.locator("#chat_ia .widget-content").wait_for(state="visible")
            page.evaluate(MONTAR_RESPOSTA, [FONTE_COM_TRECHO])
            abrir_fonte(page, 1, "clique")
            contrastes[esquema] = page.evaluate(CONTRASTE_DO_POPOVER)
    finally:
        salvar_esquema(page, configuracao, esquema_original)

    abaixo = {esquema: valores for esquema, valores in contrastes.items() if min(valores.values()) < 4.5}
    assert (len(contrastes), abaixo) == (len(ESQUEMAS), {}), contrastes
