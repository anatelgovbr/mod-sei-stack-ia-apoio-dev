import re

from playwright.sync_api import Frame, Page, expect

from helpers.controle_demandas import UNIDADE_TESTE, Evidencias, abrir_cadastro, frame_com, modal
from helpers.login import entrar_no_sei


def abrir_inclusao(page: Page, cadastro: Frame) -> Frame:
    cadastro.locator("#btnCtrlDemandaAdicionar").click()
    return modal(page)


def adicionar_controle(page: Page, janela: Frame) -> None:
    janela.locator("#optCtrlDemPrazoN").check(force=True)
    janela.locator("#txtCtrlDemUnidade").press_sequentially(UNIDADE_TESTE, delay=100)
    janela.locator("div.infraAjaxAutoCompletar li", has_text=UNIDADE_TESTE).first.click()
    expect(janela.locator("#selCtrlDemUnidades option")).to_have_count(1)
    janela.locator('button[name="btnAdicionar"]').first.click()
    expect(page.locator('iframe[name="modal-frame"]')).to_have_count(0)


# Identificação do Controle sobre a Demanda: bloqueada até escolher o Documento e numerada em sequência por documento.
def test_identificacao_bloqueada_sem_documento_e_sequencial_por_documento(page: Page, alertas: list) -> None:
    evidencias = Evidencias("identificacao_sequencial")
    entrar_no_sei(page)
    cadastro = abrir_cadastro(page)
    janela = abrir_inclusao(page, cadastro)
    identificacao = janela.locator("#txtCtrlDemIdentificacao")
    expect(identificacao).to_be_disabled()
    expect(identificacao).to_have_value("")
    evidencias.registrar(page, "identificacao bloqueada sem documento")

    documento = janela.locator("#selCtrlDemDocumento").select_option(index=1)[0]
    expect(identificacao).to_be_enabled()
    expect(identificacao).to_have_value(re.compile(r"^\d+$"))
    primeira = int(identificacao.input_value())
    evidencias.registrar(page, "identificacao sugerida ao escolher o documento")
    adicionar_controle(page, janela)
    cadastro = frame_com(page, "#btnCtrlDemandaAdicionar")
    janela = abrir_inclusao(page, cadastro)
    janela.locator("#selCtrlDemDocumento").select_option(documento)

    expect(janela.locator("#txtCtrlDemIdentificacao")).to_have_value(str(primeira + 1))
    evidencias.registrar(page, "segundo controle do mesmo documento com identificacao seguinte")
