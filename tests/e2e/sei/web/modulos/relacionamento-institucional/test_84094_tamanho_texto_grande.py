from playwright.sync_api import Page, expect

from helpers.controle_demandas import Evidencias, abrir_cadastro, esperar_alerta, modal, trocar_tela
from helpers.login import entrar_no_sei

# Campos Texto Grande do Grupo de Parametrização do processo de teste, ambos com Tamanho 20.
CAMPO_CADASTRO = "#mdRiIadg_4"
CAMPO_RESPOSTA = "#mdRiIadg_5"
TAMANHO = 20
TEXTO_30 = "ABCDEFGHIJ0123456789KLMNOPQRST"


# #84094 CA-02 e CA-03: no Cadastro, o Texto Grande não aceita mais que o Tamanho configurado, digitado ou colado.
def test_texto_grande_do_cadastro_para_no_tamanho_configurado(page: Page, alertas: list) -> None:
    evidencias = Evidencias("84094")
    entrar_no_sei(page)
    campo = abrir_cadastro(page).locator(CAMPO_CADASTRO)
    expect(campo).to_have_attribute("maxlength", str(TAMANHO))
    bloco = campo.locator("xpath=ancestor::fieldset[1]")

    campo.fill("")
    campo.press_sequentially(TEXTO_30)

    expect(campo).to_have_value(TEXTO_30[:TAMANHO])
    esperar_alerta(page, alertas, f"Tamanho do campo excedido (máximo {TAMANHO} caracteres).")
    evidencias.registrar(bloco, "cadastro digitado 30 caracteres ficou 20")

    campo.fill("")
    campo.fill(TEXTO_30)

    expect(campo).to_have_value(TEXTO_30[:TAMANHO])
    evidencias.registrar(bloco, "cadastro colado 30 caracteres ficou 20")


# #84094 CA-04: o mesmo limite vale no Texto Grande do modal de Resposta.
def test_texto_grande_da_resposta_para_no_tamanho_configurado(page: Page, alertas: list) -> None:
    evidencias = Evidencias("84094")
    entrar_no_sei(page)
    respostas = trocar_tela(page, abrir_cadastro(page), "Respostas", "#btnAdicionarRespDemanda")
    respostas.locator("#btnAdicionarRespDemanda").click()
    campo = modal(page).locator(CAMPO_RESPOSTA)
    expect(campo).to_have_attribute("maxlength", str(TAMANHO))

    campo.press_sequentially(TEXTO_30)

    expect(campo).to_have_value(TEXTO_30[:TAMANHO])
    evidencias.registrar(page, "resposta digitado 30 caracteres ficou 20")
