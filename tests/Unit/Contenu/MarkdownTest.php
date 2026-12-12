<?php

declare(strict_types=1);

namespace Tests\Unit\Contenu;

use App\Modules\Contenu\Markdown;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class MarkdownTest extends TestCase
{
    #[Test]
    public function unTexteVideDonneUnHtmlVide(): void
    {
        self::assertSame('', Markdown::toHtml(null));
        self::assertSame('', Markdown::toHtml("  \n\n "));
    }

    #[Test]
    public function lesTitresParagraphesEtRetoursALaLigneSontConvertis(): void
    {
        $html = Markdown::toHtml("# Grand titre\n## Titre\n### Sous-titre\n#### Petit\n\nLigne un\nligne deux\n\nAutre paragraphe");

        self::assertSame(
            "<h2>Grand titre</h2>\n<h2>Titre</h2>\n<h3>Sous-titre</h3>\n<h3>Petit</h3>\n<p>Ligne un<br>\nligne deux</p>\n<p>Autre paragraphe</p>",
            $html,
        );
    }

    #[Test]
    public function grasEtItaliqueSansToucherAuxMotsComposes(): void
    {
        self::assertSame(
            '<p><strong>gras</strong>, <strong>aussi</strong>, <em>italique</em>, <em>aussi</em>, nom_de_variable, 2 * 3 * 4</p>',
            Markdown::toHtml('**gras**, __aussi__, *italique*, _aussi_, nom_de_variable, 2 * 3 * 4'),
        );
    }

    #[Test]
    public function lesListesSontConverties(): void
    {
        self::assertSame(
            "<ul>\n<li>un</li>\n<li>deux suite</li>\n</ul>\n<ol>\n<li>premier</li>\n<li>second</li>\n</ol>",
            Markdown::toHtml("- un\n* deux\n  suite\n1. premier\n2) second"),
        );
    }

    #[Test]
    public function lesLiensAutorisesSontConservesEtEchappes(): void
    {
        self::assertSame(
            '<p><a href="https://kia-ci.com/modeles?a=1&amp;b=2">site</a> <a href="/location">location</a> '
            . '<a href="tel:+2252720000000">appeler</a> <a href="mailto:contact@kia-ci.com">écrire</a> '
            . '<strong>voir <a href="/promo">la <em>promo</em></a></strong></p>',
            Markdown::toHtml('[site](https://kia-ci.com/modeles?a=1&b=2) [location](/location) [appeler](tel:+2252720000000) '
                . '[écrire](mailto:contact@kia-ci.com) **voir [la *promo*](/promo)**'),
        );
    }

    #[Test]
    public function leHtmlSaisiEstToujoursEchappe(): void
    {
        $html = Markdown::toHtml("<script>alert('x')</script>\n\n<img src=x onerror=alert(1)>\n\n## <b onclick=\"x\">titre</b>");

        self::assertStringNotContainsString('<script', $html);
        self::assertStringNotContainsString('<img', $html);
        self::assertStringNotContainsString('<b ', $html);
        self::assertStringContainsString('&lt;script&gt;alert(&#039;x&#039;)&lt;/script&gt;', $html);
        self::assertStringContainsString('<h2>&lt;b onclick=&quot;x&quot;&gt;titre&lt;/b&gt;</h2>', $html);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function liensDangereux(): iterable
    {
        yield 'javascript' => ['[clic](javascript:alert(1))'];
        yield 'javascript en majuscules' => ['[clic](JaVaScRiPt:alert(1))'];
        yield 'javascript encodé' => ['[clic](&#106;avascript:alert(1))'];
        yield 'data' => ['[clic](data:text/html;base64,PHNjcmlwdD4=)'];
        yield 'vbscript' => ['[clic](vbscript:msgbox)'];
        yield 'autre site sans schéma' => ['[clic](//evil.example)'];
        yield 'antislash' => ['[clic](/\evil.example)'];
        yield 'ftp' => ['[clic](ftp://evil.example)'];
    }

    #[Test]
    #[DataProvider('liensDangereux')]
    public function unLienDangereuxResteDuTexteSansLien(string $source): void
    {
        $html = Markdown::toHtml($source);

        self::assertStringNotContainsString('<a', $html);
        self::assertStringNotContainsString('href', $html);
    }

    #[Test]
    public function unGuillemetDansUneAdresseNePeutPasAjouterDAttribut(): void
    {
        $html = Markdown::toHtml('[x](https://kia-ci.com/"onmouseover="alert(1))');

        self::assertStringNotContainsString('" onmouseover', $html);
        self::assertStringNotContainsString('"onmouseover="', $html);
        self::assertMatchesRegularExpression('/^<p>(?:[^<]|<a href="[^"]*">x<\/a>)*<\/p>$/', $html);
    }

    #[Test]
    public function lesCaracteresDeControleEtLUtf8InvalideSontNeutralises(): void
    {
        $html = Markdown::toHtml("A\x01B\x00C \xC3\x28 [x](https://a.ci)");

        self::assertStringStartsWith('<p>ABC ', $html);
        self::assertTrue(mb_check_encoding($html, 'UTF-8'));
        self::assertStringContainsString('<a href="https://a.ci">x</a>', $html);
    }

    #[Test]
    public function safeUrlSuitUneListeBlanche(): void
    {
        self::assertSame('https://kia-ci.com', Markdown::safeUrl(' https://kia-ci.com '));
        self::assertSame('/modeles/sportage', Markdown::safeUrl('/modeles/sportage'));
        self::assertNull(Markdown::safeUrl('javascript:alert(1)'));
        self::assertNull(Markdown::safeUrl('https://'));
        self::assertNull(Markdown::safeUrl('mailto:pas-une-adresse'));
    }
}
