<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(DocumentoINT::class)]
final class DocumentoINTTest extends BaseTest
{
    #[DataProvider('nomesParaVisualizacao')]
    public function testClassificaSomenteMarkdownEVideo(string $strNome, ?string $strEsperado): void
    {
        $strNomeAnexo = $strNome;

        $strResultado = DocumentoINT::obterVisualizacaoAnexo($strNomeAnexo);

        self::assertSame($strEsperado, $strResultado);
    }

    public static function nomesParaVisualizacao(): iterable
    {
        yield 'markdown minusculo' => ['manual.md', 'markdown'];
        yield 'markdown maiusculo' => ['manual.MD', 'markdown'];
        yield 'markdown caixa mista' => ['manual.Md', 'markdown'];
        yield 'video do core' => ['filme.MOV', 'video'];
        yield 'video complementar' => ['filme.WeBm', 'video'];
        yield 'nome vazio' => ['', null];
        yield 'sem extensao' => ['mp4', null];
        yield 'extensao incompleta' => ['arquivo.', null];
        yield 'dupla extensao nao libera markdown' => ['manual.md.txt', null];
        yield 'html permanece legado' => ['pagina.html', null];
        yield 'pdf permanece legado' => ['documento.pdf', null];
        yield 'imagem permanece legado' => ['foto.png', null];
        yield 'audio nao e video' => ['som.mp3', null];
        yield 'aplicativo nao e video' => ['programa.exe', null];
        yield 'desconhecido' => ['arquivo.xyzzy', null];
    }

    #[DataProvider('nomesParaMimeVideo')]
    public function testObtemMimeSomenteDeVideo(string $strNome, ?string $strEsperado): void
    {
        $strNomeAnexo = $strNome;

        $strResultado = DocumentoINT::obterMimeVisualizacaoVideo($strNomeAnexo);

        self::assertSame($strEsperado, $strResultado);
    }

    public static function nomesParaMimeVideo(): iterable
    {
        yield 'avi do core' => ['filme.avi', 'video/x-msvideo'];
        yield 'mpeg do core' => ['filme.mpeg', 'video/mpeg'];
        yield 'mpg do core' => ['filme.mpg', 'video/mpeg'];
        yield 'mp4 do core' => ['filme.MP4', 'video/mp4'];
        yield 'quicktime do core' => ['filme.mov', 'video/quicktime'];
        yield 'qt do core' => ['filme.qt', 'video/quicktime'];
        yield 'fli do core fora da lista local' => ['filme.fli', 'video/x-fli'];
        yield 'movie do core' => ['filme.movie', 'video/x-sgi-movie'];
        yield 'mpe do core' => ['filme.mpe', 'video/mpeg'];
        yield 'viv do core' => ['filme.viv', 'video/vnd.vivo'];
        yield 'vivo do core' => ['filme.vivo', 'video/vnd.vivo'];
        yield 'm4v complementar' => ['filme.M4V', 'video/mp4'];
        yield 'webm complementar' => ['filme.WEBM', 'video/webm'];
        yield 'ogv complementar' => ['filme.ogv', 'video/ogg'];
        yield '3gp complementar' => ['filme.3gp', 'video/3gpp'];
        yield '3g2 complementar' => ['filme.3g2', 'video/3gpp2'];
        yield 'mkv complementar' => ['filme.mkv', 'video/x-matroska'];
        yield 'markdown nao e video' => ['manual.md', null];
        yield 'audio nao e video' => ['som.mp3', null];
        yield 'flash permanece legado' => ['animacao.swf', null];
        yield 'wmv sem mime de video no core' => ['filme.wmv', null];
        yield 'sem extensao' => ['webm', null];
        yield 'extensao desconhecida' => ['arquivo.xyzzy', null];
        yield 'extensao dupla final nao video' => ['filme.mp4.txt', null];
        yield 'nome vazio' => ['', null];
    }

    #[DataProvider('nomesParaIcone')]
    public function testSelecionaIconeMarkdownEPreservaIconesLegados(string $strNome, ?string $strConstante): void
    {
        $strEsperado = $strConstante === null ? null : constant(Icone::class . '::' . $strConstante);

        $strResultado = DocumentoINT::selecionarIconeAnexo($strNome);

        self::assertSame($strEsperado, $strResultado);
    }

    public static function nomesParaIcone(): iterable
    {
        yield 'markdown minusculo' => ['manual.md', 'DOCUMENTO_MARKDOWN'];
        yield 'markdown maiusculo' => ['manual.MD', 'DOCUMENTO_MARKDOWN'];
        yield 'markdown caixa mista' => ['manual.mD', 'DOCUMENTO_MARKDOWN'];
        yield 'word legado' => ['arquivo.docx', 'DOCUMENTO_WORD'];
        yield 'imagem legada' => ['foto.jpg', 'DOCUMENTO_IMAGEM'];
        yield 'pdf legado' => ['arquivo.pdf', 'DOCUMENTO_PDF'];
        yield 'texto legado' => ['arquivo.txt', 'DOCUMENTO_TXT'];
        yield 'html legado' => ['arquivo.html', 'DOCUMENTO_HTML'];
        yield 'video legado' => ['filme.mp4', 'DOCUMENTO_VIDEO'];
        yield 'flash legado' => ['animacao.swf', 'DOCUMENTO_VIDEO'];
        yield 'wmv legado' => ['filme.wmv', 'DOCUMENTO_VIDEO'];
        yield 'audio legado' => ['som.mp3', 'DOCUMENTO_AUDIO'];
        yield 'zip legado' => ['arquivo.zip', 'DOCUMENTO_ZIP'];
        yield 'video complementar preserva default' => ['filme.webm', null];
        yield 'extensao dupla preserva ultimo sufixo' => ['manual.md.txt', 'DOCUMENTO_TXT'];
        yield 'desconhecido preserva default' => ['arquivo.xyzzy', null];
        yield 'sem extensao preserva default' => ['md', null];
        yield 'nome vazio preserva default' => ['', null];
    }

    #[DataProvider('caminhosDoIcone')]
    public function testReferenciaImagemMarkdownUnicaNoCatalogo(string $strCaminho): void
    {
        $strEsperado = DIR_SEI_SVG . $strCaminho . '?' . Icone::VERSAO;

        $strResultado = Icone::DOCUMENTO_MARKDOWN;

        self::assertSame($strEsperado, $strResultado);
    }

    public static function caminhosDoIcone(): iterable
    {
        yield 'imagem unica independente do esquema' => ['/documento_markdown.svg'];
    }
}
