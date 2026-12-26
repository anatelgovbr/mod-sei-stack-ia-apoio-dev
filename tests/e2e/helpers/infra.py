"""Menu Infra do SEI pelo usuário interno: parâmetros em Infra > Parâmetros e linhas em Infra > Log."""
import re

from playwright.sync_api import Locator, Page, expect


def abrir_item_do_menu_infra(pagina: Page, acao: str) -> None:
    """Abre o item do menu Infra pela ação do link, expandindo o grupo Infra quando ele está fechado."""
    item_do_menu = pagina.locator(f"a[link='{acao}']")
    if not item_do_menu.is_visible():
        pagina.get_by_role("button", name="Infra", exact=True).click()
    item_do_menu.click()


def localizar_linha_do_parametro(pagina: Page, nome: str) -> Locator:
    """Linha da lista de Infra > Parâmetros com o nome exato do parâmetro."""
    return pagina.locator("table.infraTable tr").filter(has=pagina.locator("td", has_text=re.compile(rf"^\s*{nome}\s*$")))


def ler_parametro(pagina: Page, nome: str) -> str | None:
    """Abre Infra > Parâmetros e devolve o valor do parâmetro, ou None quando ele não existe."""
    abrir_item_do_menu_infra(pagina, "infra_parametro_listar")
    expect(pagina.locator("table.infraTable").first).to_be_visible()
    linha_do_parametro = localizar_linha_do_parametro(pagina, nome)
    if linha_do_parametro.count() == 0:
        return None

    textos_das_colunas = [texto.strip() for texto in linha_do_parametro.locator("td").all_inner_texts()]
    return textos_das_colunas[textos_das_colunas.index(nome) + 1]


def gravar_parametro(pagina: Page, nome: str, valor: str) -> None:
    """Grava o valor do parâmetro em Infra > Parâmetros: altera o parâmetro que existe e cadastra o que não existe."""
    abrir_item_do_menu_infra(pagina, "infra_parametro_listar")
    expect(pagina.locator("table.infraTable").first).to_be_visible()
    link_de_alteracao = pagina.locator(f"a[href*='acao=infra_parametro_alterar'][href*='nome={nome}&']")
    if link_de_alteracao.count():
        link_de_alteracao.click()
    else:
        pagina.locator("#btnNovo").first.click()
        pagina.locator("#txtNome").fill(nome)
    pagina.locator("#txtValor").fill(valor)
    pagina.locator("button[name=sbmAlterarInfraParametro], button[name=sbmCadastrarInfraParametro]").first.click()
    expect(localizar_linha_do_parametro(pagina, nome)).to_have_count(1)


def excluir_parametro(pagina: Page, nome: str) -> None:
    """Exclui o parâmetro em Infra > Parâmetros, quando ele existe. A página precisa aceitar a confirmação do navegador."""
    abrir_item_do_menu_infra(pagina, "infra_parametro_listar")
    expect(pagina.locator("table.infraTable").first).to_be_visible()
    link_de_exclusao = pagina.locator(f"a[onclick*=\"acaoExcluir('{nome}'\"]")
    if link_de_exclusao.count() == 0:
        return

    link_de_exclusao.click()
    expect(localizar_linha_do_parametro(pagina, nome)).to_have_count(0)


def ler_linhas_do_log(pagina: Page, texto: str) -> list[str]:
    """Pesquisa o texto em Infra > Log e devolve o texto de cada linha encontrada."""
    abrir_item_do_menu_infra(pagina, "infra_log_listar")
    pagina.locator("#txtTextoLog").fill(texto)
    pagina.locator("#sbmPesquisar").first.click()
    linhas = pagina.locator("#tblInfraLog td", has_text=texto)
    expect(linhas.first).to_be_visible()
    return [linha.strip() for linha in linhas.all_inner_texts()]
