import re

from urllib.parse import urljoin

import pytest
from playwright.sync_api import Browser, Dialog, Locator, Page, expect

from helpers.email import contar_emails
from helpers.login import SEGUNDO_USUARIO_EXTERNO, SENHA_USUARIO_EXTERNO, entrar_no_acesso_externo, entrar_no_sei
from helpers.peticionamento import (
    LIMITE_DO_MODULO_EM_MB,
    LIMITE_DO_PDF_ACIMA_DO_MODULO_EM_MB,
    LIMITE_DO_PDF_EM_MB,
    MENSAGEM_DO_ARQUIVO_INDISPONIVEL,
    NOME_DO_ARQUIVO_VAZIO,
    PDF,
    SEPARADOR_DE_COLUNAS,
    PDF_ACIMA_DOS_DOIS_LIMITES,
    RECUSA_DO_ARQUIVO_VAZIO,
    TIPO_DE_DOCUMENTO_INEXISTENTE,
    assinar_de_novo,
    assinar_na_janela,
    conferir_que_o_processo_nao_existe,
    definir_lista,
    conferir_recusa_de_nome_apos_upload,
    escolher_e_ler_recusa_por_tamanho,
    ler_processo_do_aviso_de_rollback,
    ler_processo_do_recibo,
    limite_do_pdf,
    trocar_coluna,
)

TIPO_PROCESSO = "Acompanhamento Legislativo: Senado Federal"
TIPO_COM_DOCUMENTO_COMPLEMENTAR = "Acompanhamento Legislativo: Câmara dos Deputados"
FORMULARIO_A = "E2E Formulario Externo A"
FORMULARIO_B = "E2E Formulario Externo B"
TENTATIVA_INVALIDA = "Este peticionamento perdeu a validade."
FLUXO = "Peticionamento de Processo Novo"
COLUNA_DO_ARQUIVO_TEMPORARIO = 8
COLUNA_DO_TIPO_DE_DOCUMENTO = 9
ASSUNTO_DO_ROLLBACK = "SEI Peticionamento: rollback acionado (Peticionamento de Processo Novo)"
MENSAGEM_DOS_ARQUIVOS_EXCLUIDOS = (
    "Alguns documentos anexados permaneceram por mais de 90 minutos no formulário e foram excluídos automaticamente pelo "
    "sistema.\n\nOs seguintes documentos deverão ser removidos e anexados novamente:\n\n- Complementar: anexo-e2e.pdf\n"
)
# Link da ação md_pet_usu_ext_remover_upload_arquivo, que o md_pet_usu_ext_cadastro_js.php assina no JavaScript da página.
LINK_DA_REMOCAO_DE_UPLOAD = re.compile(r"controlador_ajax_externo\.php\?acao_ajax=md_pet_usu_ext_remover_upload_arquivo[^'\"]*")
MENSAGEM_DA_FALHA = (
    "Não foi possível concluir o Peticionamento de Processo Novo, e nenhum processo foi criado. Tente novamente. "
    "Se o erro continuar, entre em contato com a gestão do SEI deste órgão."
)


# Abre o formulário do Processo Novo do tipo informado.
def abrir_processo_novo(page: Page, tipo_processo: str) -> None:
    page.get_by_role("button", name="Peticionamento", exact=True).click()
    page.get_by_role("link", name="Processo Novo", exact=True).click()
    page.get_by_role("link", name=tipo_processo, exact=True).click()
    expect(page).to_have_url(re.compile("acao=md_pet_usu_ext_cadastrar"))


# Preenche o Processo Novo do tipo informado, com o Documento Principal do editor, sem assinar.
def preencher_processo_novo(page: Page, tipo_processo: str) -> None:
    abrir_processo_novo(page, tipo_processo)

    page.locator("#txtEspecificacao").fill("Peticionamento do teste e2e")
    with page.expect_popup() as janela_do_editor:
        page.get_by_text("clique aqui para editar").click()
    editor = janela_do_editor.value
    editor.get_by_role("button", name="Salvar").click()
    expect(editor).to_have_url(re.compile("acao_origem=md_pet_editor_montar"))
    editor.close()


# Preenche o Documento Complementar até a escolha do arquivo.
def preencher_documento_complementar(page: Page) -> None:
    page.locator("#tipoDocumentoComplementar").select_option(index=1)
    page.locator("#complementoComplementar").fill("do teste e2e")
    # O rótulo da InfraPHP cobre o rádio e recebe o clique
    page.locator("label[for='rdNato3_1']").last.click()


# Anexa um Documento Complementar em PDF.
def anexar_documento_complementar(page: Page) -> None:
    preencher_documento_complementar(page)
    page.locator("#fileArquivoComplementar").set_input_files(
        files=[{"name": "anexo-e2e.pdf", "mimeType": "application/pdf", "buffer": PDF}]
    )
    page.locator("#camposDigitalizadoComplementarBotao input[value='Adicionar']").click()
    expect(page.locator("#tbDocumentoComplementar")).to_contain_text("anexo-e2e.pdf")


# Lê o nome do arquivo temporário do Documento Complementar anexado, como a tela guarda na lista de documentos.
def ler_arquivo_temporario_do_complementar(page: Page) -> str:
    return page.locator("#hdnDocComplementar").input_value().split(SEPARADOR_DE_COLUNAS)[COLUNA_DO_ARQUIVO_TEMPORARIO]


# Envia o POST que o botão de remover da grade envia, com o nome do arquivo temporário na coluna 8 da linha, e devolve a
# resposta. O SEI responde o XML em ISO-8859-1.
def remover_upload(page: Page, arquivo_temporario: str) -> str:
    # A URL muda antes do fim do carregamento; o script com o link assinado fica no fim da página
    page.wait_for_load_state()
    link = urljoin(page.url, LINK_DA_REMOCAO_DE_UPLOAD.search(page.content()).group(0))
    resposta = page.request.post(link, form={f"hdnTbDocumento[{COLUNA_DO_ARQUIVO_TEMPORARIO}]": arquivo_temporario})
    return resposta.body().decode("iso-8859-1")


# Módulo Peticionamento. O usuário externo do seed peticiona processo novo no tipo do seed e assina.
# Ao assinar, a conclusão consulta o tipo com todos os atributos relacionados (MdPetTipoProcessoRN::consultar com retTodos(true)).
# Cria um processo, que fica no banco do e2e até o reset do fim da rodada: o usuário externo não exclui processo.
def test_usuario_externo_peticiona_processo_novo_e_recebe_o_recibo(page: Page) -> None:
    entrar_no_acesso_externo(page)
    preencher_processo_novo(page, TIPO_PROCESSO)

    page.locator("#Peticionar").first.click()
    assinatura = page.frame_locator("iframe[name='modal-frame']")
    assinatura.locator("#selCargo").select_option(index=1)
    assinatura.locator("#pwdsenhaSEI").fill(SENHA_USUARIO_EXTERNO)
    assinatura.get_by_role("button", name="Assinar").first.click()

    expect(page).to_have_url(re.compile("acao=md_pet_usu_ext_recibo_listar"), timeout=60_000)
    expect(page.locator("table.infraTable tr.infraTrAcessada")).to_contain_text("Processo Novo")


def abrir_documento_principal(page: Page) -> Page:
    with page.expect_popup(timeout=10_000) as popup:
        page.get_by_text("clique aqui para editar").click()
    return popup.value


def campo_documento(janela: Page, tipo: str) -> Locator:
    if tipo in (FORMULARIO_A, FORMULARIO_B):
        return janela.get_by_role("textbox", name=f"E2E Campo {tipo[-1]}")
    return janela.frame_locator("iframe.cke_wysiwyg_frame").locator("body[contenteditable='true']")


def salvar_documento(janela: Page, tipo: str) -> None:
    if tipo in (FORMULARIO_A, FORMULARIO_B):
        with janela.expect_event("close"):
            janela.locator("#divInfraBarraComandosSuperior #sbmFormularioProcessar").click()
    else:
        with janela.expect_response(lambda r: r.request.method == "POST" and "acao=md_pet_editor_montar" in r.url) as resposta:
            janela.get_by_role("button", name="Salvar").click()
        assert resposta.value.ok
        expect(janela).to_have_url(re.compile("acao_origem=md_pet_editor_montar"))


@pytest.mark.parametrize(
    "tipo",
    [FORMULARIO_A, TIPO_PROCESSO],
    ids=["formulario", "editor"],
)
def test_abrir_documento_sem_editar_nao_dispara_aviso_de_saida(page: Page, tipo: str) -> None:
    entrar_no_acesso_externo(page)
    abrir_processo_novo(page, tipo)
    janela = abrir_documento_principal(page)
    expect(campo_documento(janela, tipo)).to_be_editable()
    avisos: list[str] = []

    def registrar_aviso(aviso: Dialog) -> None:
        avisos.append(aviso.type)
        aviso.accept()

    page.on("dialog", registrar_aviso)
    with janela.expect_event("close", timeout=10_000):
        page.reload()

    assert avisos == []


@pytest.mark.parametrize(
    ("tipo", "editar_especificacao", "recarregar"),
    [(FORMULARIO_A, False, False), (TIPO_PROCESSO, False, True), (TIPO_PROCESSO, True, False)],
    ids=["formulario-ao-navegar", "editor-ao-recarregar", "especificacao-ao-navegar"],
)
def test_aviso_de_saida_preserva_o_documento_ate_a_confirmacao(
    page: Page, tipo: str, editar_especificacao: bool, recarregar: bool
) -> None:
    entrar_no_acesso_externo(page)
    abrir_processo_novo(page, tipo)
    janela = abrir_documento_principal(page)
    campo = page.locator("#txtEspecificacao") if editar_especificacao else campo_documento(janela, tipo)
    texto = "Texto ainda nao salvo"
    campo.fill(texto)
    page.bring_to_front()
    url_cadastro = page.url

    def sair() -> None:
        if recarregar:
            page.evaluate("setTimeout(() => window.location.reload(), 0)")
        else:
            page.get_by_role("button", name="Peticionamento", exact=True).click()
            page.get_by_role("link", name="Processo Novo", exact=True).click()

    with page.expect_event("dialog", timeout=5_000) as aviso:
        page.once("dialog", lambda dialogo: dialogo.dismiss())
        sair()

    assert aviso.value.type == "beforeunload"
    expect(page).to_have_url(url_cadastro)
    assert not janela.is_closed()
    if tipo == TIPO_PROCESSO and not editar_especificacao:
        expect(campo).to_have_text(texto)
    else:
        expect(campo).to_have_value(texto)

    with janela.expect_event("close", timeout=10_000):
        with page.expect_event("dialog", timeout=5_000) as aviso:
            page.once("dialog", lambda dialogo: dialogo.accept())
            sair()

    assert aviso.value.type == "beforeunload"


@pytest.mark.parametrize(
    ("tipo_anterior", "tipo_atual"),
    [
        (FORMULARIO_A, FORMULARIO_B),
        (TIPO_PROCESSO, TIPO_COM_DOCUMENTO_COMPLEMENTAR),
        (FORMULARIO_A, TIPO_PROCESSO),
        (TIPO_PROCESSO, FORMULARIO_B),
        (TIPO_PROCESSO, TIPO_PROCESSO),
        (FORMULARIO_A, FORMULARIO_A),
    ],
    ids=["formulario", "editor", "formulario-para-editor", "editor-para-formulario", "mesmo-servico", "mesmo-formulario"],
)
def test_documento_principal_independente_por_peticionamento(
    page: Page, base_url: str, tipo_anterior: str, tipo_atual: str
) -> None:
    entrar_no_acesso_externo(page)
    abrir_processo_novo(page, tipo_anterior)
    page.locator("#txtEspecificacao").fill("Tentativa anterior")
    anterior = abrir_documento_principal(page)
    campo_documento(anterior, tipo_anterior).fill("Texto da tentativa anterior")
    salvar_documento(anterior, tipo_anterior)
    if anterior.is_closed():
        anterior = abrir_documento_principal(page)

    page.locator("#Peticionar").first.click()
    assinatura = page.frame_locator("iframe[name='modal-frame']")
    expect(assinatura.locator("#pwdsenhaSEI")).to_be_visible()
    link_assinatura_anterior = page.locator("iframe[name='modal-frame']").get_attribute("src")
    assert link_assinatura_anterior is not None
    assinatura.get_by_role("button", name="Fechar", exact=True).first.click()
    expect(page.locator("iframe[name='modal-frame']")).to_have_count(0)
    assert not anterior.is_closed()

    link_processo_novo = page.locator("a[href*='acao=md_pet_usu_ext_iniciar']").get_attribute("href")
    assert link_processo_novo is not None
    pagina_atual = page.context.new_page()
    pagina_atual.goto(urljoin(page.url, link_processo_novo))
    pagina_atual.get_by_role("link", name=tipo_atual, exact=True).click()
    expect(pagina_atual).to_have_url(re.compile("acao=md_pet_usu_ext_cadastrar"))
    pagina_atual.locator("#txtEspecificacao").fill("Tentativa atual")
    atual = abrir_documento_principal(pagina_atual)
    campo_atual = campo_documento(atual, tipo_atual)
    if tipo_atual in (FORMULARIO_A, FORMULARIO_B):
        expect(campo_atual).to_have_value("")
    else:
        expect(campo_atual).not_to_contain_text("Texto da tentativa anterior")
    campo_atual.fill("Texto da tentativa atual")
    pagina_atual.get_by_text("clique aqui para editar").click()
    assert len(page.context.pages) == 4
    if tipo_atual in (FORMULARIO_A, FORMULARIO_B):
        expect(campo_atual).to_have_value("Texto da tentativa atual")
    else:
        expect(campo_atual).to_have_text("Texto da tentativa atual")
    salvar_documento(atual, tipo_atual)
    if atual.is_closed():
        atual = abrir_documento_principal(pagina_atual)

    campo_documento(anterior, tipo_anterior).fill("Texto atualizado da primeira janela")
    salvar_documento(anterior, tipo_anterior)
    if not anterior.is_closed():
        anterior.close()

    pagina_atual.locator("#Peticionar").first.click()
    assinar_na_janela(pagina_atual)
    numero = ler_processo_do_recibo(pagina_atual, "Processo Novo")
    assert not atual.is_closed()
    if tipo_atual in (FORMULARIO_A, FORMULARIO_B):
        atual.locator("#divInfraBarraComandosSuperior #sbmFormularioProcessar").click()
    else:
        atual.get_by_role("button", name="Salvar").click()
    expect(atual.locator("body")).to_contain_text(TENTATIVA_INVALIDA)

    anterior = abrir_documento_principal(page)
    campo_anterior = campo_documento(anterior, tipo_anterior)
    if tipo_anterior in (FORMULARIO_A, FORMULARIO_B):
        expect(campo_anterior).to_have_value("Texto atualizado da primeira janela")
    else:
        expect(campo_anterior).to_have_text("Texto atualizado da primeira janela")
    page.locator("#Peticionar").first.click()
    assinar_na_janela(page)
    assert ler_processo_do_recibo(page, "Processo Novo") != numero
    anterior.goto(urljoin(page.url, link_assinatura_anterior))
    expect(anterior.locator("body")).to_contain_text(TENTATIVA_INVALIDA)
    expect(anterior.locator("#pwdsenhaSEI")).to_have_count(0)

    contexto_interno = page.context.browser.new_context(base_url=base_url)
    try:
        interno = contexto_interno.new_page()
        entrar_no_sei(interno)
        interno.locator("#txtPesquisaRapida").fill(numero)
        interno.locator("#txtPesquisaRapida").press("Enter")
        serie = tipo_atual if tipo_atual in (FORMULARIO_A, FORMULARIO_B) else "Despacho"
        interno.frame_locator("#ifrArvore").get_by_role("link", name=re.compile(re.escape(serie))).first.click()
        documento = interno.frame_locator("#ifrConteudoVisualizacao").frame_locator("#ifrVisualizacao")
        expect(documento.locator("body")).to_contain_text("Texto da tentativa atual")
        expect(documento.locator("body")).not_to_contain_text("Texto da tentativa anterior")
        expect(documento.locator("body")).not_to_contain_text("Texto atualizado da primeira janela")
    finally:
        contexto_interno.close()


def test_assinatura_ja_aberta_continua_valida_ao_iniciar_outro_peticionamento(page: Page) -> None:
    entrar_no_acesso_externo(page)
    preencher_processo_novo(page, TIPO_PROCESSO)
    link_processo_novo = page.locator("a[href*='acao=md_pet_usu_ext_iniciar']").get_attribute("href")
    assert link_processo_novo is not None
    page.locator("#Peticionar").first.click()
    assinatura = page.frame_locator("iframe[name='modal-frame']")
    expect(assinatura.locator("#pwdsenhaSEI")).to_be_visible()

    outra_aba = page.context.new_page()
    outra_aba.goto(urljoin(page.url, link_processo_novo))
    outra_aba.get_by_role("link", name=TIPO_PROCESSO, exact=True).click()
    expect(outra_aba).to_have_url(re.compile("acao=md_pet_usu_ext_cadastrar"))

    assinar_na_janela(page)

    assert ler_processo_do_recibo(page, "Processo Novo")
    expect(campo_documento(abrir_documento_principal(outra_aba), TIPO_PROCESSO)).to_be_editable()


# Módulo Peticionamento, RT-PET-018, RT-PET-019 e RT-PET-021. O tipo de documento inexistente passa pela tela e só o core
# recusa, na etapa 2, com o processo já confirmado pela etapa 1: é uma falha real, que aciona o desfazimento. O processo é
# excluído, a tela mostra o resultado sem texto técnico, o administrador do SEI recebe o aviso, o usuário interno não acha o
# processo e a nova tentativa na mesma janela conclui com outro número.
# Cria um processo, que fica no banco do e2e até o reset do fim da rodada: o usuário externo não exclui processo.
def test_falha_na_conclusao_exclui_o_processo_e_a_nova_tentativa_conclui(page: Page, base_url: str) -> None:
    entrar_no_acesso_externo(page)
    preencher_processo_novo(page, TIPO_COM_DOCUMENTO_COMPLEMENTAR)
    anexar_documento_complementar(page)
    documentos = page.locator("#hdnDocComplementar")
    lista_valida = trocar_coluna(documentos, COLUNA_DO_TIPO_DE_DOCUMENTO, TIPO_DE_DOCUMENTO_INEXISTENTE)

    page.locator("#Peticionar").first.click()
    assinatura = assinar_na_janela(page)

    expect(assinatura.locator("body")).to_contain_text(MENSAGEM_DA_FALHA, timeout=60_000)
    expect(assinatura.locator("body")).not_to_contain_text(TIPO_DE_DOCUMENTO_INEXISTENTE)
    processo_desfeito = ler_processo_do_aviso_de_rollback(FLUXO, MENSAGEM_DA_FALHA)
    conferir_que_o_processo_nao_existe(page, base_url, processo_desfeito)

    definir_lista(documentos, lista_valida)
    assinar_de_novo(assinatura)

    assert ler_processo_do_recibo(page, "Processo Novo") != processo_desfeito


# Módulo Peticionamento. O arquivo carregado some da área temporária antes da conclusão, como na limpeza periódica do SEI.
# A conclusão confere os arquivos antes de abrir o processo: o alerta lista o documento a anexar de novo, a janela de
# assinatura fecha, e não há desfazimento nem aviso de rollback ao administrador do SEI.
def test_arquivo_que_some_da_area_temporaria_e_recusado_antes_de_gravar_sem_rollback(page: Page) -> None:
    entrar_no_acesso_externo(page)
    preencher_processo_novo(page, TIPO_COM_DOCUMENTO_COMPLEMENTAR)
    anexar_documento_complementar(page)
    avisos_anteriores = contar_emails(ASSUNTO_DO_ROLLBACK)
    trocar_coluna(page.locator("#hdnDocComplementar"), COLUNA_DO_ARQUIVO_TEMPORARIO, "arquivo-apagado-pela-limpeza")
    page.locator("#Peticionar").first.click()

    with page.expect_event("dialog", timeout=60_000) as alerta:
        page.once("dialog", lambda dialogo: dialogo.accept())
        assinar_na_janela(page)

    assert alerta.value.message == MENSAGEM_DOS_ARQUIVOS_EXCLUIDOS
    expect(page.locator("iframe[name='modal-frame']")).to_have_count(0)
    expect(page).to_have_url(re.compile("acao=md_pet_usu_ext_cadastrar"))
    assert contar_emails(ASSUNTO_DO_ROLLBACK) == avisos_anteriores


# Módulo Peticionamento, RT-PET-022 (ADR-PET-010). Com o limite do PDF em 1 MB, gravado pelo administrador do SEI, o
# Documento Complementar de 1,5 MB é recusado ao clicar em Adicionar, com o nome e o tamanho na mensagem, antes de ser
# transferido, e não entra na lista.
def test_pdf_acima_do_limite_do_sei_e_recusado_antes_da_transferencia(page: Page, base_url: str) -> None:
    with limite_do_pdf(page, base_url, LIMITE_DO_PDF_EM_MB):
        entrar_no_acesso_externo(page)
        preencher_processo_novo(page, TIPO_COM_DOCUMENTO_COMPLEMENTAR)
        preencher_documento_complementar(page)
        mensagem, requisicoes = escolher_e_ler_recusa_por_tamanho(
            page,
            page.locator("#fileArquivoComplementar"),
            page.locator("#camposDigitalizadoComplementarBotao input[value='Adicionar']"),
            "anexo-e2e.pdf",
        )

    assert mensagem == 'O arquivo "anexo-e2e.pdf" tem 1,50 MB. O tamanho máximo permitido para arquivos PDF é 1 MB.'
    assert requisicoes == []
    expect(page.locator("#tbDocumentoComplementar")).not_to_contain_text("anexo-e2e.pdf")


# Módulo Peticionamento, RT-PET-022 (ADR-PET-010). Com o limite do módulo em 1 MB, abaixo do limite de 2 MB do PDF, o
# Documento Complementar de 3 MB recebe, ao clicar em Adicionar, a mensagem do limite do módulo, que é o limite que vale,
# antes de ser transferido, e não entra na lista.
def test_arquivo_acima_do_limite_do_modulo_recebe_a_mensagem_do_modulo_antes_da_transferencia(
    page: Page, base_url: str
) -> None:
    with limite_do_pdf(page, base_url, LIMITE_DO_PDF_ACIMA_DO_MODULO_EM_MB, LIMITE_DO_MODULO_EM_MB):
        entrar_no_acesso_externo(page)
        preencher_processo_novo(page, TIPO_COM_DOCUMENTO_COMPLEMENTAR)
        preencher_documento_complementar(page)
        mensagem, requisicoes = escolher_e_ler_recusa_por_tamanho(
            page,
            page.locator("#fileArquivoComplementar"),
            page.locator("#camposDigitalizadoComplementarBotao input[value='Adicionar']"),
            "anexo-e2e.pdf",
            conteudo=PDF_ACIMA_DOS_DOIS_LIMITES,
        )

    assert mensagem == (
        "Arquivo Complementar com tamanho maior que o permitido. \nTamanho do arquivo: 3.00Mb\nTamanho permitido: 1Mb"
    )
    assert requisicoes == []
    expect(page.locator("#tbDocumentoComplementar")).not_to_contain_text("anexo-e2e.pdf")


# Módulo Peticionamento, RT-PET-027. O Documento Complementar vazio, com marcação e "&" no nome, é recusado ao clicar em
# Adicionar, antes de ser transferido, sem nenhuma requisição ao servidor, com o nome sem "<", ">" e "&". Antes, o arquivo
# de 0 byte entrava na lista e só o SEI o recusava na conclusão, depois de criar o processo, o que acionava o rollback.
def test_arquivo_vazio_e_recusado_antes_da_transferencia(page: Page) -> None:
    entrar_no_acesso_externo(page)
    preencher_processo_novo(page, TIPO_COM_DOCUMENTO_COMPLEMENTAR)
    preencher_documento_complementar(page)

    mensagem, requisicoes = escolher_e_ler_recusa_por_tamanho(
        page,
        page.locator("#fileArquivoComplementar"),
        page.locator("#camposDigitalizadoComplementarBotao input[value='Adicionar']"),
        NOME_DO_ARQUIVO_VAZIO,
        conteudo=b"",
    )

    assert mensagem == RECUSA_DO_ARQUIVO_VAZIO
    assert requisicoes == []
    expect(page.locator("#tbDocumentoComplementar")).not_to_contain_text("vazio")


# Módulo Peticionamento, RT-PET-027. Com a verificação da tela anulada, como quando o JavaScript é contornado, o arquivo
# vazio é transferido, e o servidor o recusa no upload com a mesma mensagem e o mesmo tratamento do nome: o arquivo não
# entra na lista.
def test_arquivo_vazio_e_recusado_no_upload_sem_a_verificacao_da_tela(page: Page) -> None:
    entrar_no_acesso_externo(page)
    preencher_processo_novo(page, TIPO_COM_DOCUMENTO_COMPLEMENTAR)
    preencher_documento_complementar(page)

    mensagem, _ = escolher_e_ler_recusa_por_tamanho(
        page,
        page.locator("#fileArquivoComplementar"),
        page.locator("#camposDigitalizadoComplementarBotao input[value='Adicionar']"),
        NOME_DO_ARQUIVO_VAZIO,
        verificar_na_tela=False,
        conteudo=b"",
    )

    assert mensagem == RECUSA_DO_ARQUIVO_VAZIO
    expect(page.locator("#tbDocumentoComplementar")).not_to_contain_text("vazio")


# RF-PET-046: recusa o PDF de nome incompatível e aceita o mesmo tipo de arquivo com nome acentuado.
def test_nome_de_anexo_recusado_apos_upload_em_processo_novo(page: Page) -> None:
    entrar_no_acesso_externo(page)
    preencher_processo_novo(page, TIPO_COM_DOCUMENTO_COMPLEMENTAR)
    preencher_documento_complementar(page)
    campo = page.locator("#fileArquivoComplementar")
    adicao = page.locator("#camposDigitalizadoComplementarBotao input[value='Adicionar']")
    grade = page.locator("#tbDocumentoComplementar")

    conferir_recusa_de_nome_apos_upload(page, campo, adicao, grade)

    campo.set_input_files(files=[{"name": "anexo-Ação.pdf", "mimeType": "application/pdf", "buffer": PDF}])
    adicao.click()
    expect(grade).to_contain_text("anexo-Ação.pdf")


# RT-PET-029: a lista modificada depois de um upload válido recebe a crítica antes de abrir o processo.
def test_nome_de_anexo_recusado_na_conclusao_sem_rollback(page: Page) -> None:
    entrar_no_acesso_externo(page)
    preencher_processo_novo(page, TIPO_COM_DOCUMENTO_COMPLEMENTAR)
    anexar_documento_complementar(page)
    avisos_anteriores = contar_emails(ASSUNTO_DO_ROLLBACK)
    trocar_coluna(page.locator("#hdnDocComplementar"), 0, "anexo-&#10004;.pdf")

    page.locator("#Peticionar").first.click()
    assinatura = assinar_na_janela(page)

    expect(assinatura.locator("body")).to_contain_text("Nome do anexo possui caracteres especiais.", timeout=60_000)
    assert contar_emails(ASSUNTO_DO_ROLLBACK) == avisos_anteriores


# Módulo Peticionamento, RT-PET-040. O primeiro usuário externo do seed anexa um Documento Complementar. Em outra sessão, o
# segundo usuário externo pede a remoção do arquivo dele pelo nome do arquivo temporário e pelo mesmo nome com salto de
# pasta: nada é apagado, e a resposta é a do arquivo inexistente. Depois, o dono remove o próprio arquivo, que continuava na
# área temporária.
def test_remocao_de_upload_apaga_so_o_arquivo_da_propria_sessao(page: Page, browser: Browser, browser_context_args: dict) -> None:
    entrar_no_acesso_externo(page)
    abrir_processo_novo(page, TIPO_COM_DOCUMENTO_COMPLEMENTAR)
    anexar_documento_complementar(page)
    arquivo_temporario = ler_arquivo_temporario_do_complementar(page)

    contexto = browser.new_context(**browser_context_args)
    try:
        outra_sessao = contexto.new_page()
        entrar_no_acesso_externo(outra_sessao, SEGUNDO_USUARIO_EXTERNO)
        abrir_processo_novo(outra_sessao, TIPO_COM_DOCUMENTO_COMPLEMENTAR)
        respostas_da_outra_sessao = [remover_upload(outra_sessao, nome) for nome in (arquivo_temporario, "../temp/" + arquivo_temporario)]
    finally:
        contexto.close()

    assert all("<success>false</success>" in resposta for resposta in respostas_da_outra_sessao), respostas_da_outra_sessao
    resposta_do_dono = remover_upload(page, arquivo_temporario)
    assert "<success>true</success>" in resposta_do_dono, resposta_do_dono


# Módulo Peticionamento, RT-PET-042. O segundo usuário externo do seed anexa um Documento Complementar. Na sessão do primeiro,
# a lista de documentos passa a apontar para o arquivo temporário do segundo, que está na área temporária. A conclusão recusa
# o arquivo antes de abrir o processo, com a mensagem do arquivo indisponível, sem desfazimento nem aviso de rollback.
def test_conclusao_recusa_arquivo_enviado_por_outra_sessao_sem_rollback(page: Page, browser: Browser, browser_context_args: dict) -> None:
    contexto = browser.new_context(**browser_context_args)
    try:
        outra_sessao = contexto.new_page()
        entrar_no_acesso_externo(outra_sessao, SEGUNDO_USUARIO_EXTERNO)
        abrir_processo_novo(outra_sessao, TIPO_COM_DOCUMENTO_COMPLEMENTAR)
        anexar_documento_complementar(outra_sessao)
        arquivo_da_outra_sessao = ler_arquivo_temporario_do_complementar(outra_sessao)
    finally:
        contexto.close()

    entrar_no_acesso_externo(page)
    preencher_processo_novo(page, TIPO_COM_DOCUMENTO_COMPLEMENTAR)
    anexar_documento_complementar(page)
    avisos_anteriores = contar_emails(ASSUNTO_DO_ROLLBACK)
    trocar_coluna(page.locator("#hdnDocComplementar"), COLUNA_DO_ARQUIVO_TEMPORARIO, arquivo_da_outra_sessao)

    page.locator("#Peticionar").first.click()
    assinatura = assinar_na_janela(page)

    expect(assinatura.locator("body")).to_contain_text(MENSAGEM_DO_ARQUIVO_INDISPONIVEL, timeout=60_000)
    assert contar_emails(ASSUNTO_DO_ROLLBACK) == avisos_anteriores
