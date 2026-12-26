"""Exercita a gravação no Assistente sem acessar o servidor de transcrição."""

import re
from urllib.parse import parse_qsl, unquote, urlencode, urlsplit, urlunsplit
from xml.etree import ElementTree

import pytest
from playwright.sync_api import BrowserType, Page, expect

from helpers.login import entrar_no_sei


ACAO_DITADO = "md_ia_assistente_transcrever_ditado_ajax"
ROTA_DITADO = f"**/controlador_ajax.php?acao_ajax={ACAO_DITADO}*"


@pytest.fixture(scope="module")
def navegador_ditado(browser_type: BrowserType, browser_type_launch_args: dict):
    argumentos = browser_type_launch_args.get("args", [])
    navegador = browser_type.launch(
        **{
            **browser_type_launch_args,
            "args": [*argumentos, "--use-fake-device-for-media-stream", "--use-fake-ui-for-media-stream"],
        }
    )
    try:
        yield navegador
    finally:
        navegador.close()


@pytest.fixture
def pagina_ditado(navegador_ditado, base_url: str):
    contexto = navegador_ditado.new_context(base_url=base_url)
    try:
        pagina = contexto.new_page()
        entrar_no_sei(pagina)
        pagina.route(
            "**/controlador_ajax.php?acao_ajax=md_ia_assistente_consulta_disponibilidade_ajax*",
            lambda rota: rota.fulfill(json={"retornoApi": {"status": "OK"}, "janelaContexto": 1000}),
        )
        expect(pagina.locator("#chat_ia")).to_have_css("display", "block")
        pagina.evaluate("abrirChat()")
        yield pagina
    finally:
        contexto.close()


def verificar_aviso_fora_da_caixa(pagina: Page, seletor: str) -> None:
    aviso = pagina.locator(seletor)
    expect(aviso).to_be_visible()
    retangulo_aviso = aviso.bounding_box()
    retangulo_caixa = pagina.locator("#lugarInteracaoUsuario").bounding_box()
    assert retangulo_aviso is not None and retangulo_caixa is not None
    assert retangulo_aviso["y"] >= retangulo_caixa["y"] + retangulo_caixa["height"]
    assert aviso.evaluate("(elemento) => !document.querySelector('#mensagem').contains(elemento)")


def test_aviso_ditado_usa_apenas_area_de_validacao(pagina_ditado: Page) -> None:
    pagina = pagina_ditado
    pagina.wait_for_timeout(700)
    validacao = pagina.locator("#validacaoMensagem")
    validacao.evaluate("(elemento) => { elemento.textContent = 'Outra validação.'; }")
    pagina.evaluate("() => atualizarDitadoIa('gravando', 'Gravando. Clique em parar para transcrever.')")

    expect(validacao).to_have_text("Gravando. Clique em parar para transcrever.")
    expect(validacao).to_have_attribute("role", "status")
    assert validacao.evaluate("(elemento) => elemento.childElementCount") == 0
    verificar_aviso_fora_da_caixa(pagina, "#validacaoMensagem")


def test_envio_vazio_substitui_aviso_do_ditado_pela_validacao(pagina_ditado: Page) -> None:
    pagina = pagina_ditado
    pagina.evaluate("() => atualizarDitadoIa('', 'Transcrição inserida. Revise o texto antes de enviar.')")

    pagina.evaluate("enviarMensagem()")

    expect(pagina.locator("#validacaoMensagem")).to_have_text("Informe uma mensagem para enviar.")


def test_expandir_mantem_caixa_proxima_ao_rodape(pagina_ditado: Page) -> None:
    pagina = pagina_ditado
    pagina.set_viewport_size({"width": 1341, "height": 897})
    pagina.locator("#mensagem").fill("Rascunho preservado.")
    pagina.evaluate("reduzirAssistente()")
    pagina.wait_for_timeout(700)

    altura_inicial = pagina.evaluate("""() => {
        expandirAssistente();
        return document.getElementById('conversa').clientHeight;
    }""")
    pagina.wait_for_timeout(700)

    rodape = pagina.locator("#rodapeChat").bounding_box()
    janela = pagina.locator("#chat_ia .widget-content").bounding_box()
    assert rodape is not None and janela is not None
    assert pagina.locator("#conversa").evaluate("(elemento) => elemento.clientHeight") == altura_inicial
    assert 0 <= janela["y"] + janela["height"] - rodape["y"] - rodape["height"] <= 15
    expect(pagina.locator("#mensagem")).to_have_text("Rascunho preservado.")


@pytest.mark.parametrize(
    ("status", "resposta", "texto_esperado", "aviso"),
    [
        pytest.param(200, {"texto": "Segunda frase."}, "Primeira frase. Segunda frase.", "Transcrição inserida", id="sucesso"),
        pytest.param(200, {"texto": ""}, "Primeira frase.", "Não foi possível identificar fala", id="sem-fala"),
        pytest.param(503, {}, "Primeira frase.", "Não foi possível transcrever", id="falha-do-servico"),
    ],
)
def test_ditado_atualiza_apenas_o_rascunho(
    pagina_ditado: Page, status: int, resposta: dict, texto_esperado: str, aviso: str
) -> None:
    pagina = pagina_ditado
    def rota_transcricao(rota):
        rota.fulfill(status=status, json=resposta)

    pagina.route(ROTA_DITADO, rota_transcricao)
    envio = re.compile(r"acao_ajax=md_ia_assistente_envia_mensagem_ajax(?:&|$)")
    requisicoes_chat = []

    def registrar_requisicao(requisicao):
        if envio.search(requisicao.url):
            requisicoes_chat.append(requisicao)

    pagina.on("request", registrar_requisicao)
    try:
        editor = pagina.locator("#mensagem")
        editor.fill("Primeira frase.")
        expect(pagina.locator(".esforco-menu ~ #botaoDitadoIa + #botaoEnviarMensagem")).to_be_visible()
        pagina.get_by_role("button", name="Ditar mensagem").click()
        expect(pagina.locator("#nivelDitadoIa")).to_be_visible()
        assert pagina.locator("#nivelDitadoIa").evaluate(
            "(elemento) => document.querySelector('#lugarInteracaoUsuario').contains(elemento)"
        )
        verificar_aviso_fora_da_caixa(pagina, "#validacaoMensagem")
        pagina.wait_for_function("parseFloat(document.querySelector('#nivelDitadoIa span').style.width) > 0")

        with pagina.expect_request(lambda requisicao: f"acao_ajax={ACAO_DITADO}" in requisicao.url) as gravacao:
            pagina.get_by_role("button", name="Parar e transcrever").click()

        expect(pagina.locator("#validacaoMensagem")).to_contain_text(aviso)
        verificar_aviso_fora_da_caixa(pagina, "#validacaoMensagem")
        expect(editor).to_have_text(texto_esperado)
        expect(pagina.locator("#nivelDitadoIa")).to_be_hidden()
        assert gravacao.value.method == "POST"
        assert "multipart/form-data" in gravacao.value.headers["content-type"]
        assert b'name="arquivo"; filename="ditado.' in gravacao.value.post_data_buffer
        assert requisicoes_chat == []
    finally:
        pagina.remove_listener("request", registrar_requisicao)
        pagina.unroute(ROTA_DITADO, rota_transcricao)


def test_acao_rejeita_gravacao_ausente_e_link_sem_assinatura(pagina_ditado: Page) -> None:
    pagina = pagina_ditado

    def rota_transcricao(rota):
        rota.fulfill(json={"texto": ""})

    pagina.route(ROTA_DITADO, rota_transcricao)
    try:
        pagina.get_by_role("button", name="Ditar mensagem").click()
        expect(pagina.locator("#nivelDitadoIa")).to_be_visible()
        pagina.wait_for_function("parseFloat(document.querySelector('#nivelDitadoIa span').style.width) > 0")
        with pagina.expect_request(lambda requisicao: f"acao_ajax={ACAO_DITADO}" in requisicao.url) as gravacao:
            pagina.get_by_role("button", name="Parar e transcrever").click()
        expect(pagina.locator("#validacaoMensagem")).to_contain_text("Não foi possível identificar fala")
        url_assinada = gravacao.value.url
        url = urlsplit(url_assinada)
        parametros = [(chave, valor) for chave, valor in parse_qsl(url.query) if chave != "infra_hash"]
        url_sem_assinatura = urlunsplit(url._replace(query=urlencode(parametros)))

        com_assinatura = pagina.request.post(url_assinada)
        sem_assinatura = pagina.request.post(url_sem_assinatura, max_redirects=0)

        erro_gravacao = ElementTree.fromstring(com_assinatura.body()).find("erro")
        assert erro_gravacao is not None and "5 MiB" in erro_gravacao.attrib["descricao"]
        assert sem_assinatura.status == 302
        assert "Link sem assinatura" in unquote(sem_assinatura.headers["location"])
    finally:
        pagina.unroute(ROTA_DITADO, rota_transcricao)


def test_tooltip_do_ditado_segue_o_padrao_e_acompanha_a_gravacao(pagina_ditado: Page) -> None:
    pagina = pagina_ditado
    ditado = pagina.locator("#botaoDitadoIa")
    tooltip = pagina.locator(".tippy-box[data-state='visible']")
    pagina.wait_for_timeout(700)
    pagina.locator("#botaoEnviarMensagem").hover()
    expect(tooltip).to_have_text("Enviar Mensagem")
    fundo_padrao = tooltip.evaluate("(elemento) => getComputedStyle(elemento).backgroundColor")

    ditado.hover()

    expect(tooltip).to_have_text("Ditar Mensagem")
    expect(tooltip).to_have_css("background-color", fundo_padrao)
    assert ditado.get_attribute("title") is None
    for estado, rotulo in (("gravando", "Parar e transcrever"), ("", "Ditar Mensagem")):
        pagina.evaluate("(estado) => atualizarDitadoIa(estado, '')", estado)
        expect(tooltip).to_have_text(rotulo)
        expect(ditado).to_have_attribute("aria-label", rotulo)
        assert ditado.get_attribute("title") is None


def test_botao_de_ditado_segue_estilo_das_acoes_do_assistente(pagina_ditado: Page) -> None:
    pagina = pagina_ditado
    ditado = pagina.locator("#botaoDitadoIa")
    pagina.mouse.move(0, 0)
    cores_iniciais = pagina.evaluate("""() => {
        const ditado = getComputedStyle(document.getElementById('botaoDitadoIa'));
        const anexar = getComputedStyle(document.getElementById('botaoAnexarArquivo'));
        return [ditado.color, anexar.color];
    }""")
    assert cores_iniciais[0] == cores_iniciais[1]

    ditado.click()

    expect(ditado).to_have_attribute("aria-label", "Parar e transcrever")
    pagina.mouse.move(0, 0)
    pagina.wait_for_function("""() => {
        const ditado = getComputedStyle(document.getElementById('botaoDitadoIa'));
        const memoria = getComputedStyle(document.getElementById('botaoMemoriaTopico'));
        return ditado.color === memoria.color && ditado.backgroundColor === memoria.backgroundColor;
    }""")
    expect(ditado).to_have_css("border-top-width", "0px")
    expect(ditado).to_have_css("box-shadow", "none")
    expect(ditado).to_have_css("outline-style", "none")

    esquemas = (
        "azul_celeste", "azul_claro", "cereja", "cinza_escuro", "preto",
        "roxo", "verde_floresta", "verde_mar", "vermelho",
    )
    for esquema in esquemas:
        pagina.evaluate("""async esquema => {
            const links = [...document.querySelectorAll('link[href*="/esquemas/"]')];
            if (!links.length) throw new Error('Folha de esquema não encontrada');
            await Promise.all(links.map(link => new Promise((resolve, reject) => {
                const url = link.href.replace(/(\\/esquemas\\/)[^/]+\\//, '$1' + esquema + '/');
                if (url === link.href) return resolve();
                link.onload = resolve;
                link.onerror = reject;
                link.href = url;
            })));
        }""", esquema)
        pagina.wait_for_timeout(800)
        pagina.locator("#mensagem").click()
        caixa = ditado.bounding_box()
        assert caixa is not None
        pagina.mouse.move(caixa["x"] + caixa["width"] / 2, caixa["y"] + caixa["height"] / 2)
        pagina.mouse.down()
        expect(ditado).to_have_css("border-top-width", "0px")
        expect(ditado).to_have_css("outline-style", "none")
        expect(ditado).to_have_css("box-shadow", "none")
        pagina.mouse.move(0, 0)
        pagina.mouse.up()

        pagina.keyboard.press("Tab")
        ditado.focus()
        expect(ditado).to_have_css("outline-style", "solid")
        contraste = ditado.evaluate("""elemento => {
            function rgb(cor) {
                const valores = cor.match(/[\\d.]+/g).map(Number);
                if (valores.length > 3 && valores[3] !== 1) throw new Error('Cor transparente');
                return valores;
            }
            function luminancia(cor) {
                const c = rgb(cor).slice(0, 3).map(v => {
                    v /= 255;
                    return v <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4;
                });
                return c[0] * 0.2126 + c[1] * 0.7152 + c[2] * 0.0722;
            }
            function razao(a, b) {
                const x = luminancia(a), y = luminancia(b);
                return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05);
            }
            const estilo = getComputedStyle(elemento);
            const status = document.getElementById('validacaoMensagem');
            let fundoStatus = status.parentElement;
            while (fundoStatus && getComputedStyle(fundoStatus).backgroundColor === 'rgba(0, 0, 0, 0)') {
                fundoStatus = fundoStatus.parentElement;
            }
            if (!fundoStatus) throw new Error('Fundo do aviso não encontrado');
            let fundo = elemento.parentElement;
            while (fundo && getComputedStyle(fundo).backgroundColor === 'rgba(0, 0, 0, 0)') {
                fundo = fundo.parentElement;
            }
            if (!fundo) throw new Error('Fundo não encontrado');
            return {
                icone: razao(estilo.color, estilo.backgroundColor),
                foco: razao(estilo.outlineColor, getComputedStyle(fundo).backgroundColor),
                aviso: razao(getComputedStyle(status).color, getComputedStyle(fundoStatus).backgroundColor),
                cor_aviso: getComputedStyle(status).color,
                fundo_aviso: getComputedStyle(fundoStatus).backgroundColor
            };
        }""")
        print(esquema, contraste)
        assert contraste["icone"] >= 3, (esquema, contraste)
        assert contraste["foco"] >= 3, (esquema, contraste)
        assert contraste["aviso"] >= 4.5, (esquema, contraste)


@pytest.mark.parametrize("modo", ["reduzido", "expandido", "movel"])
def test_avisos_ditado_ficam_fora_da_caixa_sem_sobreposicao(pagina_ditado: Page, modo: str) -> None:
    pagina = pagina_ditado
    if modo == "movel":
        pagina.set_viewport_size({"width": 390, "height": 844})
    if modo != "reduzido":
        pagina.evaluate("expandirAssistente()")
    pagina.wait_for_timeout(600)
    pagina.locator("#mensagem").fill("Rascunho preservado.")
    validacao = pagina.locator("#validacaoMensagem")
    validacao.evaluate("(elemento) => { elemento.textContent = 'Outra validação.'; }")
    mensagens = [
        ("gravando", "Gravando. Clique em parar para transcrever."),
        ("transcrevendo", "Transcrevendo áudio..."),
        ("", "Transcrição inserida. Revise o texto antes de enviar."),
        ("", "O microfone requer uma conexão segura e um navegador compatível."),
        ("", "O navegador não oferece um formato de gravação compatível."),
        ("", "A gravação ultrapassou 5 MiB. Faça um ditado mais curto."),
        ("", "A gravação falhou. Verifique o microfone e tente novamente."),
        ("", "A gravação foi interrompida. Verifique o microfone e tente novamente."),
        ("", "Não foi possível iniciar o microfone. Verifique o dispositivo e tente novamente."),
        ("", "Não foi possível gravar áudio. Tente novamente."),
        ("", "Não foi possível identificar fala na gravação."),
        ("", "Não foi possível transcrever o áudio. Tente novamente."),
    ]
    for estado, mensagem in mensagens:
        pagina.evaluate("([estado, mensagem]) => atualizarDitadoIa(estado, mensagem)", [estado, mensagem])
        expect(validacao).to_have_text(mensagem)
        verificar_aviso_fora_da_caixa(pagina, "#validacaoMensagem")
        caixa_validacao = validacao.bounding_box()
        rodape = pagina.locator("#rodapeChat").bounding_box()
        janela = pagina.locator("#chat_ia .widget-content").bounding_box()
        assert caixa_validacao is not None and rodape is not None and janela is not None
        assert caixa_validacao["y"] + caixa_validacao["height"] <= rodape["y"]
        assert rodape["y"] + rodape["height"] <= janela["y"] + janela["height"]
        expect(pagina.locator("#mensagem")).to_have_text("Rascunho preservado.")


def test_recusa_do_microfone_usa_validacao_e_preserva_rascunho(pagina_ditado: Page) -> None:
    pagina = pagina_ditado
    editor = pagina.locator("#mensagem")
    editor.fill("Rascunho preservado.")
    pagina.evaluate("""() => {
        window.obterMicrofoneOriginal = navigator.mediaDevices.getUserMedia.bind(navigator.mediaDevices);
        navigator.mediaDevices.getUserMedia = () => new Promise((resolve, reject) => {
            window.recusarMicrofone = reject;
        });
    }""")

    pagina.get_by_role("button", name="Ditar mensagem").click()

    expect(pagina.locator("#validacaoMensagem")).to_have_text("Aguardando acesso ao microfone.")
    verificar_aviso_fora_da_caixa(pagina, "#validacaoMensagem")
    pagina.evaluate("() => { window.recusarMicrofone(new DOMException('Negado', 'NotAllowedError')); }")
    expect(pagina.locator("#validacaoMensagem")).to_have_text("Permita o acesso ao microfone para ditar.")
    verificar_aviso_fora_da_caixa(pagina, "#validacaoMensagem")
    expect(editor).to_have_text("Rascunho preservado.")

    pagina.evaluate("() => { navigator.mediaDevices.getUserMedia = window.obterMicrofoneOriginal; }")
    pagina.get_by_role("button", name="Ditar mensagem").click()
    expect(pagina.locator("#nivelDitadoIa")).to_be_visible()
    expect(pagina.locator("#validacaoMensagem")).to_contain_text("Gravando.")
    expect(editor).to_have_text("Rascunho preservado.")


@pytest.mark.parametrize("validacao", ["existente", "alterada", "nenhuma"])
def test_cancelar_espera_preserva_outra_validacao(pagina_ditado: Page, validacao: str) -> None:
    pagina = pagina_ditado
    mensagem_validacao = pagina.locator("#validacaoMensagem")
    pagina.evaluate("() => { navigator.mediaDevices.getUserMedia = () => new Promise(() => {}); }")
    if validacao == "existente":
        mensagem_validacao.evaluate("(elemento) => { elemento.textContent = 'Outra validação.'; }")

    pagina.get_by_role("button", name="Ditar mensagem").click()
    expect(mensagem_validacao).to_have_text("Aguardando acesso ao microfone.")
    if validacao == "alterada":
        mensagem_validacao.evaluate("(elemento) => { elemento.textContent = 'Outra validação.'; }")
    pagina.evaluate("fecharChat()")

    expect(mensagem_validacao).to_have_text("Outra validação." if validacao == "alterada" else "")
