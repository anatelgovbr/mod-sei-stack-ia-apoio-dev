import re

from playwright.sync_api import Locator, Page, expect

from helpers.login import SENHA, entrar_no_sei
from helpers.peticionamento import (
    COMPLEMENTO_COLADO,
    LIMITE_DO_PDF_EM_MB,
    MENSAGEM_DO_CARACTERE_NAO_ACEITO,
    NOME_DO_ARQUIVO_VAZIO,
    PDF,
    RECUSA_DO_ARQUIVO_VAZIO,
    conferir_recusa_de_nome_apos_upload,
    escolher_e_ler_recusa_por_tamanho,
    limite_do_pdf,
    trocar_coluna,
)

TIPO_PROCESSO = "Acompanhamento Legislativo: Congresso Nacional"
ROTULO_CAMPO = "E2E Observacao"
TIPO_DOCUMENTO_FORMULARIO = "E2E Formulario Peticionamento Interno"
TERMO_BLOQUEADO = "innerHTML"
MENSAGEM_COMPLEMENTO = (
    "A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança "
    "no texto do campo Complemento do Tipo de Documento. Revise o que está inserindo e tente novamente."
)
MENSAGEM_ESPECIFICACAO = (
    "A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança "
    "no texto do campo Especificação. Revise o que está inserindo e tente novamente."
)
HTML_COM_TERMO_BLOQUEADO = b"<!DOCTYPE html><html><head><title>Anexo</title></head><body><p>Registro: innerHTML</p></body></html>"
COLUNA_DO_ARQUIVO_TEMPORARIO = 0
MENSAGEM_DO_ARQUIVO_INDISPONIVEL = "não está mais disponível. Remova a linha da lista e envie o arquivo novamente."
HTML_PERMITIDO = b"<!DOCTYPE html><html><head><title>Anexo</title></head><body><p>Texto sem problema.</p></body></html>"


# Módulo Peticionamento, Peticionamento Interno (ADR-PET-005). O usuário interno abre o tipo do seed, cujo Documento
# Principal é um formulário: cada entrada com termo da lista do nível B, o nível do SEI do e2e e de todos os ambientes da
# Anatel, é recusada antes de virar protocolo, e o formulário salvo entra na lista de documentos com o nome do tipo de
# documento. Nenhum teste abre processo.


def abrir_peticionamento_interno(page: Page) -> None:
    entrar_no_sei(page)
    # O core também tem um item "Iniciar Processo": o do módulo é localizado pela ação
    page.get_by_role("button", name="Peticionamento Interno", exact=True).click()
    page.locator("a[link='md_pet_pi_peticao_iniciar']").click()
    page.get_by_role("link", name=re.compile(re.escape(TIPO_PROCESSO))).click()
    expect(page).to_have_url(re.compile("acao=md_pet_pi_peticao_cadastrar"))


def abrir_formulario(page: Page) -> Page:
    with page.expect_popup() as janela_do_formulario:
        page.locator("#lblAbrirDocumentoJanela").click()
    return janela_do_formulario.value


def clicar_e_ler_alerta(pagina: Page, alvo: Locator) -> str:
    """Clica e devolve o texto do alerta, aberto depois do upload ou durante o próprio clique.

    O alerta é aceito no evento: quando ele abre durante o clique, como na validação síncrona da especificação, o clique
    só termina depois que o alerta é aceito.
    """
    with pagina.expect_event("dialog") as alerta:
        pagina.once("dialog", lambda dialogo: dialogo.accept())
        alvo.click()
    return alerta.value.message


# O campo de texto do formulário com termo bloqueado é recusado ao salvar, com o rótulo do campo na mensagem, e a janela do
# formulário continua aberta para correção. A validação aparece no quadro de mensagens da página, sem alerta.
def test_formulario_com_termo_bloqueado_e_recusado_ao_salvar(page: Page) -> None:
    abrir_peticionamento_interno(page)
    formulario = abrir_formulario(page)

    formulario.locator("input[id^='txtAtributo']").fill(TERMO_BLOQUEADO)
    formulario.locator("#sbmFormularioProcessar").first.click()

    expect(formulario.locator("#divInfraMensagens")).to_contain_text(
        f'no texto do campo "{ROTULO_CAMPO}". Revise o que está inserindo e tente novamente.'
    )
    assert not formulario.is_closed()


# O anexo HTML com termo bloqueado é recusado no upload e não entra na grade de Mais Anexos.
def test_anexo_html_com_termo_bloqueado_e_recusado_no_upload(page: Page) -> None:
    abrir_peticionamento_interno(page)
    page.locator("#selSerieMaisAnexos").select_option(index=1)
    page.locator("#txtComplementoMaisAnexos").fill("Anexo do teste e2e")
    # O rótulo da InfraPHP cobre o rádio e recebe o clique
    page.locator("label[for='rdFormatoMaisAnexosN']", has_text="Nato-digital").click()
    page.locator("#selNivelAcessoMaisAnexos").select_option(label="Público")

    page.locator("#filArquivoMaisAnexos").set_input_files(
        files=[{"name": "anexo-e2e.html", "mimeType": "text/html", "buffer": HTML_COM_TERMO_BLOQUEADO}]
    )
    mensagem = clicar_e_ler_alerta(page, page.locator("#btnAdicionarMaisAnexos"))

    assert mensagem == (
        "A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança "
        "no arquivo 'anexo-e2e.html'. Revise o que está inserindo e tente novamente."
    )
    expect(page.locator("#tblMaisAnexos")).not_to_contain_text("anexo-e2e.html")


def test_complemento_bloqueado_e_recusado_antes_do_conteudo_do_anexo(page: Page) -> None:
    abrir_peticionamento_interno(page)
    page.locator("#selSerieMaisAnexos").select_option(index=1)
    page.locator("#txtComplementoMaisAnexos").fill("texto com setRequestHeader problema")
    page.locator("label[for='rdFormatoMaisAnexosN']", has_text="Nato-digital").click()
    page.locator("#selNivelAcessoMaisAnexos").select_option(label="Público")
    page.locator("#filArquivoMaisAnexos").set_input_files(
        files=[{"name": "anexo-e2e.html", "mimeType": "text/html", "buffer": HTML_COM_TERMO_BLOQUEADO}]
    )

    mensagem = clicar_e_ler_alerta(page, page.locator("#btnAdicionarMaisAnexos"))

    assert mensagem == MENSAGEM_COMPLEMENTO
    expect(page.locator("#tblMaisAnexos")).not_to_contain_text("anexo-e2e.html")
    expect(page.locator("#txtComplementoMaisAnexos")).to_have_value("texto com setRequestHeader problema")


def test_upload_com_resposta_de_login_nao_entra_na_lista(page: Page) -> None:
    abrir_peticionamento_interno(page)
    page.locator("#selSerieMaisAnexos").select_option(index=1)
    page.locator("#txtComplementoMaisAnexos").fill("texto sem problema")
    page.locator("label[for='rdFormatoMaisAnexosN']", has_text="Nato-digital").click()
    page.locator("#selNivelAcessoMaisAnexos").select_option(label="Público")
    page.locator("#filArquivoMaisAnexos").set_input_files(
        files=[{"name": "anexo-e2e.html", "mimeType": "text/html", "buffer": HTML_PERMITIDO}]
    )
    page.route(
        "**/*acao=md_pet_pi_peticao_upload_anexo*",
        lambda route: route.fulfill(status=200, content_type="text/html", body="<html><body>login#x#x#1#x#</body></html>"),
    )

    mensagem = clicar_e_ler_alerta(page, page.locator("#btnAdicionarMaisAnexos"))

    assert mensagem == "Não foi possível adicionar o arquivo. Verifique a sessão e tente novamente."
    expect(page.locator("#tblMaisAnexos")).not_to_contain_text("anexo-e2e.html")


# O Documento Principal preenchido em formulário entra na lista de documentos com o nome do tipo de documento.
def test_formulario_salvo_entra_na_lista_com_o_nome_do_tipo_de_documento(page: Page) -> None:
    abrir_peticionamento_interno(page)
    formulario = abrir_formulario(page)
    formulario.locator("input[id^='txtAtributo']").fill("Texto comum do teste e2e")
    with formulario.expect_event("close"):
        formulario.locator("#sbmFormularioProcessar").first.click()

    page.locator("#btnAdicionarDocPrinc").click()

    expect(page.locator("#tblDocPrincipal")).to_contain_text(TIPO_DOCUMENTO_FORMULARIO)


# A especificação com termo bloqueado é recusada antes da janela de assinatura.
def test_especificacao_com_termo_bloqueado_e_recusada_antes_da_assinatura(page: Page) -> None:
    abrir_peticionamento_interno(page)
    page.locator("#txtEspecificacao").fill("texto com setRequestHeader problema")

    mensagem = clicar_e_ler_alerta(page, page.locator("#btnPeticionar").first)

    assert mensagem == MENSAGEM_ESPECIFICACAO
    assert page.locator("iframe[name='modal-frame']").count() == 0
    expect(page.locator("#txtEspecificacao")).to_have_value("texto com setRequestHeader problema")
    expect(page).to_have_url(re.compile("acao=md_pet_pi_peticao_cadastrar"))


# Módulo Peticionamento, Peticionamento Interno, RT-PET-022 (ADR-PET-010). Com o limite do PDF em 1 MB, gravado pelo
# administrador do SEI, o anexo de 1,5 MB é recusado ao clicar em Adicionar, com o nome e o tamanho na mensagem, antes de
# ser transferido, e não entra na lista.
# Preenche o anexo do Peticionamento Interno até a escolha do arquivo.
def preencher_anexo_ate_o_arquivo(page: Page) -> None:
    page.locator("#selSerieMaisAnexos").select_option(index=1)
    page.locator("#txtComplementoMaisAnexos").fill("Anexo do teste e2e")
    # O rótulo da InfraPHP cobre o rádio e recebe o clique
    page.locator("label[for='rdFormatoMaisAnexosN']", has_text="Nato-digital").click()
    page.locator("#selNivelAcessoMaisAnexos").select_option(label="Público")


def test_anexo_acima_do_limite_do_sei_e_recusado_antes_da_transferencia(page: Page, base_url: str) -> None:
    with limite_do_pdf(page, base_url, LIMITE_DO_PDF_EM_MB):
        abrir_peticionamento_interno(page)
        preencher_anexo_ate_o_arquivo(page)
        mensagem, requisicoes = escolher_e_ler_recusa_por_tamanho(
            page, page.locator("#filArquivoMaisAnexos"), page.locator("#btnAdicionarMaisAnexos"), "anexo-e2e.pdf"
        )

    assert mensagem == 'O arquivo "anexo-e2e.pdf" tem 1,50 MB. O tamanho máximo permitido para arquivos PDF é 1 MB.'
    assert requisicoes == []
    expect(page.locator("#tblMaisAnexos")).not_to_contain_text("anexo-e2e.pdf")


# Módulo Peticionamento, Peticionamento Interno, RT-PET-022 (ADR-PET-010). Com a verificação da tela e a validação de
# extensão da própria tela anuladas, como quando o JavaScript é contornado, o anexo de 1,5 MB é transferido, e o upload do
# Peticionamento Interno o recusa com a mesma mensagem: o arquivo não entra na lista.
def test_anexo_acima_do_limite_do_sei_e_recusado_no_upload_sem_a_verificacao_da_tela(page: Page, base_url: str) -> None:
    with limite_do_pdf(page, base_url, LIMITE_DO_PDF_EM_MB):
        abrir_peticionamento_interno(page)
        preencher_anexo_ate_o_arquivo(page)
        page.evaluate("() => { window.validarArquivoSelecionado = function () { return true; }; }")
        mensagem, requisicoes = escolher_e_ler_recusa_por_tamanho(
            page,
            page.locator("#filArquivoMaisAnexos"),
            page.locator("#btnAdicionarMaisAnexos"),
            "anexo-e2e.pdf",
            verificar_na_tela=False,
        )

    assert mensagem == 'O arquivo "anexo-e2e.pdf" tem 1,50 MB. O tamanho máximo permitido para arquivos PDF é 1 MB.'
    assert len(requisicoes) == 1
    expect(page.locator("#tblMaisAnexos")).not_to_contain_text("anexo-e2e.pdf")


# Módulo Peticionamento, RT-PET-024 e RT-PET-027. Ao clicar em Adicionar, antes da transferência e sem nenhuma requisição
# ao servidor, a tela recusa o Complemento colado com caractere que o SEI não aceita e, com o Complemento digitado, o arquivo
# vazio, com o nome sem "<", ">" e "&". Nos dois casos o documento não entra na lista.
def test_complemento_com_caractere_nao_aceito_e_arquivo_vazio_sao_recusados_ao_adicionar(page: Page) -> None:
    abrir_peticionamento_interno(page)
    preencher_anexo_ate_o_arquivo(page)
    complemento = page.locator("#txtComplementoMaisAnexos")
    complemento.fill("")
    complemento.click()
    page.keyboard.insert_text(COMPLEMENTO_COLADO)

    recusa_do_complemento, requisicoes_do_complemento = escolher_e_ler_recusa_por_tamanho(
        page, page.locator("#filArquivoMaisAnexos"), page.locator("#btnAdicionarMaisAnexos"), "anexo-e2e.pdf", conteudo=PDF
    )
    complemento.fill("Anexo do teste e2e")
    recusa_do_vazio, requisicoes_do_vazio = escolher_e_ler_recusa_por_tamanho(
        page, page.locator("#filArquivoMaisAnexos"), page.locator("#btnAdicionarMaisAnexos"), NOME_DO_ARQUIVO_VAZIO, conteudo=b""
    )

    assert [recusa_do_complemento, recusa_do_vazio] == [MENSAGEM_DO_CARACTERE_NAO_ACEITO, RECUSA_DO_ARQUIVO_VAZIO]
    assert requisicoes_do_complemento + requisicoes_do_vazio == []
    expect(page.locator("#tblMaisAnexos")).not_to_contain_text(".pdf")



# Módulo Peticionamento, Peticionamento Interno. O arquivo do anexo some da área temporária antes da conclusão, como na
# limpeza periódica do SEI. A montagem dos documentos recusa a conclusão antes de abrir o processo, com a mensagem que pede
# para remover a linha e enviar o arquivo de novo, e a tela continua no cadastro.
def test_arquivo_que_some_da_area_temporaria_e_recusado_antes_de_abrir_o_processo(page: Page) -> None:
    abrir_peticionamento_interno(page)
    page.locator("#txtEspecificacao").fill("Peticionamento interno do teste e2e")
    formulario = abrir_formulario(page)
    formulario.locator("input[id^='txtAtributo']").fill("Texto comum do teste e2e")
    with formulario.expect_event("close"):
        formulario.locator("#sbmFormularioProcessar").first.click()
    page.locator("#btnAdicionarDocPrinc").click()
    preencher_anexo_ate_o_arquivo(page)
    page.locator("#filArquivoMaisAnexos").set_input_files(
        files=[{"name": "anexo-e2e.pdf", "mimeType": "application/pdf", "buffer": PDF}]
    )
    page.locator("#btnAdicionarMaisAnexos").click()
    expect(page.locator("#tblMaisAnexos")).to_contain_text("anexo-e2e.pdf")
    trocar_coluna(page.locator("#hdnMaisAnexos"), COLUNA_DO_ARQUIVO_TEMPORARIO, "arquivo-apagado-pela-limpeza")

    page.locator("#btnPeticionar").first.click()
    confirmacao = page.frame_locator("iframe[name='modal-frame']")
    confirmacao.locator("#selCargoFuncao").select_option(index=1)
    confirmacao.locator("#pwdSenha").fill(SENHA)
    confirmacao.locator("#btnConfirmar").click()

    expect(page.locator("#divInfraMensagens")).to_contain_text(MENSAGEM_DO_ARQUIVO_INDISPONIVEL, timeout=60_000)
    expect(page).to_have_url(re.compile("acao=md_pet_pi_peticao_cadastrar"))


# RF-PET-047: o upload completa e a interface mantém o arquivo fora de Mais Anexos.
def test_nome_de_anexo_recusado_apos_upload_no_peticionamento_interno(page: Page) -> None:
    abrir_peticionamento_interno(page)
    expect(page.locator("#ifrfrmMdPetPiMaisAnexos")).to_be_attached()
    preencher_anexo_ate_o_arquivo(page)

    conferir_recusa_de_nome_apos_upload(
        page, page.locator("#filArquivoMaisAnexos"), page.locator("#btnAdicionarMaisAnexos"), page.locator("#tblMaisAnexos")
    )
