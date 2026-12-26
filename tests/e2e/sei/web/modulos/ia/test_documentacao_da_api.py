"""Documentação da API do web service do SEI IA restrita pelo parâmetro MODULO_IA_AUTORIZAR_SWAGGER (Parecer BBSIA A3b).

A especificação OpenAPI saiu de swagger.json, publicado pela pasta do módulo, e passou para swagger.json.php, que não
devolve conteúdo quando aberto direto. A tela (servico=md_ia_documentacao) e a especificação
(servico=md_ia_documentacao_json) só são entregues com o parâmetro igual a "1"; ausente ou com outro valor, o SEI
responde "Serviço inválido.", como para um serviço inexistente.
Exigem o usuário de teste com perfil Administrador, para gravar o parâmetro em Infra > Parâmetros.
"""
import pytest
from playwright.sync_api import Browser, Page, expect

from helpers.infra import excluir_parametro, gravar_parametro, ler_parametro
from helpers.login import entrar_no_sei

PARAMETRO = "MODULO_IA_AUTORIZAR_SWAGGER"
PASTA = "/sei/modulos/ia/ws/swagger-ui"
TELA = "/sei/controlador_ws.php?servico=md_ia_documentacao"
ESPECIFICACAO = "/sei/controlador_ws.php?servico=md_ia_documentacao_json"


@pytest.fixture(scope="module")
def administrador(browser: Browser, base_url: str):
    contexto = browser.new_context(base_url=base_url)
    pagina = contexto.new_page()
    pagina.on("dialog", lambda dialogo: dialogo.accept())
    entrar_no_sei(pagina)
    url_inicial = pagina.url
    valor_original = ler_parametro(pagina, PARAMETRO)
    yield pagina, url_inicial
    pagina.goto(url_inicial)
    if valor_original is None:
        excluir_parametro(pagina, PARAMETRO)
    else:
        gravar_parametro(pagina, PARAMETRO, valor_original)
    contexto.close()


def definir_parametro(pagina: Page, url_inicial: str, valor: str | None) -> None:
    pagina.goto(url_inicial)
    if valor is None:
        excluir_parametro(pagina, PARAMETRO)
    else:
        gravar_parametro(pagina, PARAMETRO, valor)


@pytest.mark.parametrize(
    ("arquivo", "status_esperado"),
    [
        pytest.param("swagger.json", 404, id="especificacao antiga em json"),
        pytest.param("index.html", 404, id="pagina de exemplo da biblioteca"),
        pytest.param("swagger.json.php", 200, id="especificacao em php"),
    ],
)
def test_arquivos_da_pasta_publica_nao_entregam_a_especificacao(administrador, arquivo: str, status_esperado: int) -> None:
    # Arrange
    pagina, url_inicial = administrador
    definir_parametro(pagina, url_inicial, "1")

    # Act
    resposta = pagina.request.get(f"{PASTA}/{arquivo}")

    # Assert
    assert resposta.status == status_esperado
    assert b"md_ia_consulta_documento" not in resposta.body()


@pytest.mark.parametrize(
    "valor",
    [
        pytest.param(None, id="parametro ausente"),
        pytest.param("0", id="parametro igual a 0"),
        pytest.param("01", id="zero a esquerda"),
    ],
)
def test_documentacao_e_negada_sem_o_parametro_igual_a_1(administrador, valor: str | None) -> None:
    # Arrange
    pagina, url_inicial = administrador
    definir_parametro(pagina, url_inicial, valor)

    # Act
    respostas = [pagina.request.get(TELA), pagina.request.get(ESPECIFICACAO)]

    # Assert
    # O controlador do SEI responde em ISO-8859-1.
    for resposta in respostas:
        corpo = resposta.body().decode("latin-1")
        assert "Serviço inválido." in corpo
        assert "md_ia_consulta_documento" not in corpo


def test_documentacao_e_publicada_com_o_parametro_igual_a_1(administrador) -> None:
    # Arrange
    pagina, url_inicial = administrador
    definir_parametro(pagina, url_inicial, "1")

    # Act
    especificacao = pagina.request.get(ESPECIFICACAO)
    pagina.goto(TELA)

    # Assert
    assert especificacao.headers["content-type"].startswith("application/json")
    assert especificacao.json()["openapi"] == "3.0.0"
    expect(pagina.locator("#swagger-ui")).to_contain_text("/md_ia_consulta_documento")


@pytest.mark.parametrize("versao_minima", [pytest.param((5, 36, 0), id="swagger-ui 5.36.0")])
def test_tela_da_documentacao_usa_o_swagger_ui_atualizado(administrador, versao_minima: tuple) -> None:
    # Arrange
    pagina, url_inicial = administrador
    definir_parametro(pagina, url_inicial, "1")
    pagina.goto(TELA)
    pagina.wait_for_function("window.versions && window.versions.swaggerUI")

    # Act
    versao = pagina.evaluate("window.versions.swaggerUI.version")

    # Assert
    assert tuple(int(parte) for parte in versao.split(".")) >= versao_minima
