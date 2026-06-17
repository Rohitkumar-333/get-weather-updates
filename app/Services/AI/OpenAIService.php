<?php

namespace App\Services\AI;

use App\Exceptions\AI\AgentException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OpenAIService
{
    private const API_URL = 'https://api.openai.com/v1/chat/completions';

    /**
     * @param  array<int, array<string, mixed>>  $messages
     * @param  array<int, array<string, mixed>>  $tools
     * @return array<string, mixed>
     */
    public function chat(array $messages, array $tools = []): array
    {
        $apiKey = config('services.openai.key');
        $model = config('services.openai.model', 'gpt-4o-mini');
        $timeout = (int) config('services.openai.timeout', 60);

        if (empty($apiKey)) {
            throw new AgentException('OpenAI API key is not configured.', 500);
        }

        $payload = [
            'model' => $model,
            'messages' => $messages,
        ];

        if ($tools !== []) {
            $payload['tools'] = $tools;
            $payload['tool_choice'] = 'auto';
        }

        try {
            $response = Http::withToken($apiKey)
                ->timeout($timeout)
                ->acceptJson()
                ->post(self::API_URL, $payload);

            if ($response->failed()) {
                $error = $response->json('error');
                $errorCode = $error['code'] ?? $error['type'] ?? null;
                $errorMessage = $error['message'] ?? 'Unknown OpenAI error';

                Log::error('OpenAI API error', [
                    'status' => $response->status(),
                    'code' => $errorCode,
                    'message' => $errorMessage,
                ]);

                throw new AgentException(
                    $this->mapErrorMessage($response->status(), $errorCode, $errorMessage),
                    $this->mapHttpStatus($response->status(), $errorCode),
                );
            }

            $data = $response->json();

            if (! isset($data['choices'][0]['message'])) {
                throw new AgentException('Unexpected response from OpenAI.', 502);
            }

            return $data['choices'][0]['message'];
        } catch (AgentException $e) {
            throw $e;
        } catch (ConnectionException $e) {
            Log::error('OpenAI connection failed', ['message' => $e->getMessage()]);

            throw new AgentException('AI service timed out. Please try again.', 504);
        }
    }

    private function mapErrorMessage(int $status, ?string $code, string $message): string
    {
        return match ($code) {
            'insufficient_quota' => 'OpenAI quota exceeded. Add billing or credits at platform.openai.com/account/billing, then try again.',
            'rate_limit_exceeded' => 'OpenAI rate limit exceeded. Please wait a moment and try again.',
            'invalid_api_key' => 'Invalid OpenAI API key. Check OPENAI_API_KEY in your .env file.',
            default => match ($status) {
                401 => 'Invalid OpenAI API key. Check OPENAI_API_KEY in your .env file.',
                403 => 'OpenAI access denied. Verify your API key permissions.',
                429 => 'OpenAI request limit reached. If this is your first request, your account may need billing enabled: '.$message,
                default => config('app.debug')
                    ? 'OpenAI error: '.$message
                    : 'Unable to process your request with the AI service.',
            },
        };
    }

    private function mapHttpStatus(int $status, ?string $code): int
    {
        if ($code === 'insufficient_quota') {
            return 402;
        }

        return match ($status) {
            401, 403 => 401,
            429 => 429,
            default => $status >= 500 ? 502 : 500,
        };
    }
}
