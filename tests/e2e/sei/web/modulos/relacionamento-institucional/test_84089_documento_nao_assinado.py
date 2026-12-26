from playwright.sync_api import Page, expect

from helpers.controle_demandas import Evidencias, abrir_cadastro, esconder_alertas, esperar_alerta, modal, mostrar_alerta, trocar_tela
from helpers.login import entrar_no_sei

# Ofícios gerados no processo de teste, sem uso no Controle de Demandas: um sem assinatura e um assinado.
NAO_ASSINADO = "0208876"
ASSINADO = "0208887"
MENSAGEM = f"Não é possível selecionar o Documento {NAO_ASSINADO}, pois ele não está assinado."


# #84089 CA-01, CA-02 e CA-03: no Cadastro de Demandas, documento gerado sem assinatura é recusado com a mensagem.
def test_cadastro_recusa_documento_nao_assinado_e_aceita_assinado(page: Page, alertas: list) -> None:
    evidencias = Evidencias("84089")
    entrar_no_sei(page)
    cadastro = abrir_cadastro(page)

    cadastro.locator("#txtNumeroSei").fill(NAO_ASSINADO)
    evidencias.registrar(page, "cadastro informa documento nao assinado")
    cadastro.locator("#btnValidar").click()

    esperar_alerta(page, alertas, MENSAGEM)
    expect(cadastro.locator("#txtNumeroSei")).to_have_value("")
    mostrar_alerta(cadastro, MENSAGEM)
    evidencias.registrar(page, "cadastro recusa documento nao assinado")
    esconder_alertas(cadastro)

    cadastro.locator("#txtNumeroSei").fill(ASSINADO)
    cadastro.locator("#btnValidar").click()
    expect(cadastro.locator("#txtTipo")).to_have_value("Ofício")
    expect(cadastro.locator("#btnAdicionar")).to_be_visible()
    evidencias.registrar(page, "cadastro aceita documento assinado")


# #84089 CA-03: a mesma recusa vale na inclusão de Solicitação.
def test_solicitacao_recusa_documento_nao_assinado_e_aceita_assinado(page: Page) -> None:
    evidencias = Evidencias("84089")
    entrar_no_sei(page)
    solicitacoes = trocar_tela(page, abrir_cadastro(page), "Solicitações", "#btnAdicionarSolic")
    solicitacoes.locator("#btnAdicionarSolic").click()
    janela = modal(page)

    janela.locator("#txtSolNumeroSei").fill(NAO_ASSINADO)
    janela.locator("#btnSolValidar").click()

    expect(janela.locator("body")).to_contain_text(MENSAGEM)
    expect(janela.locator("#txtSolNumeroSei")).to_have_value("")
    evidencias.registrar(page, "solicitacao recusa documento nao assinado")

    janela.locator("#txtSolNumeroSei").fill(ASSINADO)
    janela.locator("#btnSolValidar").click()
    expect(janela.locator("#txtSolTipoDocumento")).to_have_value("Ofício")
    expect(janela.locator("body")).not_to_contain_text(MENSAGEM)
    evidencias.registrar(page, "solicitacao aceita documento assinado")


# #84089 CA-03: a mesma recusa vale na inclusão de Resposta.
def test_resposta_recusa_documento_nao_assinado_e_aceita_assinado(page: Page) -> None:
    evidencias = Evidencias("84089")
    entrar_no_sei(page)
    respostas = trocar_tela(page, abrir_cadastro(page), "Respostas", "#btnAdicionarRespDemanda")
    respostas.locator("#btnAdicionarRespDemanda").click()
    janela = modal(page)

    janela.locator("#txtRespNumeroSei").fill(NAO_ASSINADO)
    janela.locator("#btnRespValidar").click()

    expect(janela.locator("body")).to_contain_text(MENSAGEM)
    expect(janela.locator("#txtRespNumeroSei")).to_have_value("")
    evidencias.registrar(page, "resposta recusa documento nao assinado")

    janela.locator("#txtRespNumeroSei").fill(ASSINADO)
    janela.locator("#btnRespValidar").click()
    expect(janela.locator("#txtRespTipoDocumento")).to_have_value("Ofício")
    expect(janela.locator("body")).not_to_contain_text(MENSAGEM)
    evidencias.registrar(page, "resposta aceita documento assinado")
