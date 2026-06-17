<?php

namespace App\Services\AI\Tools;

use App\Contracts\AI\ToolInterface;
use App\Exceptions\Weather\WeatherException;
use App\Services\Weather\WeatherService;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use JsonException;

class WeatherTool implements ToolInterface
{
    public function __construct(
        private readonly WeatherService $weatherService,
    ) {}

    public function name(): string
    {
        return 'get_weather';
    }

    public function definition(): array
    {
        return [
            'type' => 'function',
            'function' => [
                'name' => $this->name(),
                'description' => 'Get current weather conditions and forecast information for a city or country.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'location' => [
                            'type' => 'string',
                            'description' => 'City or country name, e.g. London, Mumbai, Paris',
                        ],
                    ],
                    'required' => ['location'],
                ],
            ],
        ];
    }

    public function execute(array $arguments): string
    {
        $location = trim((string) ($arguments['location'] ?? ''));

        if ($location === '') {
            throw new InvalidArgumentException('Location is required for get_weather tool.');
        }

        try {
            $summary = $this->weatherService->getWeatherSummary($location);

            return json_encode($summary, JSON_THROW_ON_ERROR);
        } catch (WeatherException $e) {
            Log::warning('Weather tool execution failed', [
                'location' => $location,
                'message' => $e->getMessage(),
            ]);

            return json_encode([
                'error' => true,
                'location' => $location,
                'message' => $e->getMessage(),
            ], JSON_THROW_ON_ERROR);
        }
    }
}
