import re
from urllib.parse import urljoin

from playwright.sync_api import Page, expect

from helpers.login import SEGUNDO_USUARIO_EXTERNO, entrar_no_acesso_externo

# Segundo usuário externo que o tests/e2e/seeds/peticionamento/seed.php grava. O e-mail é a sigla de login dele.
CPF_DO_SEGUNDO_USUARIO_EXTERNO = "123.456.789-09"
NOME_DO_SEGUNDO_USUARIO_EXTERNO = "E2E Usuario Externo Dois"
# Link da ação md_pet_vinc_consulta_usuext_valido, que o md_pet_vinc_usu_ext_js.php assina no JavaScript da página.
LINK_DA_CONSULTA_POR_CPF = re.compile(r"controlador_ajax_externo\.php\?acao_ajax=md_pet_vinc_consulta_usuext_valido[^'\"]*")
# Link da ação md_pet_vinc_consulta_usuext_valido_procuracao, que o md_pet_procuracao_especial_cadastro_js.php assina.
LINK_DA_CONSULTA_POR_CPF_DA_PROCURACAO = re.compile(
    r"controlador_ajax_externo\.php\?acao_ajax=md_pet_vinc_consulta_usuext_valido_procuracao[^'\"]*"
)


# Módulo Peticionamento. Acesso externo > Responsável Legal de Pessoa Jurídica > Novo Responsável Legal, com o primeiro
# usuário externo do seed. A página assina o link da consulta por CPF, mas nenhum botão dela chama a consulta: o bloco com o
# botão Validar (md_pet_vinc_usu_ext_bloco_procuracao.php) não entra em nenhuma página. O teste envia o POST que a função
# consultarUsuarioExternoValido() enviaria, com o CPF do segundo usuário externo. A resposta traz o nome dele, sem o e-mail
# de login.
def test_consulta_por_cpf_nao_devolve_o_email_de_login_de_outro_usuario_externo(page: Page) -> None:
    entrar_no_acesso_externo(page)
    page.get_by_role("link", name="Responsável Legal de Pessoa Jurídica", exact=True).click()
    page.locator("#btnNovoResponsavelLegal").first.click()
    expect(page).to_have_url(re.compile("acao=md_pet_vinc_usu_ext_cadastrar"))
    # A URL muda antes do fim do carregamento; o script com o link assinado fica no fim da página
    page.wait_for_load_state()
    link = urljoin(page.url, LINK_DA_CONSULTA_POR_CPF.search(page.content()).group(0))

    resposta = page.request.post(link, form={"cpf": CPF_DO_SEGUNDO_USUARIO_EXTERNO})

    # O SEI responde o XML em ISO-8859-1.
    corpo = resposta.body().decode("iso-8859-1")
    assert f"<no-usuario>{NOME_DO_SEGUNDO_USUARIO_EXTERNO}</no-usuario>" in corpo, corpo
    assert SEGUNDO_USUARIO_EXTERNO not in corpo, corpo


# Módulo Peticionamento, RT-PET-043. Acesso externo > Procurações Eletrônicas > Nova Procuração Eletrônica, com o primeiro
# usuário externo do seed. O teste envia o POST que o botão Validar do CPF do outorgado envia, com o CPF do segundo usuário
# externo. A opção da lista traz o nome e só o começo do e-mail de login.
def test_consulta_por_cpf_da_procuracao_mostra_so_o_comeco_do_email_de_login(page: Page) -> None:
    entrar_no_acesso_externo(page)
    page.get_by_role("link", name="Procurações Eletrônicas", exact=True).click()
    page.locator("#btnNova").first.click()
    expect(page).to_have_url(re.compile("acao=md_pet_vinc_usu_ext_pe_cadastrar"))
    page.wait_for_load_state()
    link = urljoin(page.url, LINK_DA_CONSULTA_POR_CPF_DA_PROCURACAO.search(page.content()).group(0))

    resposta = page.request.post(link, form={"cpf": CPF_DO_SEGUNDO_USUARIO_EXTERNO})

    corpo = resposta.body().decode("iso-8859-1")
    assert f'descricao="{NOME_DO_SEGUNDO_USUARIO_EXTERNO} (e2***@exemplo.gov.br)"' in corpo, corpo
    assert SEGUNDO_USUARIO_EXTERNO not in corpo, corpo
