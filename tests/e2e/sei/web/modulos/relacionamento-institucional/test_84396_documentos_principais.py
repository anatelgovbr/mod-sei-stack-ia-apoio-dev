from playwright.sync_api import Frame, Page, expect

from helpers.controle_demandas import Evidencias, abrir_cadastro, abrir_listagem_do_processo_aberto, salvar
from helpers.login import entrar_no_sei

DOCUMENTO_PRINCIPAL = "0208875 - Ofício"
# Ofício externo do processo de teste, com o mesmo remetente do principal, para ser o segundo Documento Principal.
DOCUMENTO_INCLUIDO = "0208888"
# Ofício do processo de teste usado só em Solicitação e Resposta, nunca como Documento Principal.
DOCUMENTO_DE_RESPOSTA = "0208877"


def coluna_documentos(listagem: Frame):
    return listagem.locator("table.infraTable tr", has_text="Controle de demandas").first.locator("td").nth(1)


# #84396 CA-01, CA-02 e CA-03: a listagem mostra todos os Documentos Principais da Demanda e só eles.
def test_listagem_mostra_todos_os_documentos_principais_e_so_eles(page: Page, alertas: list) -> None:
    evidencias = Evidencias("84396")
    entrar_no_sei(page)
    cadastro = abrir_cadastro(page)
    expect(cadastro.locator("#tbDocumento")).to_contain_text(DOCUMENTO_PRINCIPAL.split(" ")[0])

    # A remoção de documento da grid não chega ao banco, então a inclusão só acontece na primeira execução.
    if not cadastro.locator("#tbDocumento tr", has_text=DOCUMENTO_INCLUIDO).count():
        cadastro.locator("#txtNumeroSei").fill(DOCUMENTO_INCLUIDO)
        cadastro.locator("#btnValidar").click()
        cadastro.locator("#btnAdicionar").click()
        expect(cadastro.locator("#tbDocumento")).to_contain_text(DOCUMENTO_INCLUIDO)
        evidencias.registrar(page, "segundo documento incluido na grid da demanda")
        cadastro = salvar(page, cadastro, "Dados salvos com sucesso")
    expect(cadastro.locator("#tbDocumento")).to_contain_text(DOCUMENTO_INCLUIDO)
    evidencias.registrar(page, "cadastro com dois documentos principais")

    listagem = abrir_listagem_do_processo_aberto(page)

    expect(coluna_documentos(listagem)).to_have_text(f"{DOCUMENTO_PRINCIPAL} / {DOCUMENTO_INCLUIDO} - Ofício")
    expect(coluna_documentos(listagem)).not_to_contain_text(DOCUMENTO_DE_RESPOSTA)
    evidencias.registrar(page, "listagem com os dois documentos principais sem o documento de resposta")
