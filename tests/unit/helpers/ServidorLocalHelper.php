<?php

/**
 * Helpers de servidor local: sobem, em uma porta livre de 127.0.0.1, um servidor PHP embutido com um roteador de teste
 * ou um servidor TLS com certificado autoassinado, e derrubam todos no pararServidores, chamado no tearDown.
 */
trait ServidorLocalHelper
{
    /** @var list<resource> */
    private array $arrServidores = [];

    /** @var list<string> */
    private array $arrArquivosTemporarios = [];

    /**
     * Servidor PHP embutido com o roteador informado. Devolve o endereço base, como http://127.0.0.1:8123.
     */
    protected function subirServidorPhp(string $strRoteador): string
    {
        $strServidor = self::reservarPorta();
        $objProcesso = proc_open(['php', '-S', $strServidor, $strRoteador], [1 => ['file', '/dev/null', 'w'], 2 => ['pipe', 'w']], $arrPipes);
        $this->arrServidores[] = $objProcesso;
        // O servidor escreve no stderr a linha de início quando já aceita conexões
        fgets($arrPipes[2]);

        return 'http://' . $strServidor;
    }

    /**
     * Servidor TLS com certificado autoassinado, que nenhum cliente com verificação de certificado deve aceitar.
     * Devolve o endereço base, como https://127.0.0.1:8124.
     */
    protected function subirServidorTlsAutoassinado(): string
    {
        $strPrefixo = sys_get_temp_dir() . '/md-pet-tls-' . getmypid() . '-' . count($this->arrServidores);
        $this->arrArquivosTemporarios[] = $strPrefixo . '.crt';
        $this->arrArquivosTemporarios[] = $strPrefixo . '.key';
        exec('openssl req -x509 -newkey rsa:2048 -nodes -days 1 -subj /CN=127.0.0.1 -keyout ' . escapeshellarg($strPrefixo . '.key')
            . ' -out ' . escapeshellarg($strPrefixo . '.crt') . ' 2>/dev/null');

        $strServidor = self::reservarPorta();
        $objProcesso = proc_open(
            ['openssl', 's_server', '-quiet', '-www', '-accept', explode(':', $strServidor)[1], '-cert', $strPrefixo . '.crt', '-key', $strPrefixo . '.key'],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $arrPipes
        );
        $this->arrServidores[] = $objProcesso;
        // Sem a linha de início no modo silencioso: aguarda a porta abrir, sem passar pelo tratador de avisos da InfraPHP
        for ($i = 0; $i < 50 && !self::portaAberta($strServidor); $i++) {
            usleep(100000);
        }

        return 'https://' . $strServidor;
    }

    protected function pararServidores(): void
    {
        foreach ($this->arrServidores as $objProcesso) {
            proc_terminate($objProcesso);
            proc_close($objProcesso);
        }
        foreach ($this->arrArquivosTemporarios as $strArquivo) {
            if (is_file($strArquivo)) {
                unlink($strArquivo);
            }
        }
        $this->arrServidores = [];
        $this->arrArquivosTemporarios = [];
    }

    private static function reservarPorta(): string
    {
        $objSocket = stream_socket_server('tcp://127.0.0.1:0');
        $strServidor = stream_socket_get_name($objSocket, false);
        fclose($objSocket);

        return $strServidor;
    }

    private static function portaAberta(string $strServidor): bool
    {
        set_error_handler(static fn(): bool => true);
        try {
            $objConexao = stream_socket_client('tcp://' . $strServidor, $numErro, $strErro, 0.2);
        } finally {
            restore_error_handler();
        }

        if ($objConexao === false) {
            return false;
        }
        fclose($objConexao);

        return true;
    }
}
