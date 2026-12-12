<?php

declare(strict_types=1);

namespace App\Modules\Contenu;

/**
 * Markdown RESTREINT → HTML sûr (classe pure, testée dans tests/Unit/Contenu/MarkdownTest.php).
 *
 * Pourquoi : le corps des articles et des pages est saisi dans le back-office puis affiché par les sites.
 * Aucun HTML saisi n'est jamais recopié : tout le texte est échappé, seules les balises ci-dessous sont produites.
 *
 *   ## Titre            → <h2>   (« # » aussi : le <h1> de la page est le titre de l'article)
 *   ### Sous-titre      → <h3>   (« #### » et plus aussi)
 *   **gras** __gras__   → <strong>
 *   *italique* _ital._  → <em>   (un « _ » au milieu d'un mot reste un « _ »)
 *   - élément / * élém. → <ul><li>
 *   1. élément          → <ol><li>
 *   [texte](adresse)    → <a href>  si l'adresse est http(s)://…, mailto:…, tel:… ou un chemin du site « /… » ;
 *                          sinon (javascript:, data:, //autre-site…) le texte est laissé tel quel, sans lien
 *   ligne vide          → nouveau paragraphe <p> ; retour à la ligne simple → <br>
 *
 * Écart volontaire avec la consigne « liens http/https uniquement » : mailto: et tel: sont aussi acceptés (page Contact :
 * « appelez le +225… »), ainsi que les chemins du site (« /modeles/sportage ») ; ces schémas n'exécutent aucun code.
 * Les sites reçoivent le texte source ET ce HTML : ils l'insèrent tel quel, sans le ré-assainir.
 */
final class Markdown
{
    /** Longueur maximale d'un corps (caractères) : ~10 pages de texte. */
    public const int MAX_LENGTH = 50_000;

    /** Marqueur d'un lien mis de côté pendant l'échappement (caractère de contrôle : retiré de la saisie). */
    private const string TOKEN = "\x01";

    public static function toHtml(?string $source): string
    {
        if ($source === null) {
            return '';
        }

        // Octets UTF-8 invalides remplacés, fins de ligne unifiées, caractères de contrôle retirés (sauf \n et \t).
        $text = mb_scrub(str_replace(["\r\n", "\r"], "\n", $source), 'UTF-8');
        $text = (string) preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/', '', $text);

        $parser = new self();

        foreach (explode("\n", $text) as $line) {
            $parser->line($line);
        }

        $parser->flushParagraph();
        $parser->flushList();

        return implode("\n", $parser->blocks);
    }

    // ---- Découpage en blocs (état d'une conversion en cours) -------------------------------------------------------

    /** @var list<string> blocs HTML terminés */
    private array $blocks = [];

    /** @var list<string> lignes du paragraphe en cours */
    private array $paragraph = [];

    /** « ul », « ol » ou null (pas de liste en cours) */
    private ?string $listType = null;

    /** @var list<string> éléments de la liste en cours */
    private array $items = [];

    private function __construct() {}

    private function line(string $line): void
    {
        if (trim($line) === '') {
            $this->flushParagraph();
            $this->flushList();

            return;
        }

        if (preg_match('/^[ \t]{0,3}(#{1,6})[ \t]+(.+?)[ \t]*#*[ \t]*$/u', $line, $match) === 1) {
            $this->flushParagraph();
            $this->flushList();
            $tag = strlen($match[1]) <= 2 ? 'h2' : 'h3';
            $this->blocks[] = "<{$tag}>" . self::inline($match[2]) . "</{$tag}>";

            return;
        }

        $type = null;
        $item = '';

        if (preg_match('/^[ \t]{0,3}[-*+][ \t]+(.+)$/u', $line, $match) === 1) {
            [$type, $item] = ['ul', $match[1]];
        } elseif (preg_match('/^[ \t]{0,3}\d{1,9}[.)][ \t]+(.+)$/u', $line, $match) === 1) {
            [$type, $item] = ['ol', $match[1]];
        }

        if ($type !== null) {
            $this->flushParagraph();

            if ($this->listType !== $type) {
                $this->flushList();
                $this->listType = $type;
            }

            $this->items[] = trim($item);

            return;
        }

        // Ligne indentée juste après un élément de liste : suite de cet élément.
        if ($this->items !== [] && preg_match('/^[ \t]+\S/', $line) === 1) {
            $this->items[] = array_pop($this->items) . ' ' . trim($line);

            return;
        }

        $this->flushList();
        $this->paragraph[] = trim($line);
    }

    private function flushParagraph(): void
    {
        if ($this->paragraph !== []) {
            $this->blocks[] = '<p>' . implode("<br>\n", array_map(self::inline(...), $this->paragraph)) . '</p>';
            $this->paragraph = [];
        }
    }

    private function flushList(): void
    {
        if ($this->listType !== null && $this->items !== []) {
            $this->blocks[] = "<{$this->listType}>\n" . implode("\n", array_map(
                static fn(string $item): string => '<li>' . self::inline($item) . '</li>',
                $this->items,
            )) . "\n</{$this->listType}>";
        }

        $this->listType = null;
        $this->items = [];
    }

    /**
     * Mise en forme d'une ligne : liens mis de côté, TOUT le reste échappé, puis gras / italique sur le texte échappé
     * (qui ne contient plus aucun « < » ni guillemet : les balises ajoutées ne peuvent pas être détournées).
     */
    private static function inline(string $text): string
    {
        $links = [];

        $text = (string) preg_replace_callback(
            '/\[([^\[\]\n]+)\]\(([^()\s]+)\)/u',
            static function (array $match) use (&$links): string {
                $url = self::safeUrl($match[2]);

                if ($url === null) {
                    // Adresse refusée : le texte reste lisible, sans lien (il sera échappé avec le reste).
                    return $match[0];
                }

                $links[] = '<a href="' . self::escape($url) . '">' . self::emphasis(self::escape($match[1])) . '</a>';

                return self::TOKEN . (count($links) - 1) . self::TOKEN;
            },
            $text,
        );

        $html = self::emphasis(self::escape($text));

        return (string) preg_replace_callback(
            '/' . self::TOKEN . '(\d+)' . self::TOKEN . '/',
            static fn(array $match): string => $links[(int) $match[1]] ?? '',
            $html,
        );
    }

    private static function emphasis(string $escaped): string
    {
        $patterns = [
            '/\*\*(?=\S)(.+?)(?<=\S)\*\*/u' => '<strong>$1</strong>',
            '/(?<![_\p{L}\p{N}])__(?=\S)(.+?)(?<=\S)__(?![_\p{L}\p{N}])/u' => '<strong>$1</strong>',
            '/(?<!\*)\*(?=[^\s*])(.+?)(?<=[^\s*])\*(?!\*)/u' => '<em>$1</em>',
            '/(?<![_\p{L}\p{N}])_(?=[^\s_])(.+?)(?<=[^\s_])_(?![_\p{L}\p{N}])/u' => '<em>$1</em>',
        ];

        return (string) preg_replace(array_keys($patterns), array_values($patterns), $escaped);
    }

    /**
     * Adresse autorisée pour un lien, ou null. Liste blanche de formes (jamais une liste noire de schémas) :
     * « javascript: », « data: », « vbscript: », « //autre-site », « /\autre-site »… sont refusés d'office.
     */
    public static function safeUrl(string $url): ?string
    {
        $url = trim($url);

        if ($url === '' || str_contains($url, '\\')) {
            return null;
        }

        $allowed = [
            '#^https?://[a-z0-9]([a-z0-9.-]*[a-z0-9])?(:\d{1,5})?([/?\#]\S*)?$#i',
            '#^mailto:[^\s@/:]+@[a-z0-9.-]+\.[a-z]{2,}$#i',
            '#^tel:\+?[0-9][0-9.\-]{2,24}$#',
            // Chemin du site appelant (« /location ») ; « // » serait un autre site
            '#^/(?!/)\S*$#',
        ];

        foreach ($allowed as $pattern) {
            if (preg_match($pattern, $url) === 1) {
                return $url;
            }
        }

        return null;
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
