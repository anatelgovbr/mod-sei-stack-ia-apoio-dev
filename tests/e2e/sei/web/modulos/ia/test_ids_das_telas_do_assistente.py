"""Identificadores das telas do Assistente IA lidos pela PaginaSEI com conversão de tipo (relatório 12/09, IA-003).

As telas de prompts favoritos, grupos de favoritos, galeria de prompts e grupos da galeria recebem o identificador do
registro alterado no campo oculto do formulário, fora do link assinado. Os testes cobrem o cadastro e a alteração com
identificador válido, o filtro de grupo inválido, que lista sem filtrar, e o identificador adulterado no campo oculto,
recusado com a mensagem "<Registro> não informado." (MdIaParametroINT::lerIdObrigatorio).
Exigem o Assistente IA exibido na Administração (tests/e2e/seeds/ia) e o usuário de teste com perfil Administrador.
"""
import html
import re
import uuid
from typing import Callable

import pytest
from playwright.sync_api import Browser, FrameLocator, Page, expect

from helpers.login import entrar_no_sei


def novo_nome(prefixo: str) -> str:
    return f"{prefixo} e2e {uuid.uuid4().hex[:8]}"


# Endereço assinado do Controle de Processos, guardado depois do login: o SEI recusa link sem infra_hash.
CONTROLE_DE_PROCESSOS: dict[str, str] = {}


def voltar_ao_controle_de_processos(page: Page) -> None:
    page.goto(CONTROLE_DE_PROCESSOS["url"])
    expect(page.locator("#divControleProcessosConteudo")).to_be_visible(timeout=60_000)


def abrir_tela_do_chat(page: Page, acao: str) -> FrameLocator:
    """Abre a tela no modal do Controle de Processos, pelo link assinado do Assistente IA, como o chat faz.

    Os cadastros de prompts leem o campo hdnIdPromptSelecionado da janela do chat (window.top) para exibir o formulário.
    """
    voltar_ao_controle_de_processos(page)
    link = re.search(r"controlador\.php\?acao=" + acao + r"[^\"'\s<>]*", page.content())
    assert link is not None, f"link assinado de {acao} ausente no Controle de Processos"
    page.evaluate("(url) => infraAbrirJanelaModal(url, 900, 600)", html.unescape(link.group(0)))
    quadro = page.frame_locator(f"iframe[src*='acao={acao}']")
    expect(quadro.locator("table.infraTable, #divInfraAreaTabela, #frmPromptsFavoritosLista, form").first).to_be_attached()
    return quadro


def cadastrar_grupo_de_favoritos(page: Page, nome: str) -> FrameLocator:
    quadro = abrir_tela_do_chat(page, "md_ia_prompts_favoritos_selecionar")
    quadro.locator("#btnGrupoPrompsFavoritosListar").click()
    quadro.locator("#btnNovo").first.click()
    quadro.locator("#txtNomeGrupo").fill(nome)
    quadro.locator("button[name='sbmCadastrarGrupoPromptsFavoritos']").first.click()
    expect(quadro.locator("table.infraTable")).to_contain_text(nome)
    return quadro


def cadastrar_prompt_favorito(page: Page, descricao: str, grupo: str) -> FrameLocator:
    quadro = abrir_tela_do_chat(page, "md_ia_prompts_favoritos_selecionar")
    quadro.locator("#btnPromptFavoritoNovo").click()
    expect(quadro.locator("button[name='sbmCadastrarPromptFavorito']").first).to_be_visible()
    quadro.locator("#selGrupoPromptsFav").select_option(label=grupo)
    quadro.locator("#txaDescricaoPrompt").fill(descricao)
    quadro.locator("#txaPrompt").fill(f"Resuma o processo. {descricao}")
    quadro.locator("button[name='sbmCadastrarPromptFavorito']").first.click()
    listar_todos(page, quadro, "#selGrupoPromptsFavoritos", "md_ia_prompts_favoritos_selecionar")
    expect(quadro.locator("table.infraTable")).to_contain_text(descricao)
    return quadro


def abrir_grupos_da_galeria(page: Page) -> None:
    voltar_ao_controle_de_processos(page)
    page.get_by_role("button", name="Administração", exact=True).click()
    page.get_by_role("button", name="Inteligência Artificial", exact=True).click()
    page.get_by_role("button", name="Assistente IA", exact=True).click()
    page.get_by_role("link", name="Grupos de Galeria de Prompts", exact=True).click()
    expect(page).to_have_url(re.compile("acao=md_ia_adm_grupos_galeria_prompts"))


def cadastrar_grupo_da_galeria(page: Page, nome: str) -> None:
    abrir_grupos_da_galeria(page)
    page.locator("#btnNovo").first.click()
    page.locator("#txtNomeGrupo").fill(nome)
    page.locator("button[name='sbmCadastrarMdIaGrupoGaleriaPrompt']").first.click()
    expect(page.locator("table.infraTable")).to_contain_text(nome)


def publicar_prompt_na_galeria(page: Page, descricao: str, grupo: str) -> FrameLocator:
    quadro = abrir_tela_do_chat(page, "md_ia_galeria_prompts_selecionar")
    quadro.locator("#btnGrupoGaleriaPromptsNovo").click()
    # A lista também tem o select de grupo: espera o cadastro antes de preencher.
    expect(quadro.locator("button[name='sbmPublicarGaleriaPrompts']").first).to_be_visible()
    quadro.locator("#selGrupoGaleriaPrompts").select_option(label=grupo)
    quadro.locator("#txaDescricaoPrompt").fill(descricao)
    quadro.locator("#txaPrompt").fill(f"Liste os prazos. {descricao}")
    quadro.locator("button[name='sbmPublicarGaleriaPrompts']").first.click()
    listar_todos(page, quadro, "#selGrupoGaleriaPrompts", "md_ia_galeria_prompts_selecionar")
    expect(quadro.locator("table.infraTable")).to_contain_text(descricao)
    return quadro


def listar_todos(page: Page, quadro: FrameLocator, filtro_de_grupo: str, acao: str) -> None:
    """A lista guarda o último filtro de grupo na sessão; volta para todos os grupos antes de conferir a tabela."""
    expect(quadro.locator(filtro_de_grupo)).to_be_attached()
    quadro.locator(filtro_de_grupo).select_option(index=0)
    with page.expect_response(lambda resposta: resposta.request.method == "POST" and f"acao={acao}" in resposta.url):
        quadro.locator("#sbmPesquisar").click()


def clicar_na_acao_da_linha(page: Page | FrameLocator, texto_da_linha: str, titulo_da_acao: str) -> None:
    page.locator("table.infraTable tr", has_text=texto_da_linha).locator(f"img[title='{titulo_da_acao}']").first.click()


@pytest.fixture(scope="module")
def pagina(browser: Browser, base_url: str):
    contexto = browser.new_context(base_url=base_url)
    pagina = contexto.new_page()
    entrar_no_sei(pagina)
    CONTROLE_DE_PROCESSOS["url"] = pagina.url
    yield pagina
    contexto.close()


def test_grupo_de_prompts_favoritos_e_cadastrado_e_alterado(pagina: Page) -> None:
    # Arrange
    nome = novo_nome("Grupo favoritos")
    nome_alterado = nome + " alterado"
    quadro = cadastrar_grupo_de_favoritos(pagina, nome)

    # Act
    clicar_na_acao_da_linha(quadro, nome, "Alterar Grupo de Prompts Favoritos")
    quadro.locator("#txtNomeGrupo").fill(nome_alterado)
    quadro.locator("button[name='sbmAlterarGrupoPromptsFavoritos']").first.click()

    # Assert
    expect(quadro.locator("table.infraTable")).to_contain_text(nome_alterado)


def test_prompt_favorito_e_cadastrado_alterado_e_filtrado_pelo_grupo(pagina: Page) -> None:
    # Arrange
    grupo = novo_nome("Grupo filtro")
    outro_grupo = novo_nome("Outro grupo filtro")
    descricao_no_grupo = novo_nome("Prompt no grupo")
    descricao_de_outro_grupo = novo_nome("Prompt de outro grupo")
    cadastrar_grupo_de_favoritos(pagina, grupo)
    cadastrar_grupo_de_favoritos(pagina, outro_grupo)
    cadastrar_prompt_favorito(pagina, descricao_de_outro_grupo, outro_grupo)
    quadro = cadastrar_prompt_favorito(pagina, descricao_no_grupo, grupo)
    clicar_na_acao_da_linha(quadro, descricao_no_grupo, "Alterar Prompt Favorito")
    quadro.locator("#txaDescricaoPrompt").fill(descricao_no_grupo + " alterado")
    quadro.locator("button[name='sbmAlterarPromptFavorito']").first.click()
    expect(quadro.locator("table.infraTable")).to_contain_text(descricao_no_grupo + " alterado")

    # Act
    quadro.locator("#selGrupoPromptsFavoritos").select_option(label=grupo)
    quadro.locator("#sbmPesquisar").click()

    # Assert
    expect(quadro.locator("table.infraTable")).to_contain_text(descricao_no_grupo + " alterado")
    expect(quadro.locator("table.infraTable")).not_to_contain_text(descricao_de_outro_grupo)


def test_filtro_de_grupo_invalido_lista_os_prompts_favoritos_sem_filtrar(pagina: Page) -> None:
    # Arrange
    grupo = novo_nome("Grupo invalido")
    outro_grupo = novo_nome("Outro grupo invalido")
    descricao_no_grupo = novo_nome("Prompt do grupo")
    descricao_de_outro_grupo = novo_nome("Prompt do outro grupo")
    cadastrar_grupo_de_favoritos(pagina, grupo)
    cadastrar_grupo_de_favoritos(pagina, outro_grupo)
    cadastrar_prompt_favorito(pagina, descricao_no_grupo, grupo)
    quadro = cadastrar_prompt_favorito(pagina, descricao_de_outro_grupo, outro_grupo)
    quadro.locator("#selGrupoPromptsFavoritos").evaluate(
        "(select) => { select.add(new Option('invalido', 'abc')); select.value = 'abc'; }"
    )

    # Act
    with pagina.expect_response(lambda resposta: resposta.request.method == "POST" and "acao=md_ia_prompts_favoritos_selecionar" in resposta.url):
        quadro.locator("#sbmPesquisar").click()

    # Assert
    expect(quadro.locator("#selGrupoPromptsFavoritos")).to_have_value("Todos")
    expect(quadro.locator("table.infraTable")).to_contain_text(descricao_no_grupo)
    expect(quadro.locator("table.infraTable")).to_contain_text(descricao_de_outro_grupo)


def test_prompt_publicado_na_galeria_e_alterado(pagina: Page) -> None:
    # Arrange
    grupo = novo_nome("Grupo galeria")
    descricao = novo_nome("Prompt publicado")
    cadastrar_grupo_da_galeria(pagina, grupo)
    clicar_na_acao_da_linha(pagina, grupo, "Alterar Grupo de Galeria de Prompts")
    pagina.locator("#txtNomeGrupo").fill(grupo + " alterado")
    pagina.locator("button[name='sbmAlterarMdIaGrupoGaleriaPrompt']").first.click()
    expect(pagina.locator("table.infraTable")).to_contain_text(grupo + " alterado")
    quadro = publicar_prompt_na_galeria(pagina, descricao, grupo + " alterado")

    # Act
    clicar_na_acao_da_linha(quadro, descricao, "Alterar Prompt Publicado")
    quadro.locator("#txaDescricaoPrompt").fill(descricao + " alterado")
    quadro.locator("button[name='sbmAlterarPromptGaleriaPrompts']").first.click()

    # Assert
    expect(quadro.locator("table.infraTable")).to_contain_text(descricao + " alterado")


def preparar_grupo_de_favoritos(page: Page) -> Page | FrameLocator:
    nome = novo_nome("Grupo adulterado")
    quadro = cadastrar_grupo_de_favoritos(page, nome)
    clicar_na_acao_da_linha(quadro, nome, "Alterar Grupo de Prompts Favoritos")
    return quadro


def preparar_prompt_favorito(page: Page) -> Page | FrameLocator:
    grupo = novo_nome("Grupo prompt adulterado")
    descricao = novo_nome("Prompt adulterado")
    cadastrar_grupo_de_favoritos(page, grupo)
    quadro = cadastrar_prompt_favorito(page, descricao, grupo)
    clicar_na_acao_da_linha(quadro, descricao, "Alterar Prompt Favorito")
    return quadro


def preparar_grupo_da_galeria(page: Page) -> Page | FrameLocator:
    nome = novo_nome("Grupo galeria adulterado")
    cadastrar_grupo_da_galeria(page, nome)
    clicar_na_acao_da_linha(page, nome, "Alterar Grupo de Galeria de Prompts")
    return page


def preparar_prompt_da_galeria(page: Page) -> Page | FrameLocator:
    grupo = novo_nome("Grupo galeria prompt")
    descricao = novo_nome("Prompt galeria adulterado")
    cadastrar_grupo_da_galeria(page, grupo)
    quadro = publicar_prompt_na_galeria(page, descricao, grupo)
    clicar_na_acao_da_linha(quadro, descricao, "Alterar Prompt Publicado")
    return quadro


@pytest.mark.parametrize(
    ("preparar", "campo_de_texto", "campo_oculto", "botao", "mensagem"),
    [
        pytest.param(preparar_grupo_de_favoritos, "#txtNomeGrupo", "#hdnIdGrupoPromptsFavoritos", "sbmAlterarGrupoPromptsFavoritos", "Grupo de Prompts Favoritos não informado.", id="grupo de prompts favoritos"),
        pytest.param(preparar_prompt_favorito, "#txaDescricaoPrompt", "#hdnIdMdIaPromptsFavoritos", "sbmAlterarPromptFavorito", "Prompt Favorito não informado.", id="prompt favorito"),
        pytest.param(preparar_grupo_da_galeria, "#txtNomeGrupo", "#hdnIdMdIaGrupoGaleriaPrompt", "sbmAlterarMdIaGrupoGaleriaPrompt", "Grupo de Galeria de Prompts não informado.", id="grupo da galeria de prompts"),
        pytest.param(preparar_prompt_da_galeria, "#txaDescricaoPrompt", "#hdnIdMdIaGaleriaPrompts", "sbmAlterarPromptGaleriaPrompts", "Prompt da Galeria não informado.", id="prompt da galeria"),
    ],
)
def test_alteracao_com_identificador_adulterado_no_campo_oculto_e_recusada(
    pagina: Page, preparar: Callable[[Page], Page | FrameLocator], campo_de_texto: str, campo_oculto: str, botao: str, mensagem: str
) -> None:
    # Arrange
    tela = preparar(pagina)
    # Nome novo: o grupo de favoritos recusa, antes do envio, a alteração que mantém um nome já cadastrado.
    tela.locator(campo_de_texto).fill(novo_nome("Texto alterado"))
    tela.locator(campo_oculto).evaluate("(campo) => { campo.value = 'abc'; }")

    # Act
    tela.locator(f"button[name='{botao}']").first.click()

    # Assert
    expect(tela.locator("body")).to_contain_text(mensagem)
