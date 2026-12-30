<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

// Stored text (typed in JCT HUB or sent by H-Mate) echoed into a Markdown email. Blade's {{ }}
// HTML-escapes it, but the email is then read as Markdown, so "[x](https://...)" in a ticket
// subject would become a link and "**x**" bold. Each character Markdown would read as markup is
// written as a character reference instead: Markdown and the mail client show it as the plain
// character, and the plain-text part decodes it back.
//
// Not Markdown::withSecuredEncoding(): it escapes only [, < and >, and the email views compiled
// by php artisan view:cache (run on deploy) do not use it.
class MailMarkdown
{
    // Anywhere: backslash escapes, code, emphasis, links, table pipes and # (a trailing " #" would
    // close a heading; the # of the &#039; e() writes is left alone). At the start of a line
    // (after up to 9 digits, for "1." lists): lists, rules, setext underlines and code fences.
    // e() has made < > & entities, which rules out HTML, autolinks and block quotes.
    private const MARKUP = '/[\\\\`*_\[\]|]|(?<!&)#|^[ \t]*\d{0,9}\K[+=~.)-]/m';

    public static function text(mixed $value): HtmlString
    {
        // Indentation (4 spaces or a tab) at the start of a line would start a code block.
        $text = preg_replace(['/\r\n?/', '/^[ \t]+/m'], ["\n", ' '], e($value));
        $text = preg_replace_callback(self::MARKUP, fn ($m) => '&#' . ord($m[0]) . ';', $text);

        // Each line break shows as one, as on the app's pages: a hard break (two spaces before it).
        // A blank line gets a space reference so it is not a paragraph break, which would end the
        // template's own bold or list item around the value.
        return new HtmlString(str_replace("\n", "  \n", preg_replace('/\n ?(?=\n)/', "\n&#32;", $text)));
    }

    // A table cell: also on one line, so a line break cannot end the row.
    public static function cell(mixed $value): HtmlString
    {
        return self::text(preg_replace('/[ \t]*[\r\n]+[ \t]*/', ' ', (string) $value));
    }
}
