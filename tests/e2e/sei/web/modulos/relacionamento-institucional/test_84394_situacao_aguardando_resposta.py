from playwright.sync_api import Page, expect

from helpers.controle_demandas import Evidencias, abrir_listagem
from helpers.login import entrar_no_sei

# Processo com uma demanda cadastrada sem prazo para resposta e ainda sem resposta de mérito.
PROCESSO_SEM_PRAZO_SEM_RESPOSTA = "53500.000023/2026-97"
# Processo com uma demanda sem prazo para resposta já respondida no mérito.
PROCESSO_SEM_PRAZO_RESPONDIDO = "53500.000024/2026-31"


# #84394 CA-01, CA-02 e CA-03: demanda sem prazo e sem resposta aparece como Aguardando Resposta, não como Respondida.
def test_demanda_sem_prazo_sem_resposta_aparece_como_aguardando_resposta(page: Page) -> None:
    evidencias = Evidencias("84394")
    entrar_no_sei(page)

    listagem = abrir_listagem(page, PROCESSO_SEM_PRAZO_SEM_RESPOSTA)

    linha = listagem.locator("table.infraTable tr", has_text="Controle de demandas").first
    expect(linha).to_contain_text("Aguardando Resposta")
    expect(linha).not_to_contain_text("Respondida")
    evidencias.registrar(page, "demanda sem prazo sem resposta aguardando resposta")


# #84394 CA-02: depois da resposta de mérito, a demanda sem prazo passa a Respondida.
def test_demanda_sem_prazo_respondida_no_merito_aparece_como_respondida(page: Page) -> None:
    evidencias = Evidencias("84394")
    entrar_no_sei(page)

    listagem = abrir_listagem(page, PROCESSO_SEM_PRAZO_RESPONDIDO)

    linha = listagem.locator("table.infraTable tr", has_text="Controle de demandas").first
    expect(linha.locator("td").nth(2)).to_have_text("Respondida")
    evidencias.registrar(page, "demanda sem prazo respondida no merito respondida")
