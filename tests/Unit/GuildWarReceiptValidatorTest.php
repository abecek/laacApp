<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Application\GameGuild\War\GuildWarReceiptValidator;
use App\Domain\GameBridge\GameBridgeException;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameGuild\GameGuildWar;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GuildWarReceiptValidatorTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function operations(): iterable
    {
        yield 'late peace' => ['guild.war.end.v1'];
        yield 'delayed start acknowledgement' => ['guild.war.start.v1'];
    }

    #[DataProvider('operations')]
    public function test_an_independent_terminal_proof_overrides_a_losing_request(string $operation): void
    {
        [$source, $command, $payload] = $this->receipt($operation);
        $validator = new GuildWarReceiptValidator;
        $validator->envelope($command);
        $validator->projection($source, $command, $payload);
        $this->assertSame('one', $command->result_payload['outcome']);
    }

    public function test_a_conflicting_acknowledgement_cannot_override_source_proof(): void
    {
        [$source, $command, $payload] = $this->receipt('guild.war.end.v1');
        $command->result_payload = [...$command->result_payload, 'terminal_id' => 'forged'];
        $this->expectException(GameBridgeException::class);
        (new GuildWarReceiptValidator)->projection($source, $command, $payload);
    }

    public function test_a_prior_result_without_source_proof_is_not_trusted(): void
    {
        [$source, $command, $payload] = $this->receipt('guild.war.end.v1');
        $source->data = ['started' => 100, 'ended' => 200];
        $this->expectException(GameBridgeException::class);
        (new GuildWarReceiptValidator)->projection($source, $command, $payload);
    }

    /** @return iterable<string, array{string, mixed}> */
    public static function invalidAdvancedProofs(): iterable
    {
        yield 'another war' => ['war_id', '999'];
        yield 'reused incarnation' => ['started_at', 101];
        yield 'another end' => ['ended_at', 201];
        yield 'negative counter' => ['one_kills', -1];
        yield 'contradictory winner' => ['outcome', 'two'];
        yield 'empty terminal identity' => ['terminal_id', ''];
        yield 'missing proof' => ['receipt', null];
    }

    #[DataProvider('invalidAdvancedProofs')]
    public function test_delayed_start_never_trusts_an_unrelated_or_invalid_advanced_proof(
        string $field, mixed $value,
    ): void {
        [$source, $command, $payload] = $this->receipt('guild.war.start.v1');
        $source->external_id = '77';
        $proof = json_decode($source->data['terminal_receipt'], true, flags: JSON_THROW_ON_ERROR);
        $proof[$field] = $value;
        $source->data = [...$source->data, 'terminal_receipt' => $field === 'receipt' ? null
            : json_encode($proof, JSON_THROW_ON_ERROR)];
        $command->result_code = 'war_started';
        $command->result_payload = ['war_id' => '77', 'started_at' => 100, 'runtime' => 'applied'];
        $this->expectException(GameBridgeException::class);
        (new GuildWarReceiptValidator)->projection($source, $command, $payload);
    }

    /** @return array{GameGuildWar, GameBridgeOperation, array<string, mixed>} */
    private function receipt(string $operation): array
    {
        $proof = ['war_id' => '77', 'started_at' => 100, 'ended_at' => 200, 'reason' => 'frag_limit',
            'outcome' => 'one', 'one_kills' => 25, 'two_kills' => 4, 'terminal_id' => 'death:original'];
        $source = new GameGuildWar(['guild_one_id' => '1', 'guild_two_id' => '2', 'state' => 'ended',
            'data' => ['started' => 100, 'ended' => 200, 'terminal_receipt' => json_encode($proof)]]);
        $command = new GameBridgeOperation(['operation' => $operation, 'result_code' => 'war_already_ended',
            'result_payload' => [...$proof, 'runtime' => 'applied']]);

        return [$source, $command, ['identities' => ['one' => ['id' => '1'], 'two' => ['id' => '2']],
            'started_at' => 100, 'external_war_id' => '77',
            'requested_result' => ['reason' => 'peace', 'outcome' => 'draw']]];
    }
}
