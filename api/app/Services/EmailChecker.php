<?php

namespace App\Services;

/**
 * Release B: checks of an e-mail address BEFORE anything is sent to it.
 *
 *  1. Common spelling mistakes of the big mail services (gmial.com, hotmial.com ...).
 *  2. The part after the @ must be a domain that can really receive mail (it has a mail server).
 *
 * These checks cannot tell whether the name before the @ exists. An address that passes can still
 * bounce; the bounce is then recorded and the address is never used again.
 */
class EmailChecker
{
    /** Mail services so common that no lookup is needed. */
    protected const KNOWN = [
        'gmail.com', 'googlemail.com', 'yahoo.com', 'ymail.com', 'hotmail.com', 'outlook.com', 'live.com',
        'msn.com', 'icloud.com', 'me.com', 'aol.com', 'protonmail.com', 'proton.me',
    ];

    /** Misspelled domain => the domain that was almost certainly meant. */
    protected const TYPOS = [
        'gmial.com' => 'gmail.com', 'gmai.com' => 'gmail.com', 'gmal.com' => 'gmail.com', 'gamil.com' => 'gmail.com',
        'gnail.com' => 'gmail.com', 'gmail.co' => 'gmail.com', 'gmail.con' => 'gmail.com', 'gmail.cm' => 'gmail.com',
        'gmaill.com' => 'gmail.com', 'gmail.comm' => 'gmail.com', 'gmail.om' => 'gmail.com', 'gimail.com' => 'gmail.com',
        'gmil.com' => 'gmail.com', 'g.mail.com' => 'gmail.com', 'gmail.cim' => 'gmail.com', 'gmail.vom' => 'gmail.com',
        'hotmial.com' => 'hotmail.com', 'hotmai.com' => 'hotmail.com', 'hotmal.com' => 'hotmail.com',
        'hotmail.co' => 'hotmail.com', 'hotmail.con' => 'hotmail.com', 'hotmil.com' => 'hotmail.com', 'hotnail.com' => 'hotmail.com',
        'yaho.com' => 'yahoo.com', 'yahooo.com' => 'yahoo.com', 'yhoo.com' => 'yahoo.com', 'yahoo.co' => 'yahoo.com',
        'yahoo.con' => 'yahoo.com', 'yaho.co' => 'yahoo.com',
        'outlok.com' => 'outlook.com', 'outloo.com' => 'outlook.com', 'outlook.co' => 'outlook.com', 'outlook.con' => 'outlook.com',
        'iclod.com' => 'icloud.com', 'icloud.co' => 'icloud.com', 'icoud.com' => 'icloud.com', 'icloud.con' => 'icloud.com',
    ];

    protected static array $cache = [];
    protected static ?bool $lookupsWork = null;

    /** Returns a short reason when the address should not be used, or null when it passed. */
    public function problem(string $email): ?string
    {
        $email = strtolower(trim($email));
        $at = strrpos($email, '@');
        if ($at === false) {
            return 'Email is not valid';
        }
        $local = substr($email, 0, $at);
        $domain = substr($email, $at + 1);

        if (isset(self::TYPOS[$domain])) {
            return 'Email looks misspelled (' . $domain . '). Did you mean ' . $local . '@' . self::TYPOS[$domain] . '?';
        }
        if (in_array($domain, self::KNOWN, true)) {
            return null;
        }
        if ($this->domainReceivesMail($domain) === false) {
            return 'Email domain cannot receive mail (' . $domain . ')';
        }

        return null;
    }

    /** true = has a mail server, false = has none, null = could not be checked right now. */
    public function domainReceivesMail(string $domain): ?bool
    {
        if (array_key_exists($domain, self::$cache)) {
            return self::$cache[$domain];
        }
        if (!function_exists('checkdnsrr') || !$this->lookupsWork()) {
            return self::$cache[$domain] = null;
        }

        $ok = @checkdnsrr($domain . '.', 'MX') || @checkdnsrr($domain . '.', 'A');

        return self::$cache[$domain] = $ok;
    }

    /**
     * If the server cannot even find gmail.com, its lookups are broken right now. In that case
     * nothing is rejected, so a server problem can never throw away a restaurant's whole list.
     */
    protected function lookupsWork(): bool
    {
        if (self::$lookupsWork === null) {
            self::$lookupsWork = (bool) @checkdnsrr('gmail.com.', 'MX');
        }
        return self::$lookupsWork;
    }
}
