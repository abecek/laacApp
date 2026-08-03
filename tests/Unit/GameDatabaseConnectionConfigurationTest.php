<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Application\GameDatabase\GameDatabaseConnectionConfiguration;
use App\Domain\GameDatabase\GameDatabaseTransport;
use Illuminate\Config\Repository;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class GameDatabaseConnectionConfigurationTest extends TestCase
{
    public function test_direct_transport_does_not_require_unused_ssh_credentials(): void
    {
        $configuration = $this->configuration();

        $configuration->ensureIsValid();

        $this->assertSame(GameDatabaseTransport::Direct, $configuration->transport());
    }

    public function test_ssh_transport_accepts_an_encrypted_or_unencrypted_private_key_configuration(): void
    {
        $configuration = $this->configuration([
            'transport' => 'ssh_tunnel',
            'ssh.host' => 'game.example.com',
            'ssh.user' => 'laac-tunnel',
            'ssh.private_key_file' => '/run/secrets/private_key',
            'ssh.private_key_passphrase_file' => '',
            'ssh.known_hosts_file' => '/run/secrets/known_hosts',
        ]);

        $configuration->ensureIsValid();

        $this->assertSame(GameDatabaseTransport::SshTunnel, $configuration->transport());
        $this->assertSame(3337, $configuration->tunnelEndpointPort());
    }

    public function test_ssh_transport_requires_explicit_host_verification_configuration(): void
    {
        $configuration = $this->configuration([
            'transport' => 'ssh_tunnel',
            'ssh.host' => 'game.example.com',
            'ssh.user' => 'laac-tunnel',
            'ssh.private_key_file' => '/run/secrets/private_key',
            'ssh.known_hosts_file' => '',
        ]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('SSH known-hosts file must be configured.');

        $configuration->ensureIsValid();
    }

    public function test_unknown_transport_is_not_silently_treated_as_direct(): void
    {
        $configuration = $this->configuration(['transport' => 'vpn_magic']);

        $this->expectException(InvalidArgumentException::class);

        $configuration->transport();
    }

    /**
     * Build the nested configuration shape without needing a booted Laravel application.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function configuration(array $overrides = []): GameDatabaseConnectionConfiguration
    {
        $values = [
            'game-database' => [
                'transport' => 'direct',
                'connection_name' => 'game',
                'target' => [
                    'host' => 'game-db',
                    'port' => 3306,
                    'database' => 'tfs',
                    'username' => 'tfs',
                    'socket' => '',
                ],
                'ssh' => [
                    'host' => '',
                    'port' => 22,
                    'user' => '',
                    'private_key_file' => '',
                    'private_key_passphrase_file' => '',
                    'known_hosts_file' => '',
                    'local_host' => '127.0.0.1',
                    'local_port' => 3337,
                    'connect_timeout_seconds' => 10,
                    'server_alive_interval_seconds' => 30,
                    'server_alive_count_max' => 3,
                ],
                'diagnostics' => [
                    'maximum_attempts' => 1,
                    'decay_seconds' => 10,
                ],
            ],
        ];

        $repository = new Repository($values);

        foreach ($overrides as $key => $value) {
            $repository->set("game-database.{$key}", $value);
        }

        return new GameDatabaseConnectionConfiguration($repository);
    }
}
