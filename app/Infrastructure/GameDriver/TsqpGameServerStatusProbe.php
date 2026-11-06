<?php

declare(strict_types=1);

namespace App\Infrastructure\GameDriver;

use App\Domain\GameDriver\Contracts\GameServerStatusProbeInterface;
use DOMDocument;

final class TsqpGameServerStatusProbe implements GameServerStatusProbeInterface
{
    // Two-byte little-endian payload length, protocol ID, XML selector, then ASCII "info".
    private const string REQUEST = "\x06\x00\xff\xffinfo";

    private const int TIMEOUT_SECONDS = 2;

    private const int MAX_RESPONSE_BYTES = 32768;

    /** Read the raw XML reply from a trusted, operator-configured TSQP address. */
    public function responds(string $host, int $port): bool
    {
        $address = str_contains($host, ':') ? "[{$host}]" : $host;
        // Socket warnings are expected on unreachable hosts and must not expose endpoint details.
        set_error_handler(static fn (): bool => true, E_WARNING);
        try {
            $reply = $this->exchange("tcp://{$address}:{$port}");
        } finally {
            restore_error_handler();
        }

        return $reply !== null && $this->isStatusReply($reply);
    }

    /** Open one connection, send the TSQP request and read its bounded reply. */
    private function exchange(string $address): ?string
    {
        $socket = stream_socket_client($address, timeout: self::TIMEOUT_SECONDS);
        if ($socket === false) {
            return null;
        }

        try {
            stream_set_timeout($socket, self::TIMEOUT_SECONDS);
            if (fwrite($socket, self::REQUEST) !== strlen(self::REQUEST)) {
                return null;
            }

            return $this->readReply($socket);
        } finally {
            fclose($socket);
        }
    }

    /**
     * Limit both the total read time and response size, including when bytes arrive in multiple packets.
     *
     * @param  resource  $socket
     */
    private function readReply($socket): ?string
    {
        $deadline = hrtime(true) + self::TIMEOUT_SECONDS * 1_000_000_000;
        $reply = '';
        while (! feof($socket)) {
            $remaining = (int) (($deadline - hrtime(true)) / 1000);
            if ($remaining <= 0) {
                return null;
            }

            stream_set_timeout($socket, intdiv($remaining, 1_000_000), $remaining % 1_000_000);
            $chunk = fread($socket, 4096);
            if ($chunk === false || ($chunk === '' && ! feof($socket))) {
                return null;
            }

            $reply .= $chunk;
            if (strlen($reply) > self::MAX_RESPONSE_BYTES) {
                return null;
            }
        }

        return $reply;
    }

    /** Accept only a TSQP response with uptime and a numeric player count; never expose the received metadata. */
    private function isStatusReply(string $reply): bool
    {
        if ($reply === '' || str_contains($reply, "\0") || stripos($reply, '<!DOCTYPE') !== false) {
            return false;
        }

        $document = new DOMDocument;
        if (! $document->loadXML($reply, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            return false;
        }

        $status = $document->documentElement;

        return $status?->tagName === 'tsqp'
            && ctype_digit($status->getElementsByTagName('serverinfo')->item(0)?->getAttribute('uptime') ?? '')
            && ctype_digit($status->getElementsByTagName('players')->item(0)?->getAttribute('online') ?? '');
    }
}
