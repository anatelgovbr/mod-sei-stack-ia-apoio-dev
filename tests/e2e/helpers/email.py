"""Leitura dos e-mails que o SEI do e2e enviou, no servidor de e-mail de teste do serviço smtp."""
import json
from urllib.request import urlopen

SERVIDOR_DE_EMAIL = "http://smtp:1080"


def contar_emails(assunto: str) -> int:
    """Devolve quantos e-mails com o assunto informado o servidor de e-mail de teste recebeu."""
    with urlopen(f"{SERVIDOR_DE_EMAIL}/messages") as resposta:
        return len([mensagem for mensagem in json.load(resposta) if mensagem["subject"] == assunto])


def ler_email(assunto: str) -> dict:
    """Devolve os destinatários e o corpo do e-mail mais recente com o assunto informado."""
    with urlopen(f"{SERVIDOR_DE_EMAIL}/messages") as resposta:
        mensagens = [mensagem for mensagem in json.load(resposta) if mensagem["subject"] == assunto]
    assert mensagens, f"Nenhum e-mail com o assunto: {assunto}"
    with urlopen(f"{SERVIDOR_DE_EMAIL}/messages/{mensagens[-1]['id']}.plain") as resposta:
        corpo = resposta.read().decode("latin-1")
    return {"para": mensagens[-1]["recipients"], "corpo": corpo}
