"""Intimação eletrônica do Peticionamento nos testes e2e: o usuário interno gera a intimação e o usuário externo a cumpre."""

import re

from playwright.sync_api import Browser, BrowserContext, Frame, Page, expect

from helpers.login import SENHA, USUARIO_EXTERNO, entrar_no_sei

TIPO_PROCESSO = "Acompanhamento Legislativo: Senado Federal"
TIPO_INTIMACAO = "E2E Exigência"
TIPO_RESPOSTA = "E2E Regularização do Processo"
DESTINATARIO = "E2E Usuario Externo"


def frame_pelo_endereco(page: Page, trecho_do_endereco: str) -> Frame:
    """Devolve o quadro da página cujo endereço tem o trecho, esperando ele carregar."""
    for _ in range(60):
        for quadro in page.frames:
            if trecho_do_endereco in quadro.url:
                return quadro
        page.wait_for_timeout(500)
    raise AssertionError(f"Nenhum quadro com {trecho_do_endereco}")


def clicar(alvo) -> None:
    """Clica pelo JavaScript da página: os botões da árvore do processo ficam fora da área visível para o Playwright."""
    alvo.first.evaluate("elemento => elemento.click()")


def abrir_intimacao(browser: Browser, base_url: str) -> tuple[BrowserContext, Page, Frame, str]:
    """O usuário interno abre um processo público, assina um Ofício e abre a tela Gerar Intimação Eletrônica do Ofício.
    Devolve o contexto e a janela do usuário interno, o quadro da intimação e o número do processo."""
    contexto_do_usuario_interno = browser.new_context(base_url=base_url)
    pagina_do_usuario_interno = contexto_do_usuario_interno.new_page()
    pagina_do_usuario_interno.on("dialog", lambda dialogo: dialogo.accept())
    entrar_no_sei(pagina_do_usuario_interno)

    link_iniciar_processo = pagina_do_usuario_interno.locator("a[link='procedimento_escolher_tipo']").first
    pagina_do_usuario_interno.goto(link_iniciar_processo.evaluate("link => link.href"))
    # A tela abre só com os tipos mais usados pela unidade
    link_exibir_todos = pagina_do_usuario_interno.locator("#ancExibirTiposProcedimento[onclick*=\"'T'\"]")
    if link_exibir_todos.count():
        clicar(link_exibir_todos)
        pagina_do_usuario_interno.wait_for_load_state("load")
    pagina_do_usuario_interno.locator("#txtFiltro").fill(TIPO_PROCESSO)
    clicar(pagina_do_usuario_interno.locator("a:visible").filter(has_text=re.compile(rf"^\s*{re.escape(TIPO_PROCESSO)}\s*$")))
    pagina_do_usuario_interno.locator("#txtDescricao").fill("Resposta a Intimacao com hipotese legal")
    clicar(pagina_do_usuario_interno.locator("label[for=optPublico]"))
    clicar(pagina_do_usuario_interno.locator("#btnSalvar"))
    expect(pagina_do_usuario_interno).to_have_title(re.compile(r"\d{5}\.\d{6}/\d{4}-\d{2}"), timeout=60_000)
    numero_processo = re.search(r"\d{5}\.\d{6}/\d{4}-\d{2}", pagina_do_usuario_interno.title()).group(0)

    arvore_do_processo = frame_pelo_endereco(pagina_do_usuario_interno, "acao=arvore_visualizar")
    clicar(arvore_do_processo.locator("a[href*='acao=documento_escolher_tipo']"))
    quadro_da_escolha_do_tipo = frame_pelo_endereco(pagina_do_usuario_interno, "acao=documento_escolher_tipo")
    # A tela abre só com os tipos mais usados pela unidade
    link_exibir_todos = quadro_da_escolha_do_tipo.locator("#ancExibirSeries[onclick*=\"'T'\"]")
    if link_exibir_todos.count():
        clicar(link_exibir_todos)
        quadro_da_escolha_do_tipo = frame_pelo_endereco(pagina_do_usuario_interno, "acao=documento_escolher_tipo")
        quadro_da_escolha_do_tipo.wait_for_load_state("load")
    quadro_da_escolha_do_tipo.locator("#txtFiltro").fill("Ofício")
    clicar(quadro_da_escolha_do_tipo.locator("a:visible").filter(has_text=re.compile(r"^\s*Ofício\s*$")))
    quadro_do_cadastro_do_documento = frame_pelo_endereco(pagina_do_usuario_interno, "acao=documento_gerar")
    clicar(quadro_do_cadastro_do_documento.locator("label[for=optNenhum]"))
    clicar(quadro_do_cadastro_do_documento.locator("label[for=optPublico]"))
    with contexto_do_usuario_interno.expect_page() as janela_do_editor:
        clicar(quadro_do_cadastro_do_documento.locator("#btnSalvar"))
    editor = janela_do_editor.value
    editor.locator("a, button").filter(has_text=re.compile(r"^\s*Assinar\s*$")).first.click()
    quadro_da_assinatura = frame_pelo_endereco(editor, "acao=documento_assinar")
    quadro_da_assinatura.locator("#selCargoFuncao").select_option(index=1)
    quadro_da_assinatura.locator("#pwdSenha").fill(SENHA)
    with editor.expect_event("close", timeout=60_000):
        quadro_da_assinatura.locator("#btnAssinar").click()

    pagina_do_usuario_interno.reload()
    clicar(frame_pelo_endereco(pagina_do_usuario_interno, "acao=procedimento_visualizar").locator("a").filter(has_text="Ofício"))
    arvore_do_processo = frame_pelo_endereco(pagina_do_usuario_interno, "acao=arvore_visualizar")
    clicar(arvore_do_processo.locator("a[href*='md_pet_intimacao_cadastrar']"))
    quadro_da_intimacao = frame_pelo_endereco(pagina_do_usuario_interno, "md_pet_intimacao_cadastrar")
    return contexto_do_usuario_interno, pagina_do_usuario_interno, quadro_da_intimacao, numero_processo


def preencher_destinatario_pessoa_fisica(pagina_do_usuario_interno: Page, quadro_da_intimacao: Frame) -> None:
    """Na tela Gerar Intimação Eletrônica, escolhe Pessoa Física, o usuário externo do seed como destinatário e os tipos
    de intimação e de resposta do seed."""
    clicar(quadro_da_intimacao.locator("label[for=tipoPessoaFisica]"))
    # A lista de sugestões é refeita a cada letra, e o destinatário só entra na lista depois da conferência do servidor:
    # espera a busca da última letra e a conferência do clique
    campo_do_destinatario = quadro_da_intimacao.locator("#txtUsuario2")
    campo_do_destinatario.press_sequentially(DESTINATARIO[:-1], delay=100)
    with pagina_do_usuario_interno.expect_response(
        lambda resposta_http: "md_pet_int_usuario_auto_completar_lote" in resposta_http.url, timeout=60_000
    ):
        campo_do_destinatario.press_sequentially(DESTINATARIO[-1])
    sugestao_do_destinatario = quadro_da_intimacao.locator("li:visible").filter(has_text=USUARIO_EXTERNO).first
    expect(sugestao_do_destinatario).to_be_visible(timeout=60_000)
    with pagina_do_usuario_interno.expect_response(
        lambda resposta_http: "usuario_dados_tabela_lote" in resposta_http.url, timeout=60_000
    ):
        sugestao_do_destinatario.click()
    expect(quadro_da_intimacao.locator("#selDadosUsuario2 option")).to_have_count(1)
    expect(quadro_da_intimacao.locator("#selTipoIntimacao")).to_be_visible()
    quadro_da_intimacao.locator("#selTipoIntimacao").select_option(label=TIPO_INTIMACAO)
    quadro_da_intimacao.locator("#divSelectTipoResposta .ms-choice").click()
    quadro_da_intimacao.locator("#divSelectTipoResposta li").filter(has_text=TIPO_RESPOSTA).locator("label").click()
    quadro_da_intimacao.locator("#divSelectTipoResposta .ms-choice").click()


def confirmar_intimacao(pagina_do_usuario_interno: Page, quadro_da_intimacao: Frame) -> Frame:
    """Envia a tela Gerar Intimação Eletrônica, confirma e espera o fim do processamento. Devolve o quadro da confirmação,
    com o resumo do lote."""
    clicar(quadro_da_intimacao.locator("#sbmCadastrarMdPetIntimacao"))
    quadro_da_confirmacao = frame_pelo_endereco(pagina_do_usuario_interno, "md_pet_intimacao_cadastro_confirmar")
    clicar(quadro_da_confirmacao.locator("#sbmConfirmarIntimacao"))
    # A confirmação gera a intimação de cada destinatário na própria janela e termina com o resumo
    expect(quadro_da_confirmacao.locator("#destinatarioAtual")).to_contain_text("Processamento concluído", timeout=60_000)
    return quadro_da_confirmacao


def gerar_intimacao(browser: Browser, base_url: str) -> str:
    """O usuário interno abre um processo público, assina um Ofício e gera para o usuário externo do seed uma intimação
    que exige resposta, com Acesso Externo Integral. Devolve o número do processo."""
    contexto_do_usuario_interno, pagina_do_usuario_interno, quadro_da_intimacao, numero_processo = abrir_intimacao(
        browser, base_url
    )
    preencher_destinatario_pessoa_fisica(pagina_do_usuario_interno, quadro_da_intimacao)
    clicar(quadro_da_intimacao.locator("label[for=optIntegral]"))
    quadro_da_confirmacao = confirmar_intimacao(pagina_do_usuario_interno, quadro_da_intimacao)
    expect(quadro_da_confirmacao.locator("#resumoLote")).to_contain_text("1 geradas")
    contexto_do_usuario_interno.close()
    return numero_processo


def cumprir_intimacao(page: Page, numero_processo: str) -> Page:
    """O usuário externo, já no acesso externo, cumpre a intimação do processo consultando o Documento Principal e devolve
    a janela do processo."""
    page.get_by_role("link", name="Intimações Eletrônicas", exact=True).click()
    linha_da_intimacao = page.locator("table.infraTable tr").filter(has_text=numero_processo)
    expect(linha_da_intimacao).to_have_count(1)
    with page.context.expect_page() as janela_do_processo:
        clicar(linha_da_intimacao.locator("a"))
    pagina_do_processo = janela_do_processo.value
    pagina_do_processo.on("dialog", lambda dialogo: dialogo.accept())
    clicar(pagina_do_processo.locator("a[onclick*='md_pet_intimacao_usu_ext_confirmar_aceite']"))
    clicar(frame_pelo_endereco(pagina_do_processo, "md_pet_intimacao_usu_ext_confirmar_aceite").locator("#sbmAceitarIntimacao"))
    expect(pagina_do_processo.locator("a[onclick*='md_pet_responder_intimacao_usu_ext']").first).to_be_attached(timeout=60_000)
    return pagina_do_processo
