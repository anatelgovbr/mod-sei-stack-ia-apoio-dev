from playwright.sync_api import Browser, Page, expect

from helpers.intimacao import cumprir_intimacao, gerar_intimacao
from helpers.login import entrar_no_acesso_externo

TOOLTIP_PENDENTE = (
    "Intimação Eletrônica Existe intimação eletrônica dentro desse processo com pendência de cumprimento. "
    "Clique para acessar o processo."
)
TOOLTIP_CUMPRIDAS = (
    "Intimação Eletrônica Existe intimação eletrônica dentro desse processo e todas já estão cumpridas. "
    "Verifique se precisa Responder Intimação. Clique para acessar o processo."
)


def ler_icone_da_intimacao(page: Page, numero_processo: str) -> tuple[str, str]:
    """Confere que a linha do processo no Controle de Acessos Externos tem um único ícone de intimação e devolve a imagem
    e o texto do tooltip, com os espaços e quebras de linha reduzidos a um espaço."""
    linha_do_processo = page.locator("#tblDocumentos tr").filter(has_text=numero_processo)
    expect(linha_do_processo).to_have_count(1)
    icone_da_intimacao = linha_do_processo.locator("img[src*='intimacao_controle_de_acessos_externos']")
    expect(icone_da_intimacao).to_have_count(1)
    icone_da_intimacao.hover()
    tooltip = page.locator("#divInfraTooltip")
    expect(tooltip).to_be_visible()
    imagem = icone_da_intimacao.get_attribute("src").split("/")[-1].split("?")[0]
    return imagem, " ".join(tooltip.inner_text().split())


# Módulo Peticionamento, RF-PET-044. Na página inicial do usuário externo, o processo com intimação tem um único ícone. Com
# a intimação pendente de cumprimento, o ícone é vermelho e o tooltip avisa a pendência; depois do cumprimento, o ícone
# volta ao normal e o tooltip lembra de verificar se precisa responder a intimação.
# Cria um processo e uma intimação, que ficam no banco do e2e até o reset do fim da rodada.
def test_icone_da_intimacao_fica_vermelho_ate_o_cumprimento(page: Page, browser: Browser, base_url: str) -> None:
    numero_processo = gerar_intimacao(browser, base_url)
    entrar_no_acesso_externo(page)
    icone_pendente = ler_icone_da_intimacao(page, numero_processo)

    cumprir_intimacao(page, numero_processo).close()
    page.get_by_role("link", name="Controle de Acessos Externos", exact=True).click()
    icone_cumprido = ler_icone_da_intimacao(page, numero_processo)

    assert icone_pendente == ("intimacao_controle_de_acessos_externos_pendente.svg", TOOLTIP_PENDENTE)
    assert icone_cumprido == ("intimacao_controle_de_acessos_externos_destaque.svg", TOOLTIP_CUMPRIDAS)
