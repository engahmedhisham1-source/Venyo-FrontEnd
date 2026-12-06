<?php

namespace App\Listeners;

use Illuminate\Mail\Events\MessageSending;

/**
 * Last-mile hygiene on every outgoing message.
 *
 * Spam filters — Outlook's especially — penalise HTML-only mail and mail with
 * no unsubscribe affordance. Doing it here means every notification benefits
 * without each one having to remember.
 */
class PrepareOutgoingMail
{
    public function handle(MessageSending $event): void
    {
        $message = $event->message;

        $this->addPlainTextPart($message);
        $this->addUnsubscribeHeaders($message);
    }

    /**
     * Give HTML-only messages a readable text/plain alternative.
     */
    private function addPlainTextPart($message): void
    {
        if ($message->getTextBody() !== null) {
            return;
        }

        $html = $message->getHtmlBody();

        if (!is_string($html) || $html === '') {
            return;
        }

        $message->text($this->htmlToText($html));
    }

    /**
     * A rough but readable text rendering: keep the words and the links, drop
     * the table scaffolding these email templates are built from.
     */
    private function htmlToText(string $html): string
    {
        // Anything invisible carries no meaning in the text part.
        $text = preg_replace('#<(script|style|head)\b[^>]*>.*?</\1>#is', ' ', $html);

        // Keep link targets, since a text reader cannot click the anchor text.
        $text = preg_replace_callback(
            '#<a\b[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)</a>#is',
            function ($m) {
                $label = trim(html_entity_decode(strip_tags($m[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $href = trim($m[1]);

                if ($label === '' || $label === $href) {
                    return ' ' . $href . ' ';
                }

                return ' ' . $label . ' (' . $href . ') ';
            },
            $text
        );

        // Block-level tags become line breaks so the result is not one long line.
        $text = preg_replace('#</(p|div|tr|h1|h2|h3|h4|li|table)>#i', "\n", $text);
        $text = preg_replace('#<br\s*/?>#i', "\n", $text);

        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        // Collapse the whitespace the table markup leaves behind.
        $text = preg_replace('/[ \t\x{00A0}]+/u', ' ', $text);
        $text = preg_replace('/ ?\n ?/', "\n", $text);
        $text = preg_replace('/\n{3,}/', "\n\n", $text);

        return trim($text);
    }

    /**
     * One-click unsubscribe pointing at support. These are transactional mails,
     * so the header is about deliverability and courtesy, not a mailing list.
     */
    private function addUnsubscribeHeaders($message): void
    {
        $headers = $message->getHeaders();

        if ($headers->has('List-Unsubscribe')) {
            return;
        }

        $support = config('mail.from.address', 'support@venyo.site');

        $headers->addTextHeader(
            'List-Unsubscribe',
            '<mailto:' . $support . '?subject=unsubscribe>'
        );
    }
}
