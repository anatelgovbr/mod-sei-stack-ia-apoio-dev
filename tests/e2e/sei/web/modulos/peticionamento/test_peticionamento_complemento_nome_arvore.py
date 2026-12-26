import json
import re
import time
from urllib.request import urlopen

from playwright.sync_api import Locator, Page, expect

from helpers.email import SERVIDOR_DE_EMAIL
from helpers.login import entrar_no_acesso_externo
from helpers.peticionamento import (
    COMPLEMENTO_COLADO,
    COMPLEMENTO_DIGITADO,
    MENSAGEM_DO_CARACTERE_NAO_ACEITO,
    PAUSA_PARA_ASSISTIR,
    PDF,
    assinar_na_janela,
    ler_processo_do_recibo,
    trocar_coluna,
)

TIPO_COM_DOCUMENTO_COMPLEMENTAR = "Acompanhamento Legislativo: Câmara dos Deputados"
ASSUNTO_DO_AVISO = "SEI Peticionamento: rollback acionado (Peticionamento de Processo Novo)"
LIMITE_DO_CAMPO_NA_TELA = 40
COLUNA_DO_COMPLEMENTO = 10
# Aspas curvas e travessão curto, como o Word escreve: caracteres acima de 255 que o Windows-1252 tem e que o navegador
# envia como byte, sem sequência &#NNN;.
COMPLEMENTO_DO_WORD = "Ata “AGE 2026” – alteração contratual"
# Referência numérica digitada como texto: chega ao servidor igual à que o navegador gera para o caractere fora da codificação.
COMPLEMENTO_COM_REFERENCIA_DIGITADA = "Nota de &#8364; 2026"


# Identificadores dos avisos de rollback que já estão no servidor de e-mail de teste. Os testes leem depois do login: logo
# depois de o ambiente subir, o nome do servidor de e-mail ainda pode não resolver.
def listar_avisos_de_rollback() -> list[int]:
    with urlopen(f"{SERVIDOR_DE_EMAIL}/messages") as resposta:
        return [mensagem["id"] for mensagem in json.load(resposta) if mensagem["subject"] == ASSUNTO_DO_AVISO]


# No make assistir_testes_e2e, mostra na página, durante a pausa, o alerta que o Playwright capturou: o navegador controlado
# pelo Playwright não desenha a janela do alerta.
def mostrar_alerta_capturado(page: Page, origem: str, mensagem: str) -> None:
    if not PAUSA_PARA_ASSISTIR:
        return
    page.evaluate(
        """([origem, mensagem]) => {
            const quadro = document.createElement('div');
            quadro.id = 'e2eAlertaCapturado';
            quadro.style.cssText = 'position:fixed;top:30%;left:10%;right:10%;z-index:99999;padding:24px;'
                + 'background:#fff3cd;border:3px solid #b45309;font:18px sans-serif;color:#000';
            const titulo = document.createElement('strong');
            titulo.textContent = 'Alerta capturado pelo teste: ' + origem;
            const texto = document.createElement('p');
            texto.textContent = mensagem;
            quadro.append(titulo, texto);
            document.body.append(quadro);
        }""",
        [origem, mensagem],
    )
    time.sleep(PAUSA_PARA_ASSISTIR)
    page.evaluate("() => document.getElementById('e2eAlertaCapturado').remove()")


# Clica e devolve o texto do alerta, que é aceito no evento.
def clicar_e_ler_alerta(page: Page, alvo: Locator, origem: str) -> str:
    with page.expect_event("dialog") as alerta:
        page.once("dialog", lambda dialogo: dialogo.accept())
        alvo.click()
    mostrar_alerta_capturado(page, origem, alerta.value.message)
    return alerta.value.message


# Abre o Processo Novo do tipo com Documento Complementar e salva o Documento Principal do editor.
def abrir_processo_novo(page: Page) -> None:
    entrar_no_acesso_externo(page)
    page.get_by_role("button", name="Peticionamento", exact=True).click()
    page.get_by_role("link", name="Processo Novo", exact=True).click()
    page.get_by_role("link", name=TIPO_COM_DOCUMENTO_COMPLEMENTAR, exact=True).click()
    expect(page).to_have_url(re.compile("acao=md_pet_usu_ext_cadastrar"))

    page.locator("#txtEspecificacao").fill("Peticionamento do teste e2e")
    with page.expect_popup() as janela_do_editor:
        page.get_by_text("clique aqui para editar").click()
    editor = janela_do_editor.value
    editor.get_by_role("button", name="Salvar").click()
    expect(editor).to_have_url(re.compile("acao_origem=md_pet_editor_montar"))
    editor.close()


# Escolhe o tipo e insere o Complemento de uma vez no campo, como na colagem, para o limite de caracteres da tela valer. O
# cursor fica no campo.
def informar_complemento(page: Page, complemento: str) -> None:
    page.locator("#tipoDocumentoComplementar").select_option(index=1)
    page.locator("#complementoComplementar").fill("")
    page.locator("#complementoComplementar").click()
    page.keyboard.insert_text(complemento)


# Sai do Complemento pelo formato do documento e escolhe o arquivo.
def escolher_formato_e_arquivo(page: Page) -> Locator:
    # O rótulo da InfraPHP cobre o rádio e recebe o clique
    rotulo_do_formato = page.locator("label[for='rdNato3_1']").last
    rotulo_do_formato.click()
    page.locator("#fileArquivoComplementar").set_input_files(
        files=[{"name": "anexo-e2e.pdf", "mimeType": "application/pdf", "buffer": PDF}]
    )
    return page.locator("#camposDigitalizadoComplementarBotao input[value='Adicionar']")


# Módulo Peticionamento, RT-PET-024. O Complemento colado de PDF cabe no campo de 40 caracteres da tela. Ao clicar em
# Adicionar, o navegador recusa antes do upload, sem requisição ao servidor, e o documento não entra na lista. Com a
# verificação da tela contornada, o upload recusa com a mesma mensagem. O texto
# digitado com aspas curvas e travessão curto do Word entra na lista e o peticionamento conclui com recibo, sem aviso de
# rollback.
# Cria um processo, que fica no banco do e2e até o reset do fim da rodada: o usuário externo não exclui processo.
def test_complemento_colado_com_caractere_nao_aceito_e_recusado_ao_adicionar(page: Page) -> None:
    abrir_processo_novo(page)
    avisos_anteriores = listar_avisos_de_rollback()
    informar_complemento(page, COMPLEMENTO_COLADO)
    expect(page.locator("#complementoComplementar")).to_have_value(COMPLEMENTO_COLADO)
    assert len(COMPLEMENTO_COLADO) == LIMITE_DO_CAMPO_NA_TELA
    botao_adicionar = escolher_formato_e_arquivo(page)

    requisicoes: list[str] = []

    def registrar_requisicao(requisicao) -> None:
        if requisicao.method == "POST":
            requisicoes.append(requisicao.url)

    page.on("request", registrar_requisicao)
    alerta_da_tela = clicar_e_ler_alerta(page, botao_adicionar, "JavaScript, ao clicar em Adicionar, sem consultar o servidor")
    page.remove_listener("request", registrar_requisicao)

    assert alerta_da_tela == MENSAGEM_DO_CARACTERE_NAO_ACEITO
    assert requisicoes == []
    expect(page.locator("#complementoComplementar")).to_be_focused()
    expect(page.locator("#tbDocumentoComplementar")).not_to_contain_text("anexo-e2e.pdf")

    page.evaluate(
        """() => {
            window.e2eVerificacaoDaTela = window.mdPetValidarCaracteresComplemento;
            window.mdPetValidarCaracteresComplemento = function () { return true; };
        }"""
    )
    assert clicar_e_ler_alerta(page, botao_adicionar, "servidor, no upload, com a verificação da tela contornada") == MENSAGEM_DO_CARACTERE_NAO_ACEITO
    expect(page.locator("#tbDocumentoComplementar")).not_to_contain_text("anexo-e2e.pdf")
    page.evaluate("() => { window.mdPetValidarCaracteresComplemento = window.e2eVerificacaoDaTela; }")

    alertas: list[str] = []
    page.on("dialog", lambda dialogo: (alertas.append(dialogo.message), dialogo.accept()))
    informar_complemento(page, COMPLEMENTO_DO_WORD)
    escolher_formato_e_arquivo(page).click()
    expect(page.locator("#tbDocumentoComplementar")).to_contain_text("anexo-e2e.pdf")
    assert alertas == []
    page.locator("#Peticionar").first.click()
    assinar_na_janela(page)

    ler_processo_do_recibo(page, "Processo Novo")
    assert listar_avisos_de_rollback() == avisos_anteriores


# Módulo Peticionamento, RT-PET-024. O Complemento trocado na lista depois do upload, sem passar pelo campo da tela, é
# recusado na assinatura com a mesma mensagem, antes de o processo ser aberto: nenhum aviso de rollback é enviado.
def test_complemento_trocado_depois_do_upload_e_recusado_antes_de_abrir_o_processo(page: Page) -> None:
    abrir_processo_novo(page)
    avisos_anteriores = listar_avisos_de_rollback()
    informar_complemento(page, COMPLEMENTO_DIGITADO)
    escolher_formato_e_arquivo(page).click()
    expect(page.locator("#tbDocumentoComplementar")).to_contain_text("anexo-e2e.pdf")
    trocar_coluna(page.locator("#hdnDocComplementar"), COLUNA_DO_COMPLEMENTO, COMPLEMENTO_COLADO)

    page.locator("#Peticionar").first.click()
    assinatura = assinar_na_janela(page)

    expect(assinatura.locator("body")).to_contain_text(MENSAGEM_DO_CARACTERE_NAO_ACEITO, timeout=60_000)
    time.sleep(PAUSA_PARA_ASSISTIR)
    assert listar_avisos_de_rollback() == avisos_anteriores


# Módulo Peticionamento, RT-PET-024. O Complemento com a referência numérica &#8364; digitada como texto é recusado ao clicar
# em Adicionar, com a mesma mensagem do servidor, antes do upload e sem requisição ao servidor, e o documento não entra na lista.
def test_referencia_numerica_digitada_no_complemento_e_recusada_ao_adicionar(page: Page) -> None:
    abrir_processo_novo(page)
    informar_complemento(page, COMPLEMENTO_COM_REFERENCIA_DIGITADA)
    botao_adicionar = escolher_formato_e_arquivo(page)
    requisicoes: list[str] = []
    page.on("request", lambda requisicao: requisicoes.append(requisicao.url) if requisicao.method == "POST" else None)

    alerta_da_tela = clicar_e_ler_alerta(page, botao_adicionar, "JavaScript, ao clicar em Adicionar, sem consultar o servidor")

    assert alerta_da_tela == MENSAGEM_DO_CARACTERE_NAO_ACEITO
    assert requisicoes == []
    expect(page.locator("#tbDocumentoComplementar")).not_to_contain_text("anexo-e2e.pdf")
