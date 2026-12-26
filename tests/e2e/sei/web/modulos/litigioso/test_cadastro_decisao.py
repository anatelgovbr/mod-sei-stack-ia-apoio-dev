from playwright.sync_api import Page, expect

from helpers.controle_demandas import frame_com
from helpers.litigioso import (
    PROCESSO_DECISAO,
    PROCESSO_MULTAS_MESMA_INFRACAO,
    abrir_cadastro_situacoes,
    abrir_processo,
    adicionar_situacao,
    salvar_situacoes,
)
from helpers.login import entrar_no_sei

AVISO_DECISAO_INCOMPLETA = "ainda existem infrações sem Decisão cadastrada"


# Cadastro de decisão na situação decisória: localidade, tipo e espécie da decisão para a infração do controle. A
# espécie do seed não tem gestão de multa, e a decisão não chama o SIGEC.
def test_cadastra_decisao_completa_na_situacao_decisoria(page: Page, alertas: list) -> None:
    entrar_no_sei(page)
    abrir_processo(page, PROCESSO_DECISAO)
    cadastro = abrir_cadastro_situacoes(page, "Despacho Decisório")
    adicionar_situacao(page, cadastro, "Despacho Decisório", "E2E Decisão (Decisória)")

    cadastro.locator("#btnCadastroDecisoes").click()
    decisoes = frame_com(page, "#tipo_decisao_0")
    # A janela monta as linhas por JavaScript ao carregar, e escolher antes perde a carga das espécies. A lista de UFs
    # só ganha o componente de seleção múltipla dentro dessa montagem.
    expect(decisoes.locator("#ms-drop-selUf_0")).to_be_attached()
    expect(decisoes.locator("#tableDadosComplementarInteressado")).to_contain_text("Art. 1º/E2E Norma/E2E Conduta")
    decisoes.locator("#tipo_decisao_0").select_option(label="E2E Sanção")
    # As espécies do tipo de decisão chegam por Ajax depois da escolha do tipo.
    expect(decisoes.locator("#id_md_lit_especie_decisao_0 option", has_text="E2E Advertência")).to_be_attached()
    decisoes.locator("#id_md_lit_especie_decisao_0").select_option(label="E2E Advertência")
    # Sem localidade, a decisão fica parcial e a tela avisa que há infração sem decisão.
    decisoes.locator("#lblRdIdNacional_0").click()
    decisoes.locator("#sbmCadastrarDecisao").click()
    expect(cadastro.locator("#tbDecisao")).to_contain_text("E2E Advertência")
    salvar_situacoes(page, cadastro)

    assert not [alerta for alerta in alertas if AVISO_DECISAO_INCOMPLETA in alerta]
    cadastro = abrir_cadastro_situacoes(page, "Despacho Decisório")
    expect(cadastro.locator("#tbSituacao")).to_contain_text("E2E Decisão (Decisória)")
    decisoes_gravadas = cadastro.locator("#tbDecisao")
    expect(decisoes_gravadas).to_contain_text("Lista de Decisões cadastradas para este Processo (1 registro)")
    expect(decisoes_gravadas).to_contain_text("E2E Sanção")
    expect(decisoes_gravadas).to_contain_text("E2E Advertência")


# Três multas na mesma infração, a segunda e a terceira pela linha do "+": ao reabrir o Cadastro de Decisões, as três
# decisões continuam na janela. Sem isso, salvar a janela reaberta tira decisões da grade, e o salvar da situação as
# desativa. A terceira cobre a reabertura que parte de uma linha adicional, sem o "+".
def test_mantem_as_tres_multas_da_mesma_infracao_ao_reabrir_o_cadastro_de_decisoes(page: Page, alertas: list) -> None:
    erros_de_javascript = []
    page.on("pageerror", lambda erro: erros_de_javascript.append(str(erro)))
    entrar_no_sei(page)
    abrir_processo(page, PROCESSO_MULTAS_MESMA_INFRACAO)
    # A multa exige o decurso do prazo para defesa, contado da intimação.
    cadastro = abrir_cadastro_situacoes(page, "Ofício")
    adicionar_situacao(page, cadastro, "Ofício", "E2E Intimação (Intimação)")
    salvar_situacoes(page, cadastro)

    cadastro = abrir_cadastro_situacoes(page, "Despacho Decisório")
    adicionar_situacao(page, cadastro, "Despacho Decisório", "E2E Decisão (Decisória)")
    cadastro.locator("#btnCadastroDecisoes").click()
    decisoes = frame_com(page, "#tipo_decisao_0")
    expect(decisoes.locator("#ms-drop-selUf_0")).to_be_attached()
    decisoes.locator("#tipo_decisao_0").select_option(label="E2E Sanção")
    expect(decisoes.locator("#id_md_lit_especie_decisao_0 option", has_text="E2E Multa")).to_be_attached()
    decisoes.locator("#id_md_lit_especie_decisao_0").select_option(label="E2E Multa")
    decisoes.locator("#multa_0").fill("120,00")
    decisoes.locator("#lblRdIdNacional_0").click()
    for linha, valor in ((2, "10,00"), (3, "5,00")):
        decisoes.locator("#img_mais_0").click()
        linha_adicional = decisoes.locator("#tableDadosComplementarInteressado tr").nth(linha)
        linha_adicional.locator("select[name$='[id_md_lit_tipo_decisao]']").select_option(label="E2E Sanção")
        especie = linha_adicional.locator("select[name$='[id_md_lit_especie_decisao]']")
        expect(especie.locator("option", has_text="E2E Multa")).to_be_attached()
        especie.select_option(label="E2E Multa")
        linha_adicional.locator("input[name$='[multa]']").fill(valor)
    decisoes.locator("#sbmCadastrarDecisao").click()
    expect(cadastro.locator("#tbDecisao")).to_contain_text("(3 registros)")
    salvar_situacoes(page, cadastro)

    cadastro = abrir_cadastro_situacoes(page, "Despacho Decisório")
    expect(cadastro.locator("#tbDecisao")).to_contain_text("Lista de Decisões cadastradas para este Processo (3 registros)")
    cadastro.locator("#btnCadastroDecisoes").click()
    multas = frame_com(page, "#tipo_decisao_0").locator("input[name$='[multa]']")
    expect(multas).to_have_count(3)
    # A janela segue a ordem da grade, que depois de salvar vem do banco.
    assert sorted(multas.evaluate_all("campos => campos.map(campo => campo.value)")) == ["10,00", "120,00", "5,00"]
    assert erros_de_javascript == []
