"""Contrato HTTP e navegação real de anexos, sem dados da base compartilhada.

Executar no serviço pw de ops/docker-e2e, com --no-deps e
``-e SEI_E2E_ISOLADO=1`` somente após conferir o ambiente isolado.
O opt-in protege a base local contra a criação acidental das fixtures.
Não executar o wrapper que recria o banco para validar este arquivo.
"""

import base64
import os
import re
from collections.abc import Iterator
from dataclasses import dataclass
from datetime import date
from email.utils import parsedate_to_datetime
from hashlib import sha256
from pathlib import Path
from urllib.parse import parse_qs, urlencode, urljoin, urlsplit, urlunsplit
from uuid import uuid4

import pytest
from playwright.sync_api import (
    APIResponse,
    Browser,
    Error,
    FrameLocator,
    Locator,
    Page,
    expect,
)

from helpers.login import entrar_no_sei


FRASE = "Clique aqui para visualizar o conteúdo deste documento em uma nova janela."
TITULO = "Ação, café, órgão, 日本語 e 😀"
MARKDOWN = f"""# {TITULO}

- primeiro item
- [x] tarefa concluída

| Coluna | Valor |
| --- | --- |
| Unicode | ação |

```python
print("<seguro>")
```

<style>
body {{ color: rgb(12, 34, 56); }}
* {{ position: fixed !important; z-index: 2147483647 !important; }}
.infraDownloadOriginal {{ display: none !important; }}
</style>
<div id="misto"><strong>HTML misto preservado</strong></div>
"""

# O evento altera apenas o próprio documento e permite verificar a atuação do sandbox.
MARKDOWN_ATIVO = """# Teste de isolamento

<img id="indicador-ativo" src="data:image/png;base64,AA==" onerror="document.documentElement.dataset.seiSandbox='executou'">
"""

# Amostra própria: ffmpeg lavfi color=black:s=32x32:r=5:d=2, libvpx, sem áudio.
# WebM de 682 bytes; não depende de ffmpeg ou de acesso à rede no runner.
WEBM = base64.b64decode(
    "GkXfo59ChoEBQveBAULygQRC84EIQoKEd2VibUKHgQJChYECGFOAZwH/////////EU2bdKtNu4tTq4QV"
    "SalmU6yBoU27i1OrhBZUrmtTrIHLTbuMU6uEElTDZ1OsggEY7AEAAAAAAABoAAAAAAAAAAAAAAAAAAAA"
    "AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA"
    "AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAVSalmpSrXsYMPQkBNgIxMYXZmNjMuMS4xMDFXQYxM"
    "YXZmNjMuMS4xMDEWVK5ryK4BAAAAAAAAP9eBAXPFiCvKK56XR8P8nIEAIrWcg3VuZIiBAIaFVl9WUDiD"
    "gQEj44OEC+vCAOCQsIEguoEgmoECVbCEVbmBARJUw2fWc3OfY8CAZ8iZRaOHRU5DT0RFUkSHjExhdmY2"
    "My4xLjEwMXNzsWPAi2PFiCvKK56XR8P8Z8igRaOHRU5DT0RFUkSHk0xhdmM2My4xLjEwMSBsaWJ2cHgf"
    "Q7Z1QJzngQCjpIEAAIAwAgCdASogACAAAEcIhYWIhYSIAgIAB5DzycD+/6tQgKOVgQDIALEBAAEQEAAY"
    "ABhYL/QACHAAo5WBAZAAsQEAARAQABgAGFgv9AAIcACjlYECWACxAQABEBAAGAAYWC/0AAhwAKOVgQMg"
    "ALEBAAEQEAAYABhYL/QACHAAo5WBA+gAsQEAARAQABgAGFgv9AAIcAAfQ7Z14OeCBLCjlYEAAACxAQAB"
    "EBAAGAAYWC/0AAhwAKOVgQDIALEBAAEQEBRgAGFgv9AAIcAAo5WBAZAAsQEAARAQABgAGFgv9AAIcACj"
    "lYECWACxAQABEBAAGAAYWC/0AAhwAA=="
)
MIDIA_INVALIDA = b"E2E-MIDIA-SEM-CODEC\x00" + bytes(range(256)) * 2
ARQUIVOS = {
    "markdown": ("conteudo.MD", "text/markdown", MARKDOWN.encode("utf-8-sig")),
    "latin1": ("acentos.md", "text/markdown", "# Ação e órgão\n\nCafé português.".encode("latin-1")),
    "ativo": ("ativo.md", "text/markdown", MARKDOWN_ATIVO.encode("utf-8")),
    "rolagem": (
        "rolagem.md", "text/markdown",
        ("# Rolagem única\n\n" + "\n\n".join(f"Parágrafo sintético {i}." for i in range(150))).encode("utf-8"),
    ),
    "video": ("compativel.webm", "video/webm", WEBM),
    "incompativel": ("incompativel.mp4", "video/mp4", MIDIA_INVALIDA),
    "vazio": ("vazio.mp4", "video/mp4", b""),
}


def _acoes(page: Page) -> FrameLocator:
    return page.frame_locator("#ifrConteudoVisualizacao")


def _linha(page: Page) -> FrameLocator:
    return _acoes(page).frame_locator("#ifrVisualizacao")


def _previa(page: Page) -> FrameLocator:
    return _linha(page).frame_locator("#ifrArvoreHtml")


def _primeira_opcao(select: Locator) -> None:
    opcoes = select.locator('option:not([value=""]):not([value="null"]):not([value="-1"])')
    expect(opcoes).not_to_have_count(0)
    valor = opcoes.first.get_attribute("value")
    assert valor is not None
    select.select_option(valor)


def _url_assinada(base: str, valor: str | None, **parametros: str) -> str:
    assert valor, "A UI não forneceu o link necessário."
    url = urljoin(base, valor)
    query = parse_qs(urlsplit(url).query)
    assert query.get("infra_hash"), "A UI forneceu um destino sem assinatura."
    for nome, esperado in parametros.items():
        assert query.get(nome) == [esperado], f"Parâmetro inesperado: {nome}."
    return url


@dataclass
class Documento:
    nome_arvore: str
    nome_arquivo: str
    mime: str
    dados: bytes


@dataclass(repr=False)
class Links:
    apresentacao: str
    quadro: str
    conteudo: str
    original: str


class Acervo:
    """Cria e remove exclusivamente documentos do processo criado nesta fixture."""

    def __init__(self, page: Page) -> None:
        self.page = page
        self.marca = f"E2E-MIDIA-{uuid4().hex[:12]}"
        self.url = ""
        self.protocolo = ""
        self.nomes: list[str] = []
        self.documentos: dict[str, Documento] = {}

    def criar_processo(self) -> None:
        page = self.page
        entrar_no_sei(page)
        page.get_by_role("link", name="Iniciar Processo", exact=True).click()
        if page.locator("#ancExibirTiposProcedimento img[alt='Exibir todos os tipos']").count():
            page.locator("#ancExibirTiposProcedimento").click()
        tipos = page.locator("#tblTipoProcedimento tr:not(:has(.tdOpcaoSigiloso)) a.ancoraOpcao")
        expect(tipos.first).to_be_visible()
        tipos.first.click()
        expect(page.locator("#frmProcedimentoCadastro")).to_be_visible()
        assert page.locator("#hdnSinIndividual").input_value() != "S", (
            "O primeiro tipo disponível exige interessado individual; conferir a base e2e."
        )
        page.locator("#txtDescricao").fill(self.marca)
        if page.locator("#optProtocoloAutomatico").is_visible():
            page.locator("#optProtocoloAutomatico").check()
        if page.locator("#selAssuntos option").count() == 0:
            with page.expect_popup() as janela:
                page.locator("#imgPesquisarAssuntos").click()
            popup = janela.value
            popup.locator('a[onclick*="infraTransportarItem"]').first.click()
            expect(page.locator("#selAssuntos option")).not_to_have_count(0)
        page.locator('label.infraRadioLabel[for="optRestrito"]').click()
        _primeira_opcao(page.locator("#selHipoteseLegal"))
        page.locator("#btnSalvar").first.click()
        expect(page.locator("#ifrArvore")).to_be_visible(timeout=60_000)
        self.url = page.url
        assert parse_qs(urlsplit(self.url).query).get("id_procedimento")
        arvore = page.frame_locator("#ifrArvore")
        expect(arvore.get_by_text(re.compile(r"\d{5}\.\d{6}/\d{4}-\d{2}")).first).to_be_visible()
        texto = arvore.locator("body").inner_text()
        numero = re.search(r"\d{5}\.\d{6}/\d{4}-\d{2}", texto)
        assert numero, "O processo sintético não apareceu na árvore."
        self.protocolo = numero.group()

    def abrir(self, page: Page | None = None) -> None:
        pagina = page or self.page
        if pagina is self.page:
            pagina.goto(self.url)
        else:
            # Uma sessão nova deve obter suas próprias assinaturas pela pesquisa da UI.
            pagina.locator("#txtPesquisaRapida").fill(self.protocolo)
            pagina.locator("#txtPesquisaRapida").press("Enter")
        expect(pagina.locator("#ifrArvore")).to_be_visible()

    def selecionar(self, documento: Documento, page: Page | None = None) -> None:
        pagina = page or self.page
        self.abrir(pagina)
        pagina.frame_locator("#ifrArvore").get_by_text(documento.nome_arvore, exact=False).first.click(position={"x": 5, "y": 5})
        if documento.mime == "text/markdown":
            expect(_previa(pagina).locator("h1")).to_be_visible()
        else:
            expect(_previa(pagina).locator("body.infraVisualizacaoAnexo")).to_be_visible()

    def anexar(self, chave: str) -> Documento:
        if chave in self.documentos:
            return self.documentos[chave]
        nome, mime, dados = ARQUIVOS[chave]
        documento = Documento(f"{self.marca}-{chave}", nome, mime, dados)
        page = self.page
        self.abrir()
        formulario = _linha(page)
        for tentativa in range(2):
            page.frame_locator("#ifrArvore").get_by_text(self.protocolo, exact=True).first.click()
            expect(_linha(page).locator("#divArvoreInformacao")).to_be_visible()
            _acoes(page).get_by_role("img", name="Incluir Documento", exact=True).click()
            _linha(page).get_by_role("link", name="Externo", exact=True).click()
            try:
                expect(formulario.locator("#frmDocumentoCadastro")).to_be_visible(timeout=5_000)
                break
            except AssertionError:
                if tentativa == 1:
                    raise
        formulario_anterior = formulario.locator("#frmDocumentoCadastro").element_handle()
        _primeira_opcao(formulario.locator("#selSerie"))
        try:
            formulario_anterior.wait_for_element_state("hidden")
        except Error as erro:
            if "not attached" not in str(erro):
                raise
        expect(formulario.locator("#frmDocumentoCadastro")).to_be_visible()
        formulario.locator("#txtDataElaboracao").fill(date.today().strftime("%d/%m/%Y"))
        formulario.locator("#txtNumero").fill(documento.nome_arvore)
        formulario.locator("#txtNomeArvore").fill(documento.nome_arvore)
        formulario.locator('label.infraRadioLabel[for="optNato"]').click()
        formulario.locator('label.infraRadioLabel[for="optPublico"]').click()
        alertas = []

        def capturar_alerta(dialogo):
            alertas.append(dialogo.message)
            dialogo.dismiss()

        def capturar_erro(erro):
            alertas.append(f"Erro JavaScript: {erro}")

        page.on("dialog", capturar_alerta)
        page.on("pageerror", capturar_erro)
        try:
            formulario.locator("#filArquivo").set_input_files(
                {"name": nome, "mimeType": mime, "buffer": dados}
            )
            expect(formulario.locator("#tblAnexos")).to_contain_text(nome, timeout=10_000)
        except AssertionError as erro:
            estado = formulario.locator("#filArquivo").evaluate("e => ({files: e.files.length, onchange: e.getAttribute('onchange'), uploader: typeof window.objUpload, form: e.form?.id})")
            raise AssertionError(f"Falha ao anexar {nome}; alertas: {alertas}; estado: {estado}") from erro
        finally:
            page.remove_listener("dialog", capturar_alerta)
            page.remove_listener("pageerror", capturar_erro)
        # Registrar antes de salvar também permite limpar um cadastro parcialmente concluído.
        self.nomes.append(documento.nome_arvore)
        formulario.locator("#btnSalvar").first.click()
        expect(page.frame_locator("#ifrArvore").get_by_text(documento.nome_arvore).first).to_be_visible(
            timeout=60_000
        )
        self.documentos[chave] = documento
        return documento

    def links(self, documento: Documento, page: Page | None = None) -> Links:
        pagina = page or self.page
        self.selecionar(documento, pagina)
        modo = "markdown" if documento.mime == "text/markdown" else "video"
        linha = _linha(pagina)
        externo = linha.get_by_role("link", name="aqui", exact=True)
        apresentacao = _url_assinada(
            pagina.url, externo.get_attribute("href"), visualizacao=modo
        )
        quadro = _url_assinada(
            pagina.url, linha.locator("#ifrArvoreHtml").get_attribute("src"),
            visualizacao=modo, arvore="1",
        )
        if modo == "markdown":
            # O quadro da árvore já contém HTML. Só a nova janela possui wrapper e o download original.
            with pagina.expect_popup() as janela:
                externo.click()
            popup = janela.value
            try:
                expect(popup.locator("body.infraVisualizacaoAnexo.infraVisualizacaoAnexoMarkdown")).to_be_visible()
                conteudo = _url_assinada(
                    popup.url, popup.locator("iframe.infraVisualizacaoMarkdown").get_attribute("src"),
                    visualizacao="markdown", conteudo="1",
                )
                original = _url_assinada(
                    popup.url, popup.locator("a.infraDownloadOriginal").get_attribute("href"), download="1",
                )
            finally:
                popup.close()
        else:
            conteudo = _url_assinada(
                pagina.url, _previa(pagina).locator("video.infraVisualizacaoVideo").get_attribute("src"),
                visualizacao="midia",
            )
            original = _url_assinada(
                pagina.url,
                _previa(pagina).locator("#divErroVisualizacaoVideo a").get_attribute("href"),
                download="1",
            )
        assert "visualizacao" not in parse_qs(urlsplit(original).query)
        assert "arvore" not in parse_qs(urlsplit(apresentacao).query)
        return Links(apresentacao, quadro, conteudo, original)

    def limpar(self) -> None:
        if not self.url:
            return
        page = self.page
        erros = []
        def aceitar_dialogo(dialogo):
            dialogo.accept()

        page.on("dialog", aceitar_dialogo)
        for nome in reversed(self.nomes):
            try:
                self.abrir()
                item = page.frame_locator("#ifrArvore").get_by_text(nome, exact=False)
                if item.count() == 0:
                    continue
                assert nome.startswith(self.marca)
                item.first.click(position={"x": 5, "y": 5})
                _acoes(page).locator('a[onclick="excluirDocumento();"]').click()
                expect(page.frame_locator("#ifrArvore").get_by_text(nome)).to_have_count(0)
            except Exception as erro:
                erros.append(erro)
        if not erros:
            self.abrir()
            page.frame_locator("#ifrArvore").get_by_text(self.protocolo, exact=True).first.click()
            expect(_linha(page).locator("#divArvoreInformacao")).to_be_visible()
            with page.expect_response(lambda resposta: "acao=procedimento_excluir" in resposta.url) as evento:
                _acoes(page).locator('a[onclick="excluirProcesso();"]').click()
            assert evento.value.ok and "SEI - Excluir Processo" in evento.value.text()
        page.remove_listener("dialog", aceitar_dialogo)
        if erros:
            raise ExceptionGroup("Falha na limpeza dos documentos sintéticos desta fixture.", erros)


@pytest.fixture(scope="module")
def acervo(
    browser: Browser, browser_context_args: dict, base_url: str,
) -> Iterator[Acervo]:
    if os.environ.get("SEI_E2E_ISOLADO") != "1":
        pytest.fail("Fixtures de escrita exigem SEI_E2E_ISOLADO=1 no serviço pw do ambiente e2e.")
    contexto = browser.new_context(**{**browser_context_args, "base_url": base_url})
    page = contexto.new_page()
    page.set_default_timeout(30_000)
    biblioteca = Acervo(page)
    try:
        biblioteca.criar_processo()
        yield biblioteca
    finally:
        try:
            biblioteca.limpar()
        finally:
            contexto.close()


@pytest.fixture(scope="module")
def midia(acervo: Acervo) -> tuple[Documento, Links]:
    documento = acervo.anexar("incompativel")
    return documento, acervo.links(documento)


def _bytes(resposta: APIResponse, documento: Documento, status: int, inicio: int = 0, fim: int | None = None) -> None:
    fim = len(documento.dados) if fim is None else fim
    assert resposta.status == status
    assert resposta.body() == documento.dados[inicio:fim]
    cabecalhos = resposta.headers
    assert int(cabecalhos["content-length"]) == fim - inicio
    assert cabecalhos["content-type"].split(";")[0] == documento.mime
    assert cabecalhos["accept-ranges"] == "bytes"
    assert cabecalhos["content-disposition"].startswith("inline")
    assert cabecalhos.get("content-encoding", "identity") == "identity"
    assert cabecalhos.get("x-content-type-options") == "nosniff"
    assert re.search(r"private|no-store|no-cache", cabecalhos.get("cache-control", ""))
    if status == 206:
        assert cabecalhos["content-range"] == f"bytes {inicio}-{fim - 1}/{len(documento.dados)}"
    else:
        assert "content-range" not in cabecalhos


@pytest.mark.parametrize(
    ("intervalo", "status", "inicio", "fim"),
    [
        (None, 200, 0, None),
        ("bytes=0-0", 206, 0, 1),
        ("bytes=3-17", 206, 3, 18),
        ("bytes=8-", 206, 8, None),
        ("bytes=-11", 206, -11, None),
        ("bytes=-999999999999999999999999", 206, 0, None),
        ("bytes=3-999999999999999999999999", 206, 3, None),
        ("bytes=17-3", 200, 0, None),
        ("bytes=abc-def", 200, 0, None),
        ("bytes=0-1,4-5", 200, 0, None),
        ("items=0-1", 200, 0, None),
        ("bytes=", 200, 0, None),
    ],
    ids=["integral", "primeiro-byte", "fechado", "aberto", "sufixo", "sufixo-overflow",
         "fim-overflow", "invertido", "malformado", "multiplo", "outra-unidade", "vazio"],
)
def test_contrato_midia_get_intervalos(
    acervo: Acervo, midia: tuple[Documento, Links],
    intervalo: str | None, status: int, inicio: int, fim: int | None,
) -> None:
    documento, links = midia
    headers = {"Range": intervalo} if intervalo is not None else {}
    inicio = inicio if inicio >= 0 else len(documento.dados) + inicio

    resposta = acervo.page.request.get(links.conteudo, headers=headers)

    _bytes(resposta, documento, status, inicio, fim)


@pytest.mark.parametrize("intervalo", ["bytes=999999-", "bytes=-0", "bytes=999999999999999999999999-"])
def test_contrato_midia_intervalo_insatisfazivel(
    acervo: Acervo, midia: tuple[Documento, Links], intervalo: str,
) -> None:
    documento, links = midia

    resposta = acervo.page.request.get(links.conteudo, headers={"Range": intervalo})

    assert resposta.status == 416
    assert resposta.headers["content-range"] == f"bytes */{len(documento.dados)}"
    assert resposta.headers["content-length"] == "0"
    assert resposta.body() == b""


@pytest.mark.parametrize("intervalo", [None, "bytes=0-7", "bytes=999999-"])
def test_contrato_midia_head_ignora_range(
    acervo: Acervo, midia: tuple[Documento, Links], intervalo: str | None,
) -> None:
    documento, links = midia
    integral = acervo.page.request.get(links.conteudo)
    headers = {"Range": intervalo} if intervalo else {}

    resposta = acervo.page.request.head(links.conteudo, headers=headers)

    assert resposta.status == 200
    assert resposta.body() == b""
    # Apache pode remover este cabeçalho em HEAD para mitigar CVE-2024-24795.
    if "content-length" in resposta.headers:
        assert resposta.headers["content-length"] == str(len(documento.dados))
    for nome in ("content-type", "etag", "last-modified", "accept-ranges", "content-disposition"):
        assert resposta.headers[nome] == integral.headers[nome]
    assert "content-range" not in resposta.headers


@pytest.mark.parametrize(
    ("validador", "intervalo", "status"),
    [
        ("etag", "bytes=2-8", 206),
        ("data", "bytes=2-8", 206),
        ("etag", "bytes=999999-", 416),
        ("fraco", "bytes=2-8", 200),
        ("divergente", "bytes=2-8", 200),
        ("antigo", "bytes=2-8", 200),
        ("invalido", "bytes=2-8", 200),
    ],
)
def test_contrato_midia_if_range(
    acervo: Acervo, midia: tuple[Documento, Links], validador: str, intervalo: str, status: int,
) -> None:
    documento, links = midia
    integral = acervo.page.request.get(links.conteudo)
    etag = integral.headers["etag"]
    modificacao = integral.headers["last-modified"]
    assert re.fullmatch(r'"[^"]+"', etag), "ETag deve ser forte."
    assert parsedate_to_datetime(modificacao).tzinfo is not None
    valores = {
        "etag": etag, "data": modificacao, "fraco": f"W/{etag}",
        "divergente": '"outro-conteudo"', "antigo": "Sat, 01 Jan 2000 00:00:00 GMT",
        "invalido": "nao-e-uma-data",
    }

    resposta = acervo.page.request.get(
        links.conteudo, headers={"Range": intervalo, "If-Range": valores[validador]}
    )

    if status == 416:
        assert resposta.status == 416
        assert resposta.headers["content-range"] == f"bytes */{len(documento.dados)}"
        assert resposta.body() == b""
        return
    _bytes(resposta, documento, status, 2 if status == 206 else 0, 9 if status == 206 else None)
    assert resposta.headers["etag"] == etag
    assert resposta.headers["last-modified"] == modificacao


@pytest.mark.parametrize("metodo", ["POST", "PUT", "DELETE", "PATCH"])
def test_contrato_midia_metodos_recusados(
    acervo: Acervo, midia: tuple[Documento, Links], metodo: str,
) -> None:
    _, links = midia

    resposta = acervo.page.request.fetch(links.conteudo, method=metodo)

    assert resposta.status == 405
    assert {item.strip() for item in resposta.headers["allow"].split(",")} == {"GET", "HEAD"}
    assert resposta.body() == b""


@pytest.mark.parametrize("intervalo", [None, "bytes=0-0", "bytes=-1"])
def test_contrato_midia_arquivo_vazio(acervo: Acervo, intervalo: str | None) -> None:
    documento = acervo.anexar("vazio")
    links = acervo.links(documento)

    resposta = acervo.page.request.get(
        links.conteudo, headers={"Range": intervalo} if intervalo else {}
    )

    assert resposta.status == (416 if intervalo else 200)
    assert resposta.headers["content-length"] == "0"
    assert resposta.body() == b""
    if intervalo:
        assert resposta.headers["content-range"] == "bytes */0"


@pytest.mark.parametrize("chave", ["markdown", "latin1", "video", "incompativel"])
def test_contrato_midia_download_preserva_original(acervo: Acervo, chave: str) -> None:
    documento = acervo.anexar(chave)
    links = acervo.links(documento)
    markdown = documento.mime == "text/markdown"

    resposta = acervo.page.request.get(links.original if markdown else links.conteudo)

    assert resposta.status == 200
    assert resposta.headers["content-disposition"].startswith("attachment" if markdown else "inline")
    assert int(resposta.headers["content-length"]) == len(documento.dados)
    assert resposta.body() == documento.dados


@pytest.mark.parametrize("chave", ["markdown", "latin1"])
def test_contrato_midia_markdown_conteudo_utf8_com_sandbox(acervo: Acervo, chave: str) -> None:
    documento = acervo.anexar(chave)
    links = acervo.links(documento)

    resposta = acervo.page.request.get(links.conteudo)

    assert resposta.status == 200
    assert "text/html" in resposta.headers["content-type"]
    assert "utf-8" in resposta.headers["content-type"].lower()
    diretivas = [parte.strip().split() for parte in resposta.headers["content-security-policy"].split(";")]
    sandbox = next((parte for parte in diretivas if parte and parte[0].lower() == "sandbox"), None)
    assert sandbox is not None
    assert "allow-scripts" not in sandbox[1:]
    html = resposta.body().decode("utf-8", errors="strict")
    assert (TITULO if chave == "markdown" else "Ação e órgão") in html
    assert "infraVisualizacaoAnexo" not in html
    assert "infraVisualizacaoMarkdown" not in html


@pytest.mark.parametrize("destino", ["quadro", "conteudo"], ids=["arvore", "conteudo-nova-janela"])
def test_contrato_midia_range_nao_se_aplica_ao_markdown(acervo: Acervo, destino: str) -> None:
    documento = acervo.anexar("latin1")
    links = acervo.links(documento)
    url = getattr(links, destino)
    normal = acervo.page.request.get(url)

    com_range = acervo.page.request.get(url, headers={"Range": "bytes=0-15"})

    assert normal.status == com_range.status == 200
    for resposta in (normal, com_range):
        assert resposta.headers.get("content-range") is None
        assert resposta.headers["content-type"].split(";")[0] == "text/html"
    corpo = normal.body()
    assert com_range.body() == corpo
    assert len(corpo) > 16
    html = corpo.decode("utf-8", errors="strict")
    assert "Ação e órgão" in html
    assert "Café português." in html
    assert html.strip().lower().endswith("</html>")


def _sem_documento(resposta: APIResponse, documento: Documento) -> None:
    assert resposta.status < 500, "Erro de infraestrutura não comprova recusa de acesso."
    corpo = resposta.body()
    assert corpo != documento.dados
    assert b"E2E-MIDIA-SEM-CODEC" not in corpo
    assert TITULO.encode() not in corpo
    assert b"infraVisualizacaoAnexo" not in corpo
    assert b"infraVisualizacaoMarkdown" not in corpo
    assert b"data-sei-visualizacao-video" not in corpo
    assert not resposta.headers.get("content-type", "").startswith("video/")
    assert resposta.status in (301, 302, 303, 307, 308, 401, 403, 404) or re.search(
        rb"(?i)login|senha|acesso|permiss|inv[a\xe1]lid|infraExcecao|infraErro", corpo
    ), "A resposta não demonstrou uma recusa padrão do SEI."


@pytest.mark.parametrize("destino", ["apresentacao", "quadro", "conteudo", "original"])
@pytest.mark.parametrize("falha", ["sem-sessao", "expirada", "assinatura", "outra-unidade"])
@pytest.mark.parametrize("chave", ["markdown", "incompativel"])
def test_contrato_midia_acesso_revalidado(
    acervo: Acervo, browser: Browser, browser_context_args: dict, base_url: str,
    destino: str, falha: str, chave: str,
) -> None:
    documento = acervo.anexar(chave)
    # Nunca adulterar hash, cookies ou unidade na sessão usada para preparar/limpar dados.
    with browser.new_context(**{**browser_context_args, "base_url": base_url}) as contexto:
        page = contexto.new_page()
        entrar_no_sei(page)
        links = acervo.links(documento, page)
        url = getattr(links, destino)
        if falha == "sem-sessao":
            contexto.clear_cookies()
        elif falha == "expirada":
            cookies = contexto.cookies()
            sessao = [cookie for cookie in cookies if cookie["name"].upper() == "PHPSESSID"]
            assert sessao, "O cenário exige identificar o cookie real da sessão PHP."
            contexto.clear_cookies()
            for cookie in sessao:
                contexto.add_cookies([{
                    "name": cookie["name"], "value": uuid4().hex,
                    "domain": cookie["domain"], "path": cookie["path"],
                }])
        elif falha == "assinatura":
            partes = urlsplit(url)
            query = parse_qs(partes.query)
            hash_atual = query["infra_hash"][0]
            query["infra_hash"] = [("0" if hash_atual[0] != "0" else "1") + hash_atual[1:]]
            url = urlunsplit(partes._replace(query=urlencode(query, doseq=True)))
        else:
            unidades = page.locator("#selInfraUnidades")
            atual = unidades.input_value()
            alternativas = unidades.locator(f'option:not([value="{atual}"]):not([value="null"])')
            if alternativas.count() == 0:
                pytest.skip("Base e2e sem segunda unidade do usuário; recusa por acesso pendente.")
            unidades.select_option(alternativas.first.get_attribute("value"))
            expect(page.locator("#divControleProcessosConteudo")).to_be_visible()

        headers = {"Range": "bytes=0-31"} if parse_qs(urlsplit(url).query).get("visualizacao") == ["midia"] else {}

        resposta = contexto.request.get(url, headers=headers, max_redirects=0)

        _sem_documento(resposta, documento)


@pytest.fixture
def apresentacao(acervo: Acervo, request: pytest.FixtureRequest) -> Iterator[tuple[Documento, Page | FrameLocator]]:
    chave, contexto = request.param
    documento = acervo.anexar(chave)
    links = acervo.links(documento)
    painel = _linha(acervo.page)
    expect(painel.locator("#divArvoreInformacao")).to_contain_text(FRASE)
    # Na árvore fica só a frase padrão do core; o download original está na nova janela.
    expect(painel.get_by_role("link", name=re.compile(r"^Baixar arquivo original"))).to_have_count(0)
    expect(painel.locator('a[href*="download=1"]')).to_have_count(0)
    abrir = painel.get_by_role("link", name="aqui", exact=True)
    expect(abrir).to_have_attribute("target", "_blank")
    if contexto == "janela":
        esperada = _url_assinada(acervo.page.url, abrir.get_attribute("href"))
        with acervo.page.expect_popup() as janela:
            abrir.click()
        popup = janela.value
        try:
            expect(popup.locator("body.infraVisualizacaoAnexo")).to_be_visible()
            yield documento, popup
        finally:
            try:
                expect(popup).to_have_url(esperada)
            finally:
                popup.close()
        return
    try:
        yield documento, _previa(acervo.page)
    finally:
        assert _previa(acervo.page).locator("body").evaluate("() => location.href") == links.quadro


def _download_visivel(escopo: Page | FrameLocator, seletor: str | None = None) -> Locator:
    link = escopo.get_by_role("link", name=re.compile(r"^Baixar arquivo original \(.+\)$"))
    expect(link).to_have_count(1)
    expect(link).to_be_visible()
    expect(link).to_have_text(re.compile(r"^Baixar arquivo original \(.+\)$"))
    if seletor is not None:
        assert link.evaluate(
            "(a, seletor) => Boolean(a.compareDocumentPosition(document.querySelector(seletor))"
            " & Node.DOCUMENT_POSITION_FOLLOWING)", seletor
        ), "O download deve aparecer antes do conteúdo não confiável."
    caixa = link.bounding_box()
    assert caixa and caixa["width"] > 0 and caixa["height"] > 0
    assert link.evaluate("(a) => getComputedStyle(a).pointerEvents") != "none"
    return link


def _baixar_original(
    acervo: Acervo, escopo: Page | FrameLocator, documento: Documento, link: Locator,
) -> None:
    pagina = escopo if isinstance(escopo, Page) else acervo.page
    with pagina.expect_download() as evento:
        link.click()
    download = evento.value
    assert download.failure() is None
    assert download.suggested_filename == documento.nome_arquivo
    destino = Path("test-results") / f"{uuid4().hex}-{documento.nome_arquivo}"
    destino.parent.mkdir(exist_ok=True)
    try:
        download.save_as(destino)
        assert destino.read_bytes() == documento.dados
    finally:
        destino.unlink(missing_ok=True)
        download.delete()


def _conteudo_markdown(
    acervo: Acervo, escopo: Page | FrameLocator,
) -> tuple[FrameLocator, Page | FrameLocator]:
    if isinstance(escopo, Page):
        expect(escopo.locator("body.infraVisualizacaoAnexo.infraVisualizacaoAnexoMarkdown")).to_be_visible()
        expect(escopo.locator("a.infraDownloadOriginal")).to_have_count(1)
        expect(escopo.locator('a[href*="download=1"]')).to_have_count(1)
        quadro = escopo.locator("iframe.infraVisualizacaoMarkdown")
        expect(quadro).to_have_count(1)
        expect(quadro).to_be_visible()
        assert quadro.get_attribute("sandbox") is None
        url = _url_assinada(
            escopo.url, quadro.get_attribute("src"), visualizacao="markdown", conteudo="1"
        )
        conteudo = escopo.frame_locator("iframe.infraVisualizacaoMarkdown")
        expect(conteudo.locator("body")).to_be_visible()
        assert conteudo.locator("body").evaluate("() => location.href") == url
        return conteudo, escopo
    linha = _linha(acervo.page)
    url = _url_assinada(
        acervo.page.url, linha.locator("#ifrArvoreHtml").get_attribute("src"),
        visualizacao="markdown", arvore="1",
    )
    expect(escopo.locator("body.infraVisualizacaoAnexo")).to_have_count(0)
    expect(escopo.locator("iframe.infraVisualizacaoMarkdown")).to_have_count(0)
    assert escopo.locator("body").evaluate("() => location.href") == url
    return escopo, linha


def _sem_rolagem_externa(escopo: Page | FrameLocator) -> None:
    barras = escopo.locator("html").evaluate("""() => {
        const raiz = document.scrollingElement;
        return [...new Set([raiz, ...document.querySelectorAll("*")])]
            .filter(e => e && (e === raiz || ["auto", "scroll"].includes(getComputedStyle(e).overflowY)))
            .filter(e => e.scrollHeight > e.clientHeight + 1)
            .map(e => e.id || e.tagName);
    }""")
    assert barras == [], f"Rolagem vertical extra fora do conteúdo Markdown: {barras}"


def _original_video(acervo: Acervo, video: Locator, documento: Documento) -> None:
    url = _url_assinada(acervo.page.url, video.get_attribute("src"), visualizacao="midia")
    resposta = acervo.page.request.get(url)
    assert resposta.status == 200
    assert len(resposta.body()) == len(documento.dados)
    assert sha256(resposta.body()).digest() == sha256(documento.dados).digest()


def _controles_video(video: Locator) -> None:
    expect(video).to_have_attribute("controls", "")
    expect(video).to_have_js_property("controls", True)
    assert video.evaluate("(v) => !v.controlsList.contains('nodownload')")


@pytest.mark.parametrize(
    "apresentacao",
    [(chave, contexto) for chave in ("markdown", "latin1") for contexto in ("arvore", "janela")],
    indirect=True,
    ids=["unicode-arvore", "unicode-janela", "latin1-arvore", "latin1-janela"],
)
def test_markdown_renderizado_isolado_e_original_disponivel(
    acervo: Acervo, apresentacao: tuple[Documento, Page | FrameLocator],
) -> None:
    documento, escopo = apresentacao
    conteudo, origem_download = _conteudo_markdown(acervo, escopo)

    expect(conteudo.locator("h1")).to_have_text(TITULO if documento.nome_arquivo == "conteudo.MD" else "Ação e órgão")
    if documento.nome_arquivo == "conteudo.MD":
        expect(conteudo.locator("table")).to_contain_text("Unicode")
        expect(conteudo.locator("body")).to_contain_text("☑ tarefa concluída")
        expect(conteudo.locator('input[type="checkbox"]')).to_have_count(0)
        expect(conteudo.locator("pre code")).to_contain_text('print("<seguro>")')
        expect(conteudo.locator("#misto strong")).to_have_text("HTML misto preservado")
        expect(conteudo.locator("body")).to_have_css("color", "rgb(12, 34, 56)")
    else:
        expect(conteudo.locator("p")).to_contain_text("Café português.")
    if isinstance(escopo, Page):
        link = _download_visivel(origem_download, "iframe.infraVisualizacaoMarkdown")
        _baixar_original(acervo, escopo, documento, link)


@pytest.mark.skipif(os.environ.get("SEI_E2E_XSS_NIVEL") != "N", reason="Exige servidor e2e isolado com XSS=N.")
@pytest.mark.parametrize(
    "apresentacao", [("ativo", "arvore"), ("ativo", "janela")],
    indirect=True, ids=["arvore", "janela"],
)
def test_markdown_sandbox_bloqueia_evento_ativo(
    acervo: Acervo, apresentacao: tuple[Documento, Page | FrameLocator],
) -> None:
    _, escopo = apresentacao
    conteudo, _ = _conteudo_markdown(acervo, escopo)
    imagem = conteudo.locator("#indicador-ativo")

    expect(imagem).to_have_attribute("onerror", re.compile("seiSandbox"))
    expect(imagem).to_have_js_property("complete", True)
    expect(imagem).to_have_js_property("naturalWidth", 0)

    expect(conteudo.locator("html")).not_to_have_attribute("data-sei-sandbox", "executou")
    assert acervo.page.evaluate("() => document.documentElement.dataset.seiSandbox") is None


@pytest.mark.skipif(os.environ.get("SEI_E2E_XSS_NIVEL") != "N", reason="Exige servidor e2e isolado com XSS=N.")
def test_markdown_evento_executa_sem_sandbox_no_controle(acervo: Acervo) -> None:
    documento = acervo.anexar("ativo")
    links = acervo.links(documento)
    pagina = acervo.page.context.new_page()

    def remover_sandbox(route):
        resposta = route.fetch()
        cabecalhos = {k: v for k, v in resposta.headers.items() if k.lower() != "content-security-policy"}
        route.fulfill(response=resposta, headers=cabecalhos)

    try:
        pagina.route(links.quadro, remover_sandbox)
        pagina.goto(links.quadro)
        expect(pagina.locator("#indicador-ativo")).to_have_js_property("complete", True)
        expect(pagina.locator("html")).to_have_attribute("data-sei-sandbox", "executou")
    finally:
        pagina.close()


@pytest.mark.parametrize(
    "apresentacao", [("rolagem", "arvore"), ("rolagem", "janela")],
    indirect=True, ids=["arvore", "janela"],
)
def test_markdown_longo_tem_apenas_rolagem_do_conteudo(
    acervo: Acervo, apresentacao: tuple[Documento, Page | FrameLocator],
) -> None:
    _, escopo = apresentacao
    conteudo, _ = _conteudo_markdown(acervo, escopo)

    expect(conteudo.locator("p").last).to_have_text("Parágrafo sintético 149.")

    assert conteudo.locator("html").evaluate(
        "() => document.scrollingElement.scrollHeight > document.scrollingElement.clientHeight"
    )
    if isinstance(escopo, Page):
        _sem_rolagem_externa(escopo)
    else:
        _sem_rolagem_externa(_acoes(acervo.page))
        _sem_rolagem_externa(_linha(acervo.page))


@pytest.mark.parametrize(
    "apresentacao", [("video", "arvore"), ("video", "janela")],
    indirect=True, ids=["arvore", "janela"],
)
def test_video_reproduz_pausa_e_busca_com_download_nativo(
    acervo: Acervo, apresentacao: tuple[Documento, Page | FrameLocator],
) -> None:
    documento, escopo = apresentacao
    video = escopo.locator("video.infraVisualizacaoVideo[data-sei-visualizacao-video]")
    expect(video).to_be_visible()
    _controles_video(video)
    expect(video).to_have_attribute("playsinline", "")
    expect(video).to_have_attribute("preload", "metadata")
    expect(video).not_to_have_attribute("autoplay", "")
    expect(escopo.locator("p#divErroVisualizacaoVideo[hidden]")).to_have_count(1)
    expect(escopo.locator("#divErroVisualizacaoVideo a")).to_have_count(1)
    expect(escopo.locator("a")).to_have_count(1)
    expect(escopo.locator("a:visible")).to_have_count(0)
    expect(video).to_have_js_property("paused", True)
    tempo = video.evaluate("""(v) => new Promise((resolve, reject) => {
        const timer = setTimeout(() => reject(new Error("Vídeo não avançou.")), 15000);
        v.addEventListener("timeupdate", () => {
            clearTimeout(timer);
            resolve(v.currentTime);
        }, {once: true});
        v.play().catch(reject);
    })""")

    assert tempo > 0
    expect(video).to_have_js_property("paused", False)
    video.evaluate("(v) => v.pause()")
    expect(video).to_have_js_property("paused", True)
    assert video.evaluate("(v) => Number.isFinite(v.duration) && v.duration > 0")
    video.evaluate("(v) => { v.currentTime = 0.6; }")
    expect(video).to_have_js_property("seeking", False)
    assert abs(video.evaluate("(v) => v.currentTime") - 0.6) < 0.15
    expect(escopo.locator("#divErroVisualizacaoVideo")).to_be_hidden()
    expect(escopo.locator("a:visible")).to_have_count(0)
    _controles_video(video)
    _original_video(acervo, video, documento)


@pytest.mark.parametrize(
    "apresentacao", [("incompativel", "arvore"), ("incompativel", "janela")],
    indirect=True, ids=["arvore", "janela"],
)
def test_video_incompativel_exibe_erro_sem_perder_download(
    acervo: Acervo, apresentacao: tuple[Documento, Page | FrameLocator],
) -> None:
    documento, escopo = apresentacao
    video = escopo.locator("video.infraVisualizacaoVideo[data-sei-visualizacao-video]")
    expect(video).to_be_visible()
    _controles_video(video)
    expect(escopo.locator("a")).to_have_count(1)
    expect(escopo.locator("#divErroVisualizacaoVideo a")).to_have_count(1)

    # O arquivo possui bytes reais, mas nenhum contêiner/codec válido. Sem evento simulado.
    video.evaluate("(v) => { v.load(); v.play().catch(() => {}); }")

    expect(escopo.locator("p#divErroVisualizacaoVideo")).to_be_visible()
    expect(escopo.locator("#divErroVisualizacaoVideo")).not_to_have_attribute("hidden", "")
    assert video.evaluate("(v) => v.error !== null")
    _controles_video(video)
    _original_video(acervo, video, documento)
    link = _download_visivel(escopo)
    _baixar_original(acervo, escopo, documento, link)
