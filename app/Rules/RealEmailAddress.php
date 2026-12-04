<?php

namespace App\Rules;

use App\Support\GmailInbox;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Validator;

/**
 * For self-registration: the email must be one that can actually receive mail.
 * Catches common typos of big providers ("gmial.com"), throwaway inboxes, and
 * (when auth.registration_email_dns is on) domains with no mail server, e.g.
 * "abc@abc.com"-style dummies, and Gmail addresses that do not exist. Only
 * Gmail is asked about the inbox itself.
 */
class RealEmailAddress implements ValidationRule
{
    /** Typo => the domain they almost certainly meant. */
    private const TYPOS = [
        'gmial.com' => 'gmail.com', 'gamil.com' => 'gmail.com', 'gmai.com' => 'gmail.com',
        'gmail.co' => 'gmail.com', 'gmail.con' => 'gmail.com', 'gmail.cm' => 'gmail.com',
        'gmaill.com' => 'gmail.com', 'gnail.com' => 'gmail.com', 'gmal.com' => 'gmail.com',
        'yaho.com' => 'yahoo.com', 'yahoo.con' => 'yahoo.com', 'yahooo.com' => 'yahoo.com',
        'hotmial.com' => 'hotmail.com', 'hotmai.com' => 'hotmail.com', 'hotmail.con' => 'hotmail.com',
        'outlok.com' => 'outlook.com', 'outlook.con' => 'outlook.com',
        'icloud.con' => 'icloud.com', 'iclod.com' => 'icloud.com',
    ];

    /** Throwaway / temporary inbox services. */
    private const DISPOSABLE = [
        'mailinator.com', 'guerrillamail.com', 'guerrillamail.net', 'sharklasers.com', '10minutemail.com',
        'temp-mail.org', 'tempmail.com', 'tempmail.net', 'throwawaymail.com', 'yopmail.com', 'getnada.com',
        'trashmail.com', 'dispostable.com', 'maildrop.cc', 'fakeinbox.com', 'mintemail.com', 'mohmal.com',
        'emailondeck.com', 'tempr.email', 'discard.email', 'mailnesia.com', 'spamgourmet.com', 'moakt.com',
    ];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $email = strtolower(trim((string) $value));
        $domain = substr(strrchr($email, '@') ?: '', 1);
        if ($domain === '') {
            return; // the 'email' rule reports the bad format
        }

        if (isset(self::TYPOS[$domain])) {
            $fail('Please check the email address. Did you mean '.strstr($email, '@', true).'@'.self::TYPOS[$domain].'?');

            return;
        }

        if (in_array($domain, self::DISPOSABLE, true)) {
            $fail('Please use your own email address, not a temporary or sample one.');

            return;
        }

        if (! config('auth.registration_email_dns', true)) {
            return;
        }

        if (in_array($domain, ['gmail.com', 'googlemail.com'], true)) {
            if (app(GmailInbox::class)->isMissing($email)) {
                $fail('This email address does not exist. Please enter an existing email address.');
            }

            return;
        }

        if (Validator::make(['e' => $email], ['e' => 'email:dns'])->fails()) {
            $fail('This email address cannot receive emails. Please check it, or use another email address.');
        }
    }
}
