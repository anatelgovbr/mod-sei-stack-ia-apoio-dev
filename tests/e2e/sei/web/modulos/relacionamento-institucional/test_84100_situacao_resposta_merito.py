from playwright.sync_api import Frame, Page, expect

from helpers.controle_demandas import Evidencias, abrir_cadastro, frame_com, modal, salvar, trocar_tela
from helpers.login import entrar_no_sei

# Ofício assinado já usado em Respostas do processo de teste; o mesmo documento pode responder de novo.
DOCUMENTO_RESPOSTA = "0208877"
TIPO_SEM_MERITO = "Dilação de Prazo (Não responde mérito)"
TIPO_MERITO = "Resposta de Mérito"
ITEM = "Teste 84018"


def preencher_resposta(janela: Frame, tipo: str) -> None:
    # Na Resposta da Solicitação a identificação vem da Solicitação e o campo fica desabilitado.
    if janela.locator("#chkRespDemIdentificacaoTodos").is_enabled():
        janela.locator("#chkRespDemIdentificacaoTodos").check()
    janela.locator("#txtRespNumeroSei").fill(DOCUMENTO_RESPOSTA)
    janela.locator("#btnRespValidar").click()
    expect(janela.locator("#txtRespTipoDocumento")).to_have_value("Ofício")
    janela.locator("#selRespTipoResposta").select_option(label=tipo)


def adicionar_e_salvar(page: Page, janela: Frame) -> Frame:
    janela.locator('button[name="btnAdicionar"]').click()
    return salvar(page, frame_com(page, "#btnAdicionarRespDemanda"), "Respostas salvas com sucesso")


def situacao_do_item(page: Page, respostas: Frame):
    cadastro = trocar_tela(page, respostas, "Cadastro", "#tbCtrlDemandas")
    return cadastro.locator("#tbCtrlDemandas tr", has_text=ITEM).first


# #84100 CA-01, CA-02 e CA-03: na Resposta da demanda, só o Tipo de mérito mostra a Situação, que vai para o item ao salvar.
def test_resposta_da_demanda_com_merito_indica_a_situacao_do_item(page: Page, alertas: list) -> None:
    evidencias = Evidencias("84100")
    entrar_no_sei(page)
    respostas = trocar_tela(page, abrir_cadastro(page), "Respostas", "#btnAdicionarRespDemanda")
    respostas.locator("#btnAdicionarRespDemanda").click()
    janela = modal(page)

    preencher_resposta(janela, TIPO_SEM_MERITO)
    expect(janela.locator("#divRespSituacao")).to_be_hidden()
    evidencias.registrar(page, "demanda tipo sem merito nao mostra situacao")

    janela.locator("#selRespTipoResposta").select_option(label=TIPO_MERITO)
    expect(janela.locator("#divRespSituacao")).to_be_visible()
    expect(janela.locator("#selRespSituacao option")).to_contain_text(["", "Aberta", "Em Andamento", "Concluída"])
    evidencias.registrar(page, "demanda tipo merito mostra situacao")

    janela.locator("#selRespSituacao").select_option(label="Concluída")
    evidencias.registrar(page, "demanda situacao concluida escolhida")
    respostas = adicionar_e_salvar(page, janela)
    evidencias.registrar(page, "demanda respostas salvas")

    item = situacao_do_item(page, respostas)

    expect(item).to_contain_text("Concluída")
    evidencias.registrar(item.locator("xpath=ancestor::fieldset[1]"), "item de demanda com situacao concluida")


# #84100 CA-01 e CA-03: na Resposta da Solicitação, o Tipo de mérito também indica a Situação do item.
def test_resposta_da_solicitacao_com_merito_indica_a_situacao_do_item(page: Page, alertas: list) -> None:
    evidencias = Evidencias("84100")
    entrar_no_sei(page)
    respostas = trocar_tela(page, abrir_cadastro(page), "Respostas", "#btnAdicionarRespReit")
    respostas.locator("#btnAdicionarRespReit").click()
    janela = modal(page)
    janela.locator("#selRespSolicitacao").select_option(index=1)

    preencher_resposta(janela, TIPO_MERITO)
    expect(janela.locator("#divRespSituacao")).to_be_visible()
    janela.locator("#selRespSituacao").select_option(label="Em Andamento")
    evidencias.registrar(page, "solicitacao tipo merito situacao em andamento")
    respostas = adicionar_e_salvar(page, janela)
    evidencias.registrar(page, "solicitacao respostas salvas")

    item = situacao_do_item(page, respostas)

    expect(item).to_contain_text("Em Andamento")
    evidencias.registrar(item.locator("xpath=ancestor::fieldset[1]"), "item de demanda com situacao em andamento")
