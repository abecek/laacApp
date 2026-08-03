<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

class GameDatabaseSshRuntimeSecurityTest extends TestCase
{
    public function test_ssh_secrets_are_outside_the_application_mount_and_docker_build_context(): void
    {
        $compose = $this->projectFile('docker-compose.yml');
        $environmentExample = $this->projectFile('.env.example');
        $dockerIgnore = $this->projectFile('.dockerignore');

        $this->assertStringContainsString('context: ./docker/game-db-tunnel', $compose);
        $this->assertStringContainsString(
            '${GAME_DB_SSH_SECRETS_DIRECTORY:-../.laac-secrets/game-db-ssh}',
            $compose,
        );
        $this->assertStringContainsString(
            'GAME_DB_SSH_SECRETS_DIRECTORY=../.laac-secrets/game-db-ssh',
            $environmentExample,
        );
        $this->assertStringContainsString('.docker/game-db-ssh', $dockerIgnore);
        $this->assertStringContainsString('.laac-secrets', $dockerIgnore);
    }

    public function test_tunnel_sidecar_has_a_restricted_runtime_profile(): void
    {
        $compose = $this->projectFile('docker-compose.yml');
        $dockerfile = $this->projectFile('docker/game-db-tunnel/Dockerfile');

        $this->assertMatchesRegularExpression(
            '/game-db-tunnel:.*?read_only: true.*?cap_drop:\s+- ALL.*?security_opt:\s+'
            .'- no-new-privileges:true.*?tmpfs:\s+- \/tmp:/s',
            $compose,
        );
        $this->assertStringContainsString('USER laac-tunnel:laac-tunnel', $dockerfile);
    }

    public function test_tunnel_entrypoint_rejects_loose_secret_file_permissions(): void
    {
        $entrypoint = $this->projectFile('docker/game-db-tunnel/entrypoint.sh');

        $this->assertStringContainsString('require_private_file_permissions GAME_DB_SSH_PRIVATE_KEY_FILE', $entrypoint);
        $this->assertStringContainsString('require_private_file_permissions GAME_DB_SSH_KNOWN_HOSTS_FILE', $entrypoint);
        $this->assertStringContainsString(
            'require_private_file_permissions GAME_DB_SSH_PRIVATE_KEY_PASSPHRASE_FILE',
            $entrypoint,
        );
        $this->assertStringContainsString('400|600)', $entrypoint);
    }

    public function test_authorized_key_helper_forces_a_non_shell_command(): void
    {
        $helper = $this->projectFile('bin/game-db-ssh-authorized-key');

        $this->assertStringContainsString('command="/bin/false"', $helper);
        $this->assertStringContainsString('restrict,port-forwarding,permitopen=', $helper);
    }

    /**
     * Read repository-owned runtime configuration as an asserted security contract.
     */
    private function projectFile(string $path): string
    {
        $contents = file_get_contents(base_path($path));

        $this->assertIsString($contents);

        return $contents;
    }
}
