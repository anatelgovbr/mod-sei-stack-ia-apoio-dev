import re

from playwright.sync_api import FrameLocator, Page, expect

from helpers.email import contar_emails, ler_email
from helpers.login import entrar_no_acesso_externo, entrar_no_sei
from helpers.peticionamento import (
    COMPLEMENTO_COLADO,
    MENSAGEM_DO_CARACTERE_NAO_ACEITO,
    NOME_DO_ARQUIVO_VAZIO,
    RECUSA_DO_ARQUIVO_VAZIO,
    MENSAGEM_DO_ARQUIVO_INDISPONIVEL,
    ADMINISTRADOR_DO_SEI,
    LIMITE_DO_PDF_EM_MB,
    PDF,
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

TIPO_COM_CRITERIO_PROPRIO = "Acompanhamento Legislativo: Senado Federal"
TIPO_SEM_CRITERIO_PROPRIO = "Acompanhamento Legislativo: Câmara dos Deputados"
MARCACAO = "<img src=x onerror=alert(1)>"
COLUNA_DO_TIPO_DE_DOCUMENTO = 1
COLUNA_DO_ARQUIVO_TEMPORARIO = 7
ASSUNTO_DO_ROLLBACK = "SEI Peticionamento: rollback acionado (Peticionamento Intercorrente)"
MENSAGEM_DA_FALHA = (
    "Não foi possível concluir o Peticionamento Intercorrente, e nenhum documento foi incluído. Tente novamente. "
    "Se o erro continuar, entre em contato com a gestão do SEI deste órgão."
)


# Peticiona processo novo no tipo informado e devolve o número do processo, lido na lista de recibos.
def peticionar_processo_novo(page: Page, tipo_processo: str) -> str:
    page.get_by_role("button", name="Peticionamento", exact=True).click()
    page.get_by_role("link", name="Processo Novo", exact=True).click()
    page.get_by_role("link", name=tipo_processo, exact=True).click()
    expect(page).to_have_url(re.compile("acao=md_pet_usu_ext_cadastrar"))

    page.locator("#txtEspecificacao").fill("Peticionamento do teste e2e do Intercorrente")
    with page.expect_popup() as janela_do_editor:
        page.get_by_text("clique aqui para editar").click()
    editor = janela_do_editor.value
    editor.get_by_role("button", name="Salvar").click()
    expect(editor).to_have_url(re.compile("acao_origem=md_pet_editor_montar"))
    editor.close()

    return assinar_e_ler_processo_do_recibo(page, "Processo Novo")


# Preenche o Intercorrente do processo informado, com um documento PDF, sem assinar.
# Abre o Intercorrente no processo informado e preenche o documento até a escolha do arquivo.
def preencher_ate_o_arquivo(page: Page, numero_processo: str, complemento: str = "do teste e2e") -> None:
    page.get_by_role("button", name="Peticionamento", exact=True).click()
    page.get_by_role("link", name="Intercorrente", exact=True).click()
    expect(page).to_have_url(re.compile("acao=md_pet_intercorrente_usu_ext_cadastrar"))

    page.locator("#txtNumeroProcesso").fill(numero_processo)
    page.locator("#btnValidar").click()
    page.locator("#btnAdicionar").click()
    expect(page.locator("#tbProcesso")).to_contain_text(numero_processo)

    page.locator("#selTipoDocumento").select_option(index=1)
    page.locator("#txtComplementoTipoDocumento").fill(complemento)
    page.locator("#selNivelAcesso").select_option(label="Público")
    # O rótulo da InfraPHP cobre o rádio e recebe o clique
    page.locator("label[for='rdoNatoDigital']", has_text="Nato-digital").click()


def preencher_intercorrente(page: Page, numero_processo: str, complemento: str = "do teste e2e") -> None:
    preencher_ate_o_arquivo(page, numero_processo, complemento)
    page.locator("#fileArquivo").set_input_files(
        files=[{"name": "intercorrente-e2e.pdf", "mimeType": "application/pdf", "buffer": PDF}]
    )
    page.locator("input[value='Adicionar'][onclick='adicionarDocumento()']").click()
    expect(page.locator("#tbDocumento")).to_contain_text("intercorrente-e2e.pdf")


# Peticiona Intercorrente no processo informado, com um documento PDF, e devolve o número do processo do recibo.
def peticionar_intercorrente(page: Page, numero_processo: str, complemento: str = "do teste e2e") -> str:
    preencher_intercorrente(page, numero_processo, complemento)
    return assinar_e_ler_processo_do_recibo(page, "Intercorrente")


# Abre a janela de assinatura e assina com o cargo e a senha do usuário externo.
def assinar(page: Page) -> FrameLocator:
    page.locator("#Peticionar").first.click()
    return assinar_na_janela(page)


# Assina e lê, no recibo mais recente, o número do processo.
def assinar_e_ler_processo_do_recibo(page: Page, tipo_peticionamento: str) -> str:
    assinar(page)
    return ler_processo_do_recibo(page, tipo_peticionamento)


# Módulo Peticionamento. No tipo com critério próprio para o Intercorrente, os documentos entram no processo indicado.
# Cria processos, que ficam no banco do e2e até o reset do fim da rodada: o usuário externo não exclui processo.
def test_intercorrente_no_tipo_com_criterio_proprio_entra_no_processo_indicado(page: Page) -> None:
    entrar_no_acesso_externo(page)
    numero_processo = peticionar_processo_novo(page, TIPO_COM_CRITERIO_PROPRIO)

    numero_processo_do_recibo = peticionar_intercorrente(page, numero_processo)

    assert numero_processo_do_recibo == numero_processo


# Módulo Peticionamento. No tipo sem critério próprio vale o critério padrão, que abre um processo relacionado ao indicado.
# Cria processos, que ficam no banco do e2e até o reset do fim da rodada: o usuário externo não exclui processo.
def test_intercorrente_no_tipo_sem_criterio_proprio_abre_processo_relacionado(page: Page) -> None:
    entrar_no_acesso_externo(page)
    numero_processo = peticionar_processo_novo(page, TIPO_SEM_CRITERIO_PROPRIO)

    numero_processo_do_recibo = peticionar_intercorrente(page, numero_processo)

    assert numero_processo_do_recibo != numero_processo


# Módulo Peticionamento, RT-PET-017. O nível B, do SEI do e2e, não acusa a marcação do complemento: ela chega ao recibo que
# o usuário interno abre e deve aparecer como texto, sem executar.
# Cria processos, que ficam no banco do e2e até o reset do fim da rodada: o usuário externo não exclui processo.
def test_complemento_com_marcacao_aparece_como_texto_no_recibo_do_usuario_interno(page: Page, base_url: str) -> None:
    entrar_no_acesso_externo(page)
    numero_processo = peticionar_processo_novo(page, TIPO_COM_CRITERIO_PROPRIO)
    peticionar_intercorrente(page, numero_processo, MARCACAO)
    contexto_interno = page.context.browser.new_context(base_url=base_url)
    usuario_interno = contexto_interno.new_page()
    alertas: list[str] = []
    usuario_interno.on("dialog", lambda alerta: (alertas.append(alerta.message), alerta.accept()))
    entrar_no_sei(usuario_interno)

    usuario_interno.locator("#txtPesquisaRapida").fill(numero_processo)
    usuario_interno.locator("#txtPesquisaRapida").press("Enter")
    usuario_interno.frame_locator("#ifrArvore").locator("a:visible", has_text="Recibo").last.click()

    recibo = usuario_interno.frame_locator("#ifrConteudoVisualizacao").frame_locator("#ifrVisualizacao")
    expect(recibo.locator("body")).to_contain_text(MARCACAO)
    expect(recibo.locator("img[src='x']")).to_have_count(0)
    assert alertas == []
    contexto_interno.close()


# Módulo Peticionamento, RT-PET-019 e RT-PET-021. O tipo de documento inexistente passa pela tela e só o core recusa, na
# etapa 2: é uma falha técnica real, que aciona o desfazimento. A tela mostra o resultado sem texto técnico, o administrador
# do SEI recebe o aviso, com o processo, o motivo informado ao usuário e o erro técnico, sem a trilha (ADR-PET-009), e a
# nova tentativa no mesmo modal conclui o peticionamento.
# Cria processos, que ficam no banco do e2e até o reset do fim da rodada: o usuário externo não exclui processo.
def test_falha_na_conclusao_mostra_a_mensagem_avisa_o_administrador_e_a_nova_tentativa_conclui(page: Page) -> None:
    entrar_no_acesso_externo(page)
    numero_processo = peticionar_processo_novo(page, TIPO_COM_CRITERIO_PROPRIO)
    preencher_intercorrente(page, numero_processo)
    documentos_validos = trocar_coluna(page.locator("#hdnTbDocumento"), COLUNA_DO_TIPO_DE_DOCUMENTO, TIPO_DE_DOCUMENTO_INEXISTENTE)

    assinatura = assinar(page)

    expect(assinatura.locator("body")).to_contain_text(MENSAGEM_DA_FALHA, timeout=60_000)
    expect(assinatura.locator("body")).not_to_contain_text("999999")
    email = ler_email(ASSUNTO_DO_ROLLBACK)
    assert email["para"] == [ADMINISTRADOR_DO_SEI]
    assert f"processo {numero_processo}" in email["corpo"]
    assert "Rastreio: pet=" in email["corpo"]
    assert f"Motivo: {MENSAGEM_DA_FALHA}" in email["corpo"]
    assert "Erro técnico: " in email["corpo"]
    assert "Trilha de Processamento" not in email["corpo"]

    # A janela de assinatura copia a lista de documentos ao abrir: a correção entra na cópia dela
    definir_lista(assinatura.locator("#hdnTbDocumento"), documentos_validos)
    assinar_de_novo(assinatura)

    assert ler_processo_do_recibo(page, "Intercorrente") == numero_processo


# Módulo Peticionamento, RT-PET-026. O arquivo carregado some da área temporária antes da conclusão, como quando a limpeza
# programada roda com a tela aberta: a conclusão recusa antes de gravar, com a mensagem que orienta a repetir o
# procedimento, sem incluir documento e sem acionar o rollback.
# Cria um processo, que fica no banco do e2e até o reset do fim da rodada: o usuário externo não exclui processo.
def test_arquivo_que_some_da_area_temporaria_e_recusado_antes_de_gravar_sem_rollback(page: Page) -> None:
    entrar_no_acesso_externo(page)
    numero_processo = peticionar_processo_novo(page, TIPO_COM_CRITERIO_PROPRIO)
    preencher_intercorrente(page, numero_processo)
    avisos_anteriores = contar_emails(ASSUNTO_DO_ROLLBACK)
    trocar_coluna(page.locator("#hdnTbDocumento"), COLUNA_DO_ARQUIVO_TEMPORARIO, "arquivo-apagado-pela-limpeza")

    assinatura = assinar(page)

    expect(assinatura.locator("body")).to_contain_text(MENSAGEM_DO_ARQUIVO_INDISPONIVEL, timeout=60_000)
    expect(assinatura.locator("body")).not_to_contain_text(MENSAGEM_DA_FALHA)
    assert contar_emails(ASSUNTO_DO_ROLLBACK) == avisos_anteriores


# Módulo Peticionamento, RT-PET-018, RT-PET-019 e RT-PET-021. No tipo sem critério próprio, a etapa 1 confirma um processo
# relacionado novo, e a recusa do core na etapa 2 obriga o desfazimento a excluir esse processo. O usuário interno não o acha,
# o processo indicado continua e a nova tentativa na mesma janela conclui em outro processo relacionado.
# Cria processos, que ficam no banco do e2e até o reset do fim da rodada: o usuário externo não exclui processo.
def test_falha_no_processo_relacionado_exclui_o_processo_novo_e_a_nova_tentativa_conclui(page: Page, base_url: str) -> None:
    entrar_no_acesso_externo(page)
    numero_processo = peticionar_processo_novo(page, TIPO_SEM_CRITERIO_PROPRIO)
    preencher_intercorrente(page, numero_processo)
    documentos_validos = trocar_coluna(page.locator("#hdnTbDocumento"), COLUNA_DO_TIPO_DE_DOCUMENTO, TIPO_DE_DOCUMENTO_INEXISTENTE)

    assinatura = assinar(page)

    expect(assinatura.locator("body")).to_contain_text(MENSAGEM_DA_FALHA, timeout=60_000)
    processo_desfeito = ler_processo_do_aviso_de_rollback("Peticionamento Intercorrente", MENSAGEM_DA_FALHA)
    assert processo_desfeito != numero_processo
    conferir_que_o_processo_nao_existe(page, base_url, processo_desfeito)

    definir_lista(assinatura.locator("#hdnTbDocumento"), documentos_validos)
    assinar_de_novo(assinatura)

    assert ler_processo_do_recibo(page, "Intercorrente") not in (numero_processo, processo_desfeito)


# Módulo Peticionamento, RT-PET-022 (ADR-PET-010). Com o limite do PDF em 1 MB, gravado pelo administrador do SEI, o
# documento de 1,5 MB é recusado ao clicar em Adicionar, com o nome e o tamanho na mensagem, antes de ser transferido, e
# não entra na lista.
# Cria um processo, que fica no banco do e2e até o reset do fim da rodada: o usuário externo não exclui processo.
def test_pdf_acima_do_limite_do_sei_e_recusado_antes_da_transferencia(page: Page, base_url: str) -> None:
    entrar_no_acesso_externo(page)
    numero_processo = peticionar_processo_novo(page, TIPO_COM_CRITERIO_PROPRIO)

    with limite_do_pdf(page, base_url, LIMITE_DO_PDF_EM_MB):
        preencher_ate_o_arquivo(page, numero_processo)
        mensagem, requisicoes = escolher_e_ler_recusa_por_tamanho(
            page,
            page.locator("#fileArquivo"),
            page.locator("input[value='Adicionar'][onclick='adicionarDocumento()']"),
            "intercorrente-e2e.pdf",
        )

    assert mensagem == 'O arquivo "intercorrente-e2e.pdf" tem 1,50 MB. O tamanho máximo permitido para arquivos PDF é 1 MB.'
    assert requisicoes == []
    expect(page.locator("#tbDocumento")).not_to_contain_text("intercorrente-e2e.pdf")


# Módulo Peticionamento, RT-PET-024 e RT-PET-027. Ao clicar em Adicionar, antes da transferência e sem nenhuma requisição
# ao servidor, a tela recusa o Complemento colado com caractere que o SEI não aceita e, com o Complemento digitado, o arquivo
# vazio, com o nome sem "<", ">" e "&". Nos dois casos o documento não entra na lista.
# Cria um processo, que fica no banco do e2e até o reset do fim da rodada: o usuário externo não exclui processo.
def test_complemento_com_caractere_nao_aceito_e_arquivo_vazio_sao_recusados_ao_adicionar(page: Page) -> None:
    entrar_no_acesso_externo(page)
    numero_processo = peticionar_processo_novo(page, TIPO_COM_CRITERIO_PROPRIO)
    preencher_ate_o_arquivo(page, numero_processo, COMPLEMENTO_COLADO)
    botao_adicionar = page.locator("input[value='Adicionar'][onclick='adicionarDocumento()']")

    recusa_do_complemento, requisicoes_do_complemento = escolher_e_ler_recusa_por_tamanho(
        page, page.locator("#fileArquivo"), botao_adicionar, "intercorrente-e2e.pdf", conteudo=PDF
    )
    page.locator("#txtComplementoTipoDocumento").fill("do teste e2e")
    recusa_do_vazio, requisicoes_do_vazio = escolher_e_ler_recusa_por_tamanho(
        page, page.locator("#fileArquivo"), botao_adicionar, NOME_DO_ARQUIVO_VAZIO, conteudo=b""
    )

    assert [recusa_do_complemento, recusa_do_vazio] == [MENSAGEM_DO_CARACTERE_NAO_ACEITO, RECUSA_DO_ARQUIVO_VAZIO]
    assert requisicoes_do_complemento + requisicoes_do_vazio == []
    expect(page.locator("#tbDocumento")).not_to_contain_text(".pdf")


# RF-PET-046: o documento é recusado na grade do Intercorrente.
def test_nome_de_anexo_recusado_apos_upload_no_intercorrente(page: Page) -> None:
    entrar_no_acesso_externo(page)
    numero_processo = peticionar_processo_novo(page, TIPO_COM_CRITERIO_PROPRIO)
    preencher_ate_o_arquivo(page, numero_processo)

    conferir_recusa_de_nome_apos_upload(
        page, page.locator("#fileArquivo"), page.locator("input[value='Adicionar'][onclick='adicionarDocumento()']"),
        page.locator("#tbDocumento"),
    )
