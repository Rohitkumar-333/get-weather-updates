<?php

namespace App\Services\AI;

use App\Contracts\AI\ToolInterface;
use App\Contracts\Repositories\ConversationRepositoryInterface;
use App\DTOs\ChatResponseDTO;
use App\Exceptions\AI\AgentException;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

class AgentService
{
    private const MAX_TOOL_ITERATIONS = 10;

    private const SYSTEM_PROMPT = <<<'PROMPT'
You are a helpful weather assistant. Answer weather-related questions using the get_weather tool when you need real data.

Rules:
- Always call get_weather for questions about current conditions, forecasts, rain, temperature, or comparisons.
- For comparisons across multiple cities, call get_weather once per location, then synthesize a clear comparison.
- When comparing 2 or more cities, include a markdown table with columns: City, Temperature, Conditions, Humidity, Forecast highlight.
- Use Celsius for temperatures.
- If a location cannot be found, explain clearly and suggest checking the spelling.
- Be concise, friendly, and accurate. Only use data returned by tools.
PROMPT;

    /**
     * @param  iterable<ToolInterface>  $tools
     */
    public function __construct(
        private readonly OpenAIService $openAIService,
        private readonly ConversationRepositoryInterface $conversationRepository,
        private readonly iterable $tools,
    ) {}

    public function chat(string $sessionId, string $userMessage): ChatResponseDTO
    {
        $this->conversationRepository->store($sessionId, 'user', $userMessage);

        $messages = $this->buildMessages($sessionId, $userMessage);
        $toolDefinitions = $this->getToolDefinitions();
        $toolMap = $this->getToolMap();

        $iterations = 0;

        while ($iterations < self::MAX_TOOL_ITERATIONS) {
            $iterations++;

            $assistantMessage = $this->openAIService->chat($messages, $toolDefinitions);
            $messages[] = $assistantMessage;

            $toolCalls = $assistantMessage['tool_calls'] ?? [];

            if ($toolCalls === []) {
                $answer = trim((string) ($assistantMessage['content'] ?? ''));

                if ($answer === '') {
                    throw new AgentException('AI returned an empty response.', 502);
                }

                $this->conversationRepository->store($sessionId, 'assistant', $answer);

                return new ChatResponseDTO($answer, $sessionId);
            }

            foreach ($toolCalls as $toolCall) {
                $toolName = $toolCall['function']['name'] ?? '';
                $toolCallId = $toolCall['id'] ?? '';
                $argumentsJson = $toolCall['function']['arguments'] ?? '{}';

                $result = $this->executeTool($toolMap, $toolName, $argumentsJson);

                $messages[] = [
                    'role' => 'tool',
                    'tool_call_id' => $toolCallId,
                    'content' => $result,
                ];
            }
        }

        Log::error('Agent exceeded maximum tool iterations', ['session_id' => $sessionId]);

        throw new AgentException('Unable to complete the request. Please try a simpler question.', 500);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function buildMessages(string $sessionId, string $userMessage): array
    {
        $messages = [
            ['role' => 'system', 'content' => self::SYSTEM_PROMPT],
        ];

        $history = $this->conversationRepository->getHistoryForSession($sessionId);

        foreach ($history as $entry) {
            if ($entry['role'] === 'user' && $entry['content'] === $userMessage) {
                continue;
            }

            $messages[] = [
                'role' => $entry['role'],
                'content' => $entry['content'],
            ];
        }

        $messages[] = ['role' => 'user', 'content' => $userMessage];

        return $messages;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function getToolDefinitions(): array
    {
        $definitions = [];

        foreach ($this->tools as $tool) {
            $definitions[] = $tool->definition();
        }

        return $definitions;
    }

    /**
     * @return array<string, ToolInterface>
     */
    private function getToolMap(): array
    {
        $map = [];

        foreach ($this->tools as $tool) {
            $map[$tool->name()] = $tool;
        }

        return $map;
    }

    /**
     * @param  array<string, ToolInterface>  $toolMap
     */
    private function executeTool(array $toolMap, string $toolName, string $argumentsJson): string
    {
        if (! isset($toolMap[$toolName])) {
            Log::warning('Unknown tool requested by agent', ['tool' => $toolName]);

            return json_encode(['error' => true, 'message' => "Unknown tool: {$toolName}"]);
        }

        try {
            $arguments = json_decode($argumentsJson, true, 512, JSON_THROW_ON_ERROR);

            if (! is_array($arguments)) {
                throw new InvalidArgumentException('Tool arguments must be a JSON object.');
            }

            return $toolMap[$toolName]->execute($arguments);
        } catch (\Throwable $e) {
            Log::error('Tool execution error', [
                'tool' => $toolName,
                'arguments' => $argumentsJson,
                'message' => $e->getMessage(),
            ]);

            return json_encode([
                'error' => true,
                'message' => $e->getMessage(),
            ]);
        }
    }
}
