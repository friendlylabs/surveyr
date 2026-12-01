<?php

namespace App\Support\Copilot;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * ChatClient
 *
 * One chat completion from an OpenAI-compatible service (POST {url}/chat/completions), with tools when given.
 *   (new ChatClient(CopilotSettings::details()))->complete($messages, $tools)
 *     ['message' => the assistant's message] or ['error' => what went wrong]
 */
class ChatClient
{
    /** Seconds the service has to answer. */
    const TIMEOUT = 90;

    /**
     * @param  array{url: string, model: ?string, key: ?string}  $details
     */
    public function __construct(private array $details) {}

    /**
     * Sends the conversation and answers with the model's message, or what went wrong.
     *
     * @param  list<array<string, mixed>>  $messages
     * @param  list<array<string, mixed>>  $tools
     * @return array{message?: array<string, mixed>, error?: string}
     */
    public function complete(array $messages, array $tools = [], ?int $maxTokens = null): array
    {
        $body = array_filter([
            'model' => $this->details['model'],
            'messages' => $messages,
            'tools' => $tools ?: null,
            'tool_choice' => $tools ? 'auto' : null,
            'temperature' => 0.2,
            'max_tokens' => $maxTokens,
        ], fn ($value) => $value !== null);

        try {
            $request = Http::acceptJson()->timeout(self::TIMEOUT);
            if (filled($this->details['key'])) {
                $request = $request->withToken($this->details['key']);
            }
            $response = $request->post($this->details['url'].'/chat/completions', $body);
        } catch (ConnectionException $exception) {
            return ['error' => __('Couldn\'t reach the model\'s service: :error', ['error' => Str::limit($exception->getMessage(), 200)])];
        }

        if ($response->failed()) {
            $reason = $response->json('error.message') ?? $response->json('message') ?? $response->reason();

            return ['error' => __('The model\'s service answered :status: :error', ['status' => $response->status(), 'error' => Str::limit((string) $reason, 300)])];
        }

        $message = $response->json('choices.0.message');

        return is_array($message) ? ['message' => $message] : ['error' => __('The model\'s service sent an answer that couldn\'t be read.')];
    }
}
