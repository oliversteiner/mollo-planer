<?php

namespace Tests\Feature;

use App\Assistant\AssistantError;
use App\Assistant\ClaudeClient;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * The `assistant:ping` command without a real call to the Claude API: success and both error paths.
 */
class AssistantPingTest extends TestCase
{
    public function test_the_command_succeeds_and_prints_the_answer_when_claude_replies(): void
    {
        $answer = ['reply' => 'Hallo.', 'choices' => [], 'plan' => null];

        $this->partialMock(ClaudeClient::class, function (MockInterface $mock) use ($answer): void {
            $mock->shouldReceive('ask')->once()->andReturn($answer);
        });

        $this->artisan('assistant:ping')
            ->expectsOutputToContain('OK: {"reply":"Hallo.","choices":[],"plan":null}')
            ->assertSuccessful();
    }

    public function test_the_command_fails_and_prints_the_api_error_when_last_error_is_set(): void
    {
        $this->partialMock(ClaudeClient::class, function (MockInterface $mock): void {
            $mock->shouldReceive('ask')->once()->andReturnUsing(function () use ($mock): never {
                $mock->lastError = '400 invalid_request_error: schema rejected';

                throw new AssistantError('Technical error.');
            });
        });

        $this->artisan('assistant:ping')
            ->expectsOutputToContain('Technical error.')
            ->expectsOutput('API: 400 invalid_request_error: schema rejected')
            ->assertFailed();
    }

    public function test_the_command_prints_a_dash_when_claude_fails_without_an_api_error(): void
    {
        $this->partialMock(ClaudeClient::class, function (MockInterface $mock): void {
            $mock->shouldReceive('ask')->once()->andReturnUsing(function (): never {
                throw new AssistantError('Assistant is not configured.');
            });
        });

        $this->artisan('assistant:ping')
            ->expectsOutputToContain('Assistant is not configured.')
            ->expectsOutput('API: -')
            ->assertFailed();
    }
}
