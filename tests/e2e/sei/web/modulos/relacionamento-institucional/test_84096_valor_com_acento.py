import time

from playwright.sync_api import Page, expect

from helpers.controle_demandas import Evidencias, abrir_cadastro, abrir_listagem_do_processo_aberto, frame_com, modal, salvar, trocar_tela
from helpers.login import entrar_no_sei

CAMPO_CADASTRO = "#mdRiIadg_4"
CAMPO_RESPOSTA = "#mdRiIadg_5"
# Ofício assinado já usado em Respostas do processo de teste; o mesmo documento pode responder de novo.
DOCUMENTO_RESPOSTA = "0208877"
# Tipo que não responde mérito: a Resposta gravada não muda a Situação do item de demanda.
TIPO_SEM_MERITO = "Dilação de Prazo (Não responde mérito)"


def valor_com_acento() -> str:
    """Valor novo a cada execução, com acento e dentro do Tamanho 20 dos campos."""
    return "Ação às " + time.strftime("%H:%M:%S")


# #84096 CA-01, CA-02 e CA-03: valor com acento salvo no Cadastro aparece igual ao reabrir a tela.
def test_cadastro_reaberto_mostra_valor_salvo_com_acento(page: Page, alertas: list) -> None:
    evidencias = Evidencias("84096")
    valor = valor_com_acento()
    entrar_no_sei(page)
    cadastro = abrir_cadastro(page)
    cadastro.locator(CAMPO_CADASTRO).fill(valor)
    evidencias.registrar(cadastro.locator(CAMPO_CADASTRO).locator("xpath=ancestor::fieldset[1]"), "cadastro valor com acento antes de salvar")
    salvar(page, cadastro, "Dados salvos com sucesso")

    abrir_listagem_do_processo_aberto(page).locator('a[href*="md_ri_cadastro_cadastrar"]').first.click()
    campo = frame_com(page, CAMPO_CADASTRO).locator(CAMPO_CADASTRO)

    expect(campo).to_have_value(valor)
    evidencias.registrar(campo.locator("xpath=ancestor::fieldset[1]"), "cadastro reaberto mostra valor com acento")


# #84096 CA-01, CA-02 e CA-03: valor com acento salvo na Resposta aparece igual ao consultar a Resposta.
def test_resposta_consultada_mostra_valor_salvo_com_acento(page: Page, alertas: list) -> None:
    evidencias = Evidencias("84096")
    valor = valor_com_acento()
    entrar_no_sei(page)
    respostas = trocar_tela(page, abrir_cadastro(page), "Respostas", "#btnAdicionarRespDemanda")
    respostas.locator("#btnAdicionarRespDemanda").click()
    janela = modal(page)
    janela.locator("#chkRespDemIdentificacaoTodos").check()
    janela.locator("#txtRespNumeroSei").fill(DOCUMENTO_RESPOSTA)
    janela.locator("#btnRespValidar").click()
    expect(janela.locator("#txtRespTipoDocumento")).to_have_value("Ofício")
    janela.locator("#selRespTipoResposta").select_option(label=TIPO_SEM_MERITO)
    janela.locator(CAMPO_RESPOSTA).fill(valor)
    evidencias.registrar(page, "resposta valor com acento antes de adicionar")
    janela.locator('button[name="btnAdicionar"]').click()
    respostas = salvar(page, frame_com(page, "#btnAdicionarRespDemanda"), "Respostas salvas com sucesso")
    evidencias.registrar(page, "respostas salvas")

    linha = respostas.locator("#tbRespostasDemanda tr", has_text=TIPO_SEM_MERITO).filter(has_text=time.strftime("%d/%m/%Y")).last
    linha.locator('img[title="Consultar Resposta"]').click()
    campo = modal(page).locator(CAMPO_RESPOSTA)

    expect(campo).to_have_value(valor)
    evidencias.registrar(page, "resposta consultada mostra valor com acento")
