<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Infrastructure\GameDriver\TsqpGameServerStatusProbe;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

final class TsqpGameServerStatusProbeTest extends TestCase
{
    #[DataProvider('replies')]
    public function test_probe_validates_the_wire_request_and_response(string $reply, bool $responds): void
    {
        $fixture = new Process([PHP_BINARY, '-r', <<<'PHP'
            $server = stream_socket_server('tcp://127.0.0.1:0');
            echo stream_socket_get_name($server, false), PHP_EOL;
            $client = stream_socket_accept($server, 4);
            if (!$client || bin2hex(stream_get_contents($client, 8)) !== '0600ffff696e666f') {
                exit(1);
            }
            fwrite($client, $argv[1]);
            fclose($client);
            PHP, $reply], timeout: 6);
        $fixture->start();

        try {
            self::assertTrue($fixture->waitUntil(
                static fn (string $type, string $buffer): bool => str_contains($buffer, "\n"),
            ));
            $port = (int) substr(strrchr(trim($fixture->getOutput()), ':') ?: ':0', 1);
            self::assertGreaterThan(0, $port);
            self::assertSame($responds, (new TsqpGameServerStatusProbe)->responds('127.0.0.1', $port));
            self::assertSame(0, $fixture->wait());
        } finally {
            $fixture->stop();
        }
    }

    /** @return array<string, array{string, bool}> */
    public static function replies(): array
    {
        return [
            'zero players is still online' => ['<tsqp><serverinfo uptime="10"/><players online="0"/></tsqp>', true],
            'generic open port' => ['HTTP/1.1 200 OK', false],
            'truncated XML' => ['<tsqp><serverinfo uptime="10"/><players online="0"/>', false],
            'document type' => ['<!DOCTYPE tsqp><tsqp><serverinfo uptime="10"/><players online="0"/></tsqp>', false],
        ];
    }
}
