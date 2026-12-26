import re
from typing import Iterator

import pytest
from playwright.sync_api import Browser, Page, Route, expect

from helpers.infra import excluir_parametro, gravar_parametro, ler_linhas_do_log, ler_parametro
from helpers.intimacao import abrir_intimacao, clicar, confirmar_intimacao, preencher_destinatario_pessoa_fisica
from helpers.login import entrar_no_sei

PARAMETRO = "MODULO_PETICIONAMENTO_OCULTA_GERAR_INTIMACAO_ACESSO_INTEGRAL"
AVISO_DO_VALOR_S = (
    'Parâmetro MODULO_PETICIONAMENTO_OCULTA_GERAR_INTIMACAO_ACESSO_INTEGRAL com valor "S": a opção Integral continua '
    "exibida na tela Gerar Intimação Eletrônica, porque só o valor 1 oculta a opção"
)


@pytest.fixture
def administrador(browser: Browser, base_url: str) -> Iterator[Page]:
    """Usuário interno em Infra > Parâmetros. No fim do teste, o parâmetro volta ao valor que tinha, ou é excluído quando
    não existia, para não mudar a tela dos outros testes."""
    contexto = browser.new_context(base_url=base_url)
    pagina = contexto.new_page()
    pagina.on("dialog", lambda dialogo: dialogo.accept())
    entrar_no_sei(pagina)
    valor_original = ler_parametro(pagina, PARAMETRO)
    yield pagina
    if valor_original is None:
        excluir_parametro(pagina, PARAMETRO)
    else:
        gravar_parametro(pagina, PARAMETRO, valor_original)
    contexto.close()


# Módulo Peticionamento. Com o parâmetro em 1, a tela Gerar Intimação Eletrônica de pessoa jurídica e de pessoa física
# desabilita a opção Integral, a física também a esconde, a validação da tela põe o foco no Parcial, e a intimação sai
# com Acesso Externo Parcial.
# Cria um processo e uma intimação, que ficam no banco do e2e até o reset do fim da rodada.
def test_valor_1_oculta_a_opcao_integral_e_a_intimacao_sai_com_acesso_parcial(
    administrador: Page, browser: Browser, base_url: str
) -> None:
    gravar_parametro(administrador, PARAMETRO, "1")
    contexto, pagina, quadro_da_intimacao, _ = abrir_intimacao(browser, base_url)

    clicar(quadro_da_intimacao.locator("label[for=tipoPessoaJuridica]"))
    expect(quadro_da_intimacao.locator("#optIntegral")).to_be_disabled()
    preencher_destinatario_pessoa_fisica(pagina, quadro_da_intimacao)
    expect(quadro_da_intimacao.locator("#optIntegral")).to_be_disabled()
    expect(quadro_da_intimacao.locator("#lblIntegral")).to_be_hidden()
    expect(quadro_da_intimacao.locator("#lblParcial")).to_be_visible()
    # Sem tipo de acesso escolhido, a validação da tela avisa e põe o foco na opção que aparece
    clicar(quadro_da_intimacao.locator("#sbmCadastrarMdPetIntimacao"))
    expect(quadro_da_intimacao.locator("#optParcial")).to_be_focused()
    clicar(quadro_da_intimacao.locator("label[for=optParcial]"))
    quadro_da_confirmacao = confirmar_intimacao(pagina, quadro_da_intimacao)

    expect(quadro_da_confirmacao.locator("#resumoLote")).to_contain_text("1 geradas, 0 ignoradas e 0 com erro.")
    contexto.close()


def trocar_parcial_por_integral(rota: Route) -> None:
    """Altera o envio de cada destinatário da confirmação, como faria quem edita a requisição: troca o Acesso Externo
    Parcial pelo Integral. As demais requisições seguem sem mudança."""
    corpo = rota.request.post_data or ""
    if "modo_lote_unitario=1" not in corpo:
        rota.continue_()
        return

    rota.continue_(post_data=corpo.replace("optParcial=P", "optIntegral=I"))


# Módulo Peticionamento. Com o parâmetro em 1, o servidor recusa o Acesso Externo Integral mesmo quando a requisição é
# alterada para enviar a opção que a tela escondeu.
# Cria um processo, que fica no banco do e2e até o reset do fim da rodada.
def test_valor_1_recusa_no_servidor_a_opcao_integral_enviada_na_requisicao_alterada(
    administrador: Page, browser: Browser, base_url: str
) -> None:
    gravar_parametro(administrador, PARAMETRO, "1")
    contexto, pagina, quadro_da_intimacao, _ = abrir_intimacao(browser, base_url)
    preencher_destinatario_pessoa_fisica(pagina, quadro_da_intimacao)
    clicar(quadro_da_intimacao.locator("label[for=optParcial]"))

    pagina.route(re.compile(r"acao=md_pet_intimacao_cadastrar"), trocar_parcial_por_integral)
    quadro_da_confirmacao = confirmar_intimacao(pagina, quadro_da_intimacao)

    expect(quadro_da_confirmacao.locator("#resumoLote")).to_contain_text("0 geradas, 0 ignoradas e 1 com erro.")
    contexto.close()


# Módulo Peticionamento. Valor preenchido que o módulo não usa mantém a opção Integral na tela e grava um aviso em
# Infra > Log com o nome do parâmetro e o valor encontrado.
# Cria um processo, que fica no banco do e2e até o reset do fim da rodada.
def test_valor_que_o_modulo_nao_usa_mantem_a_opcao_integral_e_grava_aviso_no_log(
    administrador: Page, browser: Browser, base_url: str
) -> None:
    gravar_parametro(administrador, PARAMETRO, "S")
    contexto, pagina, quadro_da_intimacao, _ = abrir_intimacao(browser, base_url)
    preencher_destinatario_pessoa_fisica(pagina, quadro_da_intimacao)

    expect(quadro_da_intimacao.locator("#lblIntegral")).to_be_visible()
    expect(quadro_da_intimacao.locator("#optIntegral")).to_be_enabled()
    contexto.close()
    assert AVISO_DO_VALOR_S in ler_linhas_do_log(administrador, f'{PARAMETRO} com valor "S"')
