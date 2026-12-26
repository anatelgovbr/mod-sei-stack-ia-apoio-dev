import re

from playwright.sync_api import Page, expect

from helpers.controle_demandas import frame_com
from helpers.litigioso import (
    ICONE_CADASTRO_SITUACOES,
    PROCESSO_CADASTRO,
    abrir_cadastro_controle,
    abrir_processo,
    esperar_visualizacao_do_documento,
    numero_do_documento,
)
from helpers.login import entrar_no_sei


# Cadastro do controle no processo: documento instaurador assinado, interessado do processo e infração por dispositivo
# normativo com conduta. Ao salvar, o módulo registra a situação de instauração do documento instaurador.
def test_cadastra_controle_e_registra_a_situacao_de_instauracao(page: Page, alertas: list) -> None:
    entrar_no_sei(page)
    abrir_processo(page, PROCESSO_CADASTRO)
    cadastro = abrir_cadastro_controle(page)
    expect(cadastro.locator("body")).to_contain_text("E2E_LIT")

    cadastro.locator("#txtNumeroSei").fill(numero_do_documento(page, "Nota Técnica"))
    cadastro.locator("#sbmValidarNumeroSei").click()
    cadastro.locator("#sbmAdicionarNumeroSei").click()
    expect(cadastro.locator("#tbDocInstaurador")).to_contain_text("Nota Técnica")
    cadastro.locator("#txtDtInstauracao").fill("01/11/2026")
    expect(cadastro.locator("#tbInteressado")).to_contain_text("E2E Empresa Autuada Ltda")

    cadastro.locator("#lblIndicDisposNormativo").click()
    cadastro.locator("#txtIDNDispNormat").press_sequentially("E2E Norma", delay=80)
    cadastro.locator("[id^=divInfraAjax] li", has_text="E2E Norma - Art. 1º").click()
    # Como o usuário, clica nas condutas antes de escolher: a saída do campo do dispositivo recarrega as condutas por
    # Ajax e apagaria uma conduta escolhida antes da resposta.
    with page.expect_response(lambda resposta: "md_lit_conduta_montar_select" in resposta.url):
        cadastro.locator("#selIDNCondutas").click()
    cadastro.locator("#selIDNCondutas").select_option(label="E2E Conduta")
    cadastro.locator("#lblDataInfracaoEspecificaPorDispositivo").click()
    cadastro.locator("#txtDtaInfracaoPorDispositivo").fill("15/10/2026")
    expect(cadastro.locator("#selIDNCondutas")).to_have_value(re.compile(r"\d+"))
    cadastro.locator("#sbmIDNAdicionar").click()
    infracoes = cadastro.locator("#tbDispositivosInfrigidos")
    expect(infracoes).to_contain_text("E2E Norma")
    expect(infracoes).to_contain_text("E2E Conduta")
    expect(infracoes).to_contain_text("15/10/2026")

    cadastro.locator("#sbmCadastrarDispositivoNormativoLitigioso").first.click()
    esperar_visualizacao_do_documento(page)

    assert alertas == []
    frame_com(page, ICONE_CADASTRO_SITUACOES).locator(ICONE_CADASTRO_SITUACOES).first.click()
    situacoes = frame_com(page, "#tbSituacao").locator("#tbSituacao")
    expect(situacoes).to_contain_text("Nota Técnica")
    expect(situacoes).to_contain_text("E2E Instauração (Instauração)")
