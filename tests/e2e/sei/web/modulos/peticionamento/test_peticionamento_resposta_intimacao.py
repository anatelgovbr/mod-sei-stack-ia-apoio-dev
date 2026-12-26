import re

from playwright.sync_api import Browser, Page, expect

from helpers.email import contar_emails
from helpers.intimacao import clicar, cumprir_intimacao, gerar_intimacao
from helpers.login import entrar_no_acesso_externo
from helpers.peticionamento import (
    COMPLEMENTO_COLADO,
    MENSAGEM_DO_ARQUIVO_INDISPONIVEL,
    MENSAGEM_DO_CARACTERE_NAO_ACEITO,
    NOME_DO_ARQUIVO_VAZIO,
    PDF,
    RECUSA_DO_ARQUIVO_VAZIO,
    SEPARADOR_DE_COLUNAS,
    assinar_na_janela,
    definir_lista,
    conferir_recusa_de_nome_apos_upload,
    escolher_e_ler_recusa_por_tamanho,
    trocar_coluna,
)

PUBLICO = "0"
RESTRITO = "1"
COLUNA_DO_NIVEL = 3
COLUNA_DA_HIPOTESE = 4
COLUNA_DO_ARQUIVO_TEMPORARIO = 7
COLUNA_DO_NOME_DO_ARQUIVO = 9
ASSUNTO_DO_ROLLBACK = "SEI Peticionamento: rollback acionado (Resposta a Intimação)"
SEPARADOR_DE_LINHAS = "\u00a5"




def abrir_resposta(page: Page, numero_processo: str) -> Page:
    """O usuário externo cumpre a intimação do processo, consultando o Documento Principal, e abre a Resposta."""
    entrar_no_acesso_externo(page)
    pagina_do_processo = cumprir_intimacao(page, numero_processo)
    with page.context.expect_page() as janela_da_resposta:
        clicar(pagina_do_processo.locator("a[onclick*='md_pet_responder_intimacao_usu_ext']"))
    resposta = janela_da_resposta.value
    resposta.on("dialog", lambda dialogo: dialogo.accept())
    resposta.locator("#selTipoResposta").select_option(index=1)
    return resposta


def preencher_documento(resposta: Page, complemento: str) -> None:
    """Escolhe o primeiro tipo de documento e informa o complemento."""
    resposta.locator("#selTipoDocumento").select_option(index=1)
    resposta.locator("#txtComplementoTipoDocumento").fill(complemento)


def escolher_restrito_com_hipotese(resposta: Page) -> str:
    """Marca Restrito, escolhe a primeira hipótese da lista e devolve o identificador dela."""
    resposta.locator("#selNivelAcesso").select_option(RESTRITO)
    resposta.locator("#selHipoteseLegal").select_option(index=1)
    return resposta.locator("#selHipoteseLegal").input_value()


def adicionar(resposta: Page, nome_arquivo: str) -> list[str]:
    """Escolhe o PDF, adiciona o documento e devolve as colunas da linha que entrou na lista."""
    resposta.locator("#labelrdoNatoDigital").click()
    resposta.locator("#fileArquivo").set_input_files(
        files=[{"name": nome_arquivo, "mimeType": "application/pdf", "buffer": PDF}]
    )
    resposta.get_by_role("button", name="Adicionar").first.click()
    expect(resposta.locator("#tbDocumento")).to_contain_text(nome_arquivo)
    lista_de_documentos = resposta.locator("#hdnTbDocumento").input_value()
    linhas_da_lista = [
        linha_da_lista.split(SEPARADOR_DE_COLUNAS) for linha_da_lista in lista_de_documentos.split(SEPARADOR_DE_LINHAS)
    ]
    return next(
        colunas_da_linha for colunas_da_linha in linhas_da_lista if colunas_da_linha[COLUNA_DO_NOME_DO_ARQUIVO] == nome_arquivo
    )


def peticionar(resposta: Page) -> None:
    """Peticiona, assina e espera o recibo da resposta."""
    resposta.get_by_role("button", name="Peticionar").first.click()
    assinatura = assinar_na_janela(resposta)
    expect(assinatura.locator("body")).not_to_contain_text("Hipótese Legal", timeout=10_000)
    expect(resposta).to_have_url(re.compile("acao=md_pet_usu_ext_recibo"), timeout=60_000)


# Módulo Peticionamento, RT-PET-025. O caminho da usuária do incidente: Restrito, hipótese e troca para Público. Ao trocar o
# nível, a tela limpa a hipótese escondida, e o documento entra na lista como Público, sem hipótese. O documento Restrito
# seguinte leva a própria hipótese, e o Público adicionado depois dele não herda nada. A resposta conclui com recibo.
# Cria um processo e uma intimação, que ficam no banco do e2e até o reset do fim da rodada.
def test_publico_depois_de_restrito_vai_sem_hipotese_e_a_resposta_conclui(page: Page, browser: Browser, base_url: str) -> None:
    resposta = abrir_resposta(page, gerar_intimacao(browser, base_url))

    preencher_documento(resposta, "desistiu do Restrito")
    escolher_restrito_com_hipotese(resposta)
    resposta.locator("#selNivelAcesso").select_option(PUBLICO)
    expect(resposta.locator("#hdnHipoteseLegal")).to_have_value("")
    linha_publica = adicionar(resposta, "desistiu-do-restrito.pdf")

    preencher_documento(resposta, "restrito")
    hipotese_escolhida = escolher_restrito_com_hipotese(resposta)
    linha_restrita = adicionar(resposta, "restrito.pdf")

    preencher_documento(resposta, "publico depois do restrito")
    resposta.locator("#selNivelAcesso").select_option(PUBLICO)
    linha_publica_depois_da_restrita = adicionar(resposta, "publico-depois.pdf")

    assert [linha_publica[COLUNA_DO_NIVEL], linha_publica[COLUNA_DA_HIPOTESE]] == [PUBLICO, ""]
    assert [linha_restrita[COLUNA_DO_NIVEL], linha_restrita[COLUNA_DA_HIPOTESE]] == [RESTRITO, hipotese_escolhida]
    assert [
        linha_publica_depois_da_restrita[COLUNA_DO_NIVEL], linha_publica_depois_da_restrita[COLUNA_DA_HIPOTESE]
    ] == [PUBLICO, ""]
    peticionar(resposta)


# Módulo Peticionamento, RT-PET-025. A linha Pública chega ao servidor com uma hipótese, sem passar pela limpeza da tela: o
# servidor descarta a hipótese e a resposta conclui com recibo, sem a recusa "Hipótese Legal não aplicável ao protocolo".
# Cria um processo e uma intimação, que ficam no banco do e2e até o reset do fim da rodada.
def test_servidor_descarta_a_hipotese_de_documento_publico(page: Page, browser: Browser, base_url: str) -> None:
    resposta = abrir_resposta(page, gerar_intimacao(browser, base_url))
    preencher_documento(resposta, "hipotese adulterada")
    hipotese_escolhida = escolher_restrito_com_hipotese(resposta)
    resposta.locator("#selNivelAcesso").select_option(PUBLICO)
    colunas_da_linha_publica = adicionar(resposta, "hipotese-adulterada.pdf")

    colunas_da_linha_publica[COLUNA_DA_HIPOTESE] = hipotese_escolhida
    definir_lista(resposta.locator("#hdnTbDocumento"), SEPARADOR_DE_COLUNAS.join(colunas_da_linha_publica))

    peticionar(resposta)


# Módulo Peticionamento, RT-PET-024, RT-PET-027 e RT-PET-026. Na Resposta a Intimação, ao clicar em Adicionar, antes da
# transferência e sem nenhuma requisição ao servidor, a tela recusa o Complemento colado com caractere que o SEI não aceita
# e o arquivo vazio. O arquivo que some da área temporária depois de adicionado é recusado na assinatura, antes de gravar,
# sem aviso de rollback.
# Cria um processo e uma intimação, que ficam no banco do e2e até o reset do fim da rodada.
def test_recusas_antes_de_gravar_na_resposta(page: Page, browser: Browser, base_url: str) -> None:
    resposta = abrir_resposta(page, gerar_intimacao(browser, base_url))
    avisos_anteriores = contar_emails(ASSUNTO_DO_ROLLBACK)
    preencher_documento(resposta, "")
    campo_do_complemento = resposta.locator("#txtComplementoTipoDocumento")
    campo_do_complemento.click()
    resposta.keyboard.insert_text(COMPLEMENTO_COLADO)
    resposta.locator("#selNivelAcesso").select_option(PUBLICO)
    resposta.locator("#labelrdoNatoDigital").click()
    botao_adicionar = resposta.get_by_role("button", name="Adicionar").first

    recusa_do_complemento, requisicoes_do_complemento = escolher_e_ler_recusa_por_tamanho(
        resposta, resposta.locator("#fileArquivo"), botao_adicionar, "resposta-e2e.pdf", conteudo=PDF
    )
    campo_do_complemento.fill("do teste e2e")
    recusa_do_vazio, requisicoes_do_vazio = escolher_e_ler_recusa_por_tamanho(
        resposta, resposta.locator("#fileArquivo"), botao_adicionar, NOME_DO_ARQUIVO_VAZIO, conteudo=b""
    )
    assert [recusa_do_complemento, recusa_do_vazio] == [MENSAGEM_DO_CARACTERE_NAO_ACEITO, RECUSA_DO_ARQUIVO_VAZIO]
    assert requisicoes_do_complemento + requisicoes_do_vazio == []

    preencher_documento(resposta, "arquivo que some")
    resposta.locator("#selNivelAcesso").select_option(PUBLICO)
    adicionar(resposta, "arquivo-que-some.pdf")
    trocar_coluna(resposta.locator("#hdnTbDocumento"), COLUNA_DO_ARQUIVO_TEMPORARIO, "arquivo-apagado-pela-limpeza")
    resposta.get_by_role("button", name="Peticionar").first.click()
    assinatura = assinar_na_janela(resposta)

    expect(assinatura.locator("body")).to_contain_text(MENSAGEM_DO_ARQUIVO_INDISPONIVEL, timeout=60_000)
    assert contar_emails(ASSUNTO_DO_ROLLBACK) == avisos_anteriores


# RF-PET-046: o documento é recusado na janela de Resposta a Intimação.
def test_nome_de_anexo_recusado_apos_upload_na_resposta(page: Page, browser: Browser, base_url: str) -> None:
    resposta = abrir_resposta(page, gerar_intimacao(browser, base_url))
    preencher_documento(resposta, "do teste e2e")
    resposta.locator("#selNivelAcesso").select_option(PUBLICO)
    resposta.locator("#labelrdoNatoDigital").click()

    conferir_recusa_de_nome_apos_upload(
        resposta, resposta.locator("#fileArquivo"), resposta.get_by_role("button", name="Adicionar").first,
        resposta.locator("#tbDocumento"),
    )
