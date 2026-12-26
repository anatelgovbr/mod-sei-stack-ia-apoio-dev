from playwright.sync_api import Page, expect

from helpers.litigioso import PROCESSO_SITUACAO, abrir_cadastro_situacoes, abrir_processo, adicionar_situacao, salvar_situacoes
from helpers.login import entrar_no_sei


# Cadastro de situação no processo com controle: o Parecer marca a situação livre E2E Análise, que fica gravada na lista
# de situações do processo junto com a situação de instauração.
def test_cadastra_situacao_pelo_documento_da_serie_da_situacao(page: Page, alertas: list) -> None:
    entrar_no_sei(page)
    abrir_processo(page, PROCESSO_SITUACAO)
    cadastro = abrir_cadastro_situacoes(page, "Parecer")

    adicionar_situacao(page, cadastro, "Parecer", "E2E Análise")
    salvar_situacoes(page, cadastro)

    assert alertas == []
    situacoes = abrir_cadastro_situacoes(page, "Parecer").locator("#tbSituacao")
    expect(situacoes).to_contain_text("Lista de Situações (2 registros)")
    expect(situacoes).to_contain_text("E2E Análise")
    expect(situacoes).to_contain_text("E2E Instauração (Instauração)")
