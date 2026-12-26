"""Passos do Peticionamento usados em mais de um teste: assinatura, falha provocada pela tela, conferência do rollback e
limite de tamanho do PDF."""
import os
import re
import time
import unicodedata
from contextlib import contextmanager
from typing import Iterator

from playwright.sync_api import FrameLocator, Locator, Page, expect

from helpers.email import ler_email
from helpers.login import SENHA_USUARIO_EXTERNO, entrar_no_sei

RECIBOS = re.compile("acao=md_pet_usu_ext_recibo_listar")
# Segundos com a tela parada nos pontos principais, no make assistir_testes_e2e. Nos demais comandos, nenhum.
PAUSA_PARA_ASSISTIR = float(os.environ.get("E2E_PAUSA_SEGUNDOS", "0"))
SEPARADOR_DE_COLUNAS = "\u00b1"
TIPO_DE_DOCUMENTO_INEXISTENTE = "999999"
# Complemento do Tipo de Documento com 36 caracteres, com cada letra acentuada em um caractere só, como sai do teclado.
COMPLEMENTO_DIGITADO = "Procuração e alteração contratual 26"
# O mesmo texto com o acento separado da letra, como vem de PDF e de macOS: 40 caracteres para o navegador, que envia cada
# acento separado como uma sequência &#NNN;, porque a página é ISO-8859-1. O texto chega ao servidor com 60 bytes (RT-PET-024).
COMPLEMENTO_COLADO = unicodedata.normalize("NFD", COMPLEMENTO_DIGITADO)
MENSAGEM_DO_CARACTERE_NAO_ACEITO = (
    'O campo "Complemento do Tipo de Documento" contém caracteres que o SEI não aceita. Tente digitar em vez de copiar e '
    "colar."
)
# Arquivo vazio com marcação e "&" no nome, que aparece na recusa sem "<", ">" e "&" (RT-PET-027). Sem barra: o PHP descarta
# o nome do arquivo enviado até a última barra.
NOME_DO_ARQUIVO_VAZIO = "<b>vazio<b> & anexo.pdf"
RECUSA_DO_ARQUIVO_VAZIO = 'O arquivo "bvaziob  anexo.pdf" está vazio. Escolha um arquivo com conteúdo.'
# Arquivo carregado que some da área temporária antes da conclusão (RT-PET-026).
MENSAGEM_DO_ARQUIVO_INDISPONIVEL = (
    "Entre o carregamento dos arquivos e a conclusão passou-se muito tempo e o arquivo carregado não está mais disponível "
    "para concluir o Peticionamento. Feche essa janela e repita o procedimento do início."
)
ADMINISTRADOR_DO_SEI = "<teste@dominio.gov.br>"
PDF = (
    b"%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n"
    b"3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 200 200]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n"
)


# PDF válido com exatamente o tamanho informado, completado por um fluxo de zeros.
def montar_pdf(tamanho_em_bytes: int) -> bytes:
    def montar(tamanho_do_fluxo: int) -> bytes:
        return (
            b"%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n"
            b"3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 200 200]>>endobj\n"
            + f"4 0 obj<</Length {tamanho_do_fluxo}>>stream\n".encode()
            + b"0" * tamanho_do_fluxo
            + b"\nendstream\nendobj\ntrailer<</Root 1 0 R>>\n%%EOF\n"
        )

    tamanho_do_fluxo = tamanho_em_bytes - len(montar(0))
    pdf = montar(tamanho_do_fluxo)
    return montar(tamanho_do_fluxo - (len(pdf) - tamanho_em_bytes))


# 1,5 MB: acima do limite de 1 MB que os testes gravam para o PDF e abaixo do limite de upload do módulo.
PDF_ACIMA_DO_LIMITE = montar_pdf(1536 * 1024)
LIMITE_DO_PDF_EM_MB = "1"
# 3 MB: acima do limite do módulo de 1 MB e do limite do PDF de 2 MB, com o limite do módulo como o que vale.
PDF_ACIMA_DOS_DOIS_LIMITES = montar_pdf(3 * 1024 * 1024)
LIMITE_DO_MODULO_EM_MB = "1"
LIMITE_DO_PDF_ACIMA_DO_MODULO_EM_MB = "2"


def assinar_na_janela(page: Page) -> FrameLocator:
    """Assina na janela aberta pelo Peticionar, com o cargo e a senha do usuário externo, e devolve a janela."""
    assinatura = page.frame_locator("iframe[name='modal-frame']")
    assinatura.locator("#selCargo").select_option(index=1)
    assinatura.locator("#pwdsenhaSEI").fill(SENHA_USUARIO_EXTERNO)
    assinatura.get_by_role("button", name="Assinar").first.click()
    return assinatura


def assinar_de_novo(assinatura: FrameLocator) -> None:
    """Assina outra vez na janela que mostrou a falha, como o usuário que segue a mensagem e tenta novamente."""
    assinatura.locator("#pwdsenhaSEI").fill(SENHA_USUARIO_EXTERNO)
    assinatura.get_by_role("button", name="Assinar").first.click()


def definir_lista(lista: Locator, valor: str) -> None:
    """Grava o valor no campo oculto da lista de documentos."""
    lista.evaluate("(campo, valor) => { campo.value = valor; }", valor)


def trocar_coluna(lista: Locator, coluna: int, valor: str) -> str:
    """Troca uma coluna da lista de documentos, depois do upload, e devolve a lista original para a nova tentativa."""
    lista_original = lista.input_value()
    colunas = lista_original.split(SEPARADOR_DE_COLUNAS)
    colunas[coluna] = valor
    definir_lista(lista, SEPARADOR_DE_COLUNAS.join(colunas))
    return lista_original


def ler_processo_do_recibo(page: Page, tipo_peticionamento: str) -> str:
    """Espera a lista de recibos e lê, no recibo mais recente, o número do processo."""
    expect(page).to_have_url(RECIBOS, timeout=60_000)
    recibo = page.locator("table.infraTable tr.infraTrAcessada")
    expect(recibo).to_contain_text(tipo_peticionamento)
    time.sleep(PAUSA_PARA_ASSISTIR)
    return recibo.locator("td").nth(1).inner_text().strip()


def ler_rastreio_do_aviso_de_rollback(fluxo: str) -> str:
    """Devolve o UUID do rastro citado no aviso de rollback mais recente do fluxo."""
    email = ler_email(f"SEI Peticionamento: rollback acionado ({fluxo})")
    return re.search(r"Rastreio: pet=(\S+)", email["corpo"]).group(1)


def ler_rastro_no_log(page: Page, base_url: str, rastreio: str) -> list[str]:
    """O usuário interno pesquisa o UUID em Infra > Log e devolve o texto de cada linha do rastro."""
    contexto_interno = page.context.browser.new_context(base_url=base_url)
    usuario_interno = contexto_interno.new_page()
    entrar_no_sei(usuario_interno)

    usuario_interno.get_by_role("button", name="Infra", exact=True).click()
    usuario_interno.locator("a[link='infra_log_listar']").click()
    usuario_interno.locator("#txtTextoLog").fill(f"pet={rastreio}")
    usuario_interno.locator("#sbmPesquisar").first.click()
    linhas = usuario_interno.locator("#tblInfraLog td", has_text=f"[pet={rastreio}]")
    expect(linhas.first).to_be_visible()

    rastro = [texto.strip() for texto in linhas.all_inner_texts()]
    time.sleep(PAUSA_PARA_ASSISTIR)
    contexto_interno.close()
    return rastro


def ler_processo_do_aviso_de_rollback(fluxo: str, motivo: str) -> str:
    """Confere o aviso ao administrador do SEI, que só sai depois do rollback, com o motivo que o usuário recebeu e sem a
    trilha (ADR-PET-009), e devolve o processo citado nele."""
    time.sleep(PAUSA_PARA_ASSISTIR)
    email = ler_email(f"SEI Peticionamento: rollback acionado ({fluxo})")
    assert email["para"] == [ADMINISTRADOR_DO_SEI]
    assert "Rastreio: pet=" in email["corpo"]
    assert f"Motivo: {motivo}" in email["corpo"]
    assert "Trilha de Processamento" not in email["corpo"]
    return re.search(r"processo (\S+)", email["corpo"]).group(1)


def conferir_que_o_processo_nao_existe(page: Page, base_url: str, numero_processo: str) -> None:
    """O usuário interno pesquisa o número: o processo que existe abre direto, e o excluído cai na tela de Pesquisa."""
    contexto_interno = page.context.browser.new_context(base_url=base_url)
    usuario_interno = contexto_interno.new_page()
    entrar_no_sei(usuario_interno)

    usuario_interno.locator("#txtPesquisaRapida").fill(numero_processo)
    usuario_interno.locator("#txtPesquisaRapida").press("Enter")

    expect(usuario_interno.get_by_text("Texto para Pesquisa:")).to_be_visible()
    expect(usuario_interno.locator("#ifrArvore")).to_have_count(0)
    time.sleep(PAUSA_PARA_ASSISTIR)
    contexto_interno.close()


def abrir_item_do_menu(pagina: Page, acao: str) -> None:
    """Abre o item do menu pelo endereço assinado que está no link, sem clicar nos grupos do menu: com o --slowmo do make
    assistir_testes_e2e, o grupo aberto pelo clique não mostra o item a tempo."""
    pagina.goto(pagina.locator(f"a[link='{acao}']").first.evaluate("link => link.href"))
    expect(pagina).to_have_url(re.compile(f"acao={acao}"))


# Grava o tamanho máximo do PDF em Administração > Extensões de Arquivos Permitidas e devolve o valor anterior. Valor vazio
# volta o PDF ao limite geral do SEI para documento externo.
def definir_tamanho_maximo_do_pdf(administrador: Page, tamanho_em_mb: str) -> str:
    abrir_item_do_menu(administrador, "arquivo_extensao_listar")
    linha_do_pdf = administrador.locator("table.infraTable tr").filter(
        has=administrador.get_by_role("cell", name="pdf", exact=True)
    )
    linha_do_pdf.locator("a[href*='acao=arquivo_extensao_alterar']").click()

    tamanho_anterior = administrador.locator("#txtTamanhoMaximo").input_value()
    administrador.locator("#txtTamanhoMaximo").fill(tamanho_em_mb)
    administrador.locator("button[name='sbmAlterarArquivoExtensao']").first.click()
    expect(administrador).to_have_url(re.compile("acao=arquivo_extensao_listar"))
    return tamanho_anterior


def definir_tamanhos_maximos_do_modulo(administrador: Page, principal_em_mb: str, demais_em_mb: str) -> tuple[str, str]:
    """Grava os limites de Tamanho Máximo de Arquivos do Peticionamento e devolve os anteriores, do Documento Principal e
    dos Demais Documentos."""
    abrir_item_do_menu(administrador, "md_pet_tamanho_arquivo_cadastrar")

    anteriores = (
        administrador.locator("#txtValorDocPrincipal").input_value(),
        administrador.locator("#txtValorDocComplementar").input_value(),
    )
    administrador.locator("#txtValorDocPrincipal").fill(principal_em_mb)
    administrador.locator("#txtValorDocComplementar").fill(demais_em_mb)
    administrador.locator("#sbmCadastrarTamanhoArquivo").first.click()
    expect(administrador).to_have_url(re.compile("acao=md_pet_tamanho_arquivo_cadastrar"))
    return anteriores


@contextmanager
def limite_do_pdf(page: Page, base_url: str, tamanho_em_mb: str, limite_do_modulo_em_mb: str | None = None) -> Iterator[None]:
    """Grava o limite do PDF como o administrador do SEI, em outra sessão, e devolve o valor anterior no fim, mesmo quando o
    teste falha. Com limite_do_modulo_em_mb, grava também esse valor nos dois limites de Tamanho Máximo de Arquivos do
    Peticionamento, e devolve os anteriores no fim."""
    contexto_do_administrador = page.context.browser.new_context(base_url=base_url)
    administrador = contexto_do_administrador.new_page()
    entrar_no_sei(administrador)
    tamanho_original = definir_tamanho_maximo_do_pdf(administrador, tamanho_em_mb)
    limites_originais_do_modulo = None
    try:
        if limite_do_modulo_em_mb is not None:
            limites_originais_do_modulo = definir_tamanhos_maximos_do_modulo(
                administrador, limite_do_modulo_em_mb, limite_do_modulo_em_mb
            )
        yield
    finally:
        if limites_originais_do_modulo is not None:
            definir_tamanhos_maximos_do_modulo(administrador, *limites_originais_do_modulo)
        definir_tamanho_maximo_do_pdf(administrador, tamanho_original)
        contexto_do_administrador.close()


def escolher_e_ler_recusa_por_tamanho(
    page: Page,
    campo: Locator,
    botao: Locator,
    nome: str,
    verificar_na_tela: bool = True,
    conteudo: bytes = PDF_ACIMA_DO_LIMITE,
) -> tuple[str, list[str]]:
    """Escolhe o PDF acima do limite, clica em Adicionar e devolve o alerta e as requisições POST que o clique enviou ao
    servidor.

    O alerta é aceito no evento. Com a verificação da tela antes da transferência (ADR-PET-010), ele abre durante o clique,
    sem requisição ao servidor. Sem ela, como quando o JavaScript da tela é contornado, o arquivo é transferido e o alerta
    vem da recusa do upload.
    """
    if not verificar_na_tela:
        page.evaluate("() => { window.mdPetValidarTamanhoAntesDoUpload = function () { return true; }; }")

    requisicoes: list[str] = []

    # Só POST: as consultas de progresso do upload são GET
    def registrar_requisicao(requisicao) -> None:
        if requisicao.method == "POST":
            requisicoes.append(requisicao.url)

    page.on("request", registrar_requisicao)
    campo.set_input_files(files=[{"name": nome, "mimeType": "application/pdf", "buffer": conteudo}])
    with page.expect_event("dialog") as alerta:
        page.once("dialog", lambda dialogo: dialogo.accept())
        botao.click()
    page.remove_listener("request", registrar_requisicao)
    time.sleep(PAUSA_PARA_ASSISTIR)
    return alerta.value.message, requisicoes


def conferir_recusa_de_nome_apos_upload(page: Page, campo: Locator, botao: Locator, grade: Locator) -> None:
    """Confirma que o PDF foi transferido, recebeu a crítica do SEI e ficou fora da grade."""
    nome = "anexo-✔.pdf"
    campo.set_input_files(files=[{"name": nome, "mimeType": "application/pdf", "buffer": PDF}])

    with page.expect_response(lambda resposta: resposta.request.method == "POST" and "upload" in resposta.url) as upload:
        with page.expect_event("dialog", timeout=10_000) as alerta:
            page.once("dialog", lambda dialogo: dialogo.accept())
            botao.click()

    assert upload.value.ok
    assert alerta.value.message == "Nome do anexo possui caracteres especiais."
    expect(grade).not_to_contain_text(nome)
