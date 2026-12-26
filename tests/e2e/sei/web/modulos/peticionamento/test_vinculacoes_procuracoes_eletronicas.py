import re

from playwright.sync_api import Locator, Page, expect

from helpers.login import entrar_no_acesso_externo, entrar_no_sei

# Vinculação que o tests/e2e/seeds/peticionamento/seed.php grava: o usuário externo do seed é o responsável legal ativo e não há documento
# de vinculação. Sem o documento, a tela encerrava com "Call to a member function getDblIdDocumento() on null".
CNPJ = "11.222.333/0001-81"
RAZAO_SOCIAL = "E2E Empresa Vinculada Ltda"
RESPONSAVEL_LEGAL = "E2E Usuario Externo"

# Procuração especial revogada que o seed grava: o outorgante é uma pessoa física com o contato desativado depois da revogação,
# e o outorgado é o usuário externo do seed. A lista encerrava com "Call to a member function getStrCnpj() on null"
# (issue 261 do mod-sei-peticionamento).
OUTORGANTE_DESATIVADO = "E2E Outorgante Desativado"
CPF_OUTORGANTE_DESATIVADO = "529.982.247-25"
CPF_USUARIO_EXTERNO = "111.444.777-35"


def linha_da_vinculacao(page: Page) -> Locator:
    """Linha da vinculação do seed na tabela da tela Vinculações e Procurações Eletrônicas."""
    linha = page.locator("table.infraTable tr", has_text=RAZAO_SOCIAL)
    expect(linha).to_have_count(1)
    expect(linha).to_contain_text(CNPJ)
    expect(linha).to_contain_text(RESPONSAVEL_LEGAL)
    expect(linha).to_contain_text("Responsável Legal")
    return linha


# Módulo Peticionamento. Relatórios > Vinculações e Procurações Eletrônicas, com a pesquisa pelo CNPJ.
# A linha sem documento de vinculação aparece sem o ícone de consulta, que depende do documento.
def test_relatorio_pesquisa_por_cnpj_lista_responsavel_legal_sem_documento(page: Page) -> None:
    entrar_no_sei(page)

    page.get_by_role("button", name="Relatórios", exact=True).click()
    page.get_by_role("link", name="Vinculações e Procurações Eletrônicas", exact=True).click()
    expect(page).to_have_url(re.compile("acao=md_pet_adm_vinc_consultar"))

    page.locator("#txtCnpj").fill(CNPJ)
    page.locator("#btnPesquisar").first.click()

    linha = linha_da_vinculacao(page)
    expect(linha.locator("img[title^='Consultar']")).to_have_count(0)


# Módulo Peticionamento. Administração > Peticionamento Eletrônico > Vinculações e Procurações Eletrônicas >
# Administrar Vinculações e Procurações Eletrônicas.
# A linha sem documento de vinculação mantém a alteração do responsável legal e fica sem consulta e sem suspensão,
# que dependem do documento.
def test_administracao_lista_responsavel_legal_sem_documento(page: Page) -> None:
    entrar_no_sei(page)

    page.get_by_role("button", name="Administração", exact=True).click()
    page.get_by_role("button", name="Peticionamento Eletrônico", exact=True).click()
    page.get_by_role("button", name="Vinculações e Procurações Eletrônicas", exact=True).click()
    page.get_by_role("link", name="Administrar Vinculações e Procurações Eletrônicas", exact=True).click()
    expect(page).to_have_url(re.compile("acao=md_pet_adm_vinc_listar"))

    linha = linha_da_vinculacao(page)
    expect(linha.locator("img[title^='Alterar o']")).to_have_count(1)
    expect(linha.locator("img[title^='Consultar']")).to_have_count(0)
    expect(linha.locator("img[title^='Suspender']")).to_have_count(0)


# Módulo Peticionamento. Acesso externo > Procurações Eletrônicas, com o usuário externo do seed como outorgado.
# A procuração do outorgante desativado aparece com o CPF dele, como as demais.
def test_procuracoes_eletronicas_lista_procuracao_de_outorgante_desativado(page: Page) -> None:
    entrar_no_acesso_externo(page)

    page.get_by_role("link", name="Procurações Eletrônicas", exact=True).click()
    expect(page).to_have_url(re.compile("acao=md_pet_vinc_usu_ext_pe_listar"))

    linha = page.locator("table.infraTable tr", has_text=OUTORGANTE_DESATIVADO)
    expect(linha).to_have_count(1)
    expect(linha).to_contain_text(CPF_OUTORGANTE_DESATIVADO)
    expect(linha).to_contain_text(CPF_USUARIO_EXTERNO)
    expect(linha).to_contain_text("Procurador Especial")
    expect(linha).to_contain_text("Revogada")
