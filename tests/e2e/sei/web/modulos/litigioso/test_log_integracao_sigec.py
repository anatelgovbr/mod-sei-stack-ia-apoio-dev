import re

from playwright.sync_api import Page, expect

from helpers.controle_demandas import frame_com
from helpers.infra import ler_linhas_do_log
from helpers.litigioso import PROCESSO_LOG_SIGEC, abrir_cadastro_situacoes, abrir_processo, adicionar_situacao, salvar_situacoes
from helpers.login import entrar_no_sei

OPERACAO_SIGEC = "incluirLancamentoSIGEC"


# Módulo Controle Litigioso, RT-LIT-001 (ADR-LIT-002). Com a intimação e a decisão de multa gravadas, a inclusão do
# lançamento chama o SIGEC do seed, fora do ar. O SEI desfaz a operação, e o log de erro da chamada fica em Infra > Log.
def test_registra_no_log_o_erro_da_inclusao_do_lancamento_desfeita(page: Page, alertas: list) -> None:
    entrar_no_sei(page)
    abrir_processo(page, PROCESSO_LOG_SIGEC)
    protocolo = re.search(r"\d{5}\.\d{6}/\d{4}-\d{2}", page.frame(name="ifrArvore").locator("body").inner_text()).group(0)
    cadastro = abrir_cadastro_situacoes(page, "Ofício")
    adicionar_situacao(page, cadastro, "Ofício", "E2E Intimação (Intimação)")
    salvar_situacoes(page, cadastro)

    cadastro = abrir_cadastro_situacoes(page, "Despacho Decisório")
    adicionar_situacao(page, cadastro, "Despacho Decisório", "E2E Decisão (Decisória)")
    cadastro.locator("#btnCadastroDecisoes").click()
    decisoes = frame_com(page, "#tipo_decisao_0")
    # A janela monta as linhas por JavaScript ao carregar, e escolher antes perde a carga das espécies.
    expect(decisoes.locator("#ms-drop-selUf_0")).to_be_attached()
    decisoes.locator("#tipo_decisao_0").select_option(label="E2E Sanção")
    expect(decisoes.locator("#id_md_lit_especie_decisao_0 option", has_text="E2E Multa")).to_be_attached()
    decisoes.locator("#id_md_lit_especie_decisao_0").select_option(label="E2E Multa")
    decisoes.locator("#multa_0").fill("1.000,00")
    decisoes.locator("#lblRdIdNacional_0").click()
    decisoes.locator("#sbmCadastrarDecisao").click()
    expect(cadastro.locator("#tbDecisao")).to_contain_text("E2E Multa")
    salvar_situacoes(page, cadastro)

    cadastro = abrir_cadastro_situacoes(page, "Despacho Decisório")
    gestao_de_multa = cadastro.locator("#fieldsetMulta")
    expect(gestao_de_multa).to_contain_text(re.compile(r"Crédito não Lançado:\s*R\$ 1\.000,00"))
    # O número do interessado chega por Ajax; sem ele, a gravação falha antes de chamar o SIGEC.
    expect(cadastro.locator("#selNumeroInteressado")).to_have_value(re.compile(r"^\d+$"))
    cadastro.locator("#btnIncluirLancamento").click()
    frame_com(page, "#txtJustificativaLancamento").locator("#sbmCadastrarDecisao").click()

    expect(cadastro.locator("body")).to_contain_text(
        "Não foi possível realizar a integração com o Sistema de Arrecadação.", timeout=60_000
    )
    expect(cadastro.locator("body")).to_contain_text(f"Ocorreu erro ao conectar com a operação({OPERACAO_SIGEC})")
    expect(gestao_de_multa).to_contain_text(re.compile(r"Crédito Lançado:\s*R\$ 0,00"))
    assert alertas == []

    # Aba nova na mesma sessão: na tela do processo, o menu do sistema fica recolhido atrás da árvore.
    pagina_do_log = page.context.new_page()
    pagina_do_log.goto("/sei/")
    assert len(ler_linhas_do_log(pagina_do_log, OPERACAO_SIGEC)) == 1
    linha = pagina_do_log.locator("#tblInfraLog tr", has_text=OPERACAO_SIGEC)
    expect(linha).to_contain_text(re.compile(r"Tipo:\s*Erro"))
    for texto in [
        "INTEGRAÇÃO COM O SISTEMA DE ARRECADAÇÃO ACIONADA PELO MÓDULO SEI LITIGIOSO",
        "URL DO SERVIÇO: /e2e/litigioso/sigec/sigec_fora_do_ar.wsdl",
        f"OPERAÇÃO: {OPERACAO_SIGEC}",
        f"NÚMERO DO PROCESSO: {protocolo}",
        "CPF/CNPJ: 44555666000181",
        "RETORNO SERVIÇO: Retorno da requisição SOAP: Could not connect to host",
        'REQUISIÇÃO: {"debitos":{"cnpjCpf":"44555666000181","valorReceita":"1000.00","numProcesso":',
        'RETORNO: {"faultcode":"HTTP","faultstring":"Could not connect to host"}',
    ]:
        expect(linha).to_contain_text(texto)
    expect(linha).to_contain_text(re.compile(r"DATA/HORA INÍCIO REQUISIÇÃO: \d{2}/\d{2}/\d{4} \d{2}:\d{2}:\d{2}"))
    expect(linha).to_contain_text(re.compile(r"TEMPO TOTAL DE EXECUÇÃO: \d+\.\d{3} s"))
    expect(linha).not_to_contain_text("USUÁRIO:")
    # REQUISIÇÃO e RETORNO são os últimos dados, antes do tempo e do FIM.
    expect(linha).to_contain_text(re.compile(r"RETORNO SERVIÇO: .*REQUISIÇÃO: \{.*\}\s*RETORNO: \{.*\}\s*TEMPO TOTAL DE EXECUÇÃO: \d+\.\d{3} s\s*FIM"))
