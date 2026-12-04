<?php

namespace App\Support;

/**
 * Asks Gmail's mail server whether an inbox exists. No email is sent: the
 * conversation stops once Gmail has accepted or refused the recipient.
 */
class GmailInbox
{
    private const TIMEOUT = 3;

    /** True only when Gmail clearly says there is no such inbox. Any doubt is false. */
    public function isMissing(string $email): bool
    {
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        $socket = @stream_socket_client('tcp://gmail-smtp-in.l.google.com:25', $errno, $error, self::TIMEOUT);
        if (! $socket) {
            return false;
        }
        stream_set_timeout($socket, self::TIMEOUT);

        $reply = $this->read($socket);
        $domain = parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost';
        foreach (["EHLO {$domain}", 'MAIL FROM:<>', "RCPT TO:<{$email}>"] as $command) {
            if (! str_starts_with($reply, '2')) {
                break;
            }
            @fwrite($socket, $command."\r\n");
            $reply = $this->read($socket);
        }
        @fwrite($socket, "QUIT\r\n");
        fclose($socket);

        // 5.1.1 = no such account, 5.2.1 = account disabled.
        return preg_match('/^550[ -]5\.(1\.1|2\.1)\b/', $reply) === 1;
    }

    /** @param resource $socket */
    private function read($socket): string
    {
        $reply = '';
        while (($line = fgets($socket, 1024)) !== false) {
            $reply .= $line;
            if (substr($line, 3, 1) !== '-') {
                break;
            }
        }

        return $reply;
    }
}
