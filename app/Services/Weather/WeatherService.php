<?php

namespace App\Services\Weather;

use App\DTOs\Weather\CurrentWeatherDTO;
use App\DTOs\Weather\ForecastDayDTO;
use App\DTOs\Weather\ForecastWeatherDTO;
use App\Exceptions\Weather\LocationNotFoundException;
use App\Exceptions\Weather\WeatherApiException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WeatherService
{
    private const BASE_URL = 'https://api.openweathermap.org/data/2.5';

    public function getCurrentWeather(string $location): CurrentWeatherDTO
    {
        $data = $this->request('/weather', ['q' => $location]);

        return new CurrentWeatherDTO(
            location: $data['name'],
            temperature: (float) $data['main']['temp'],
            feelsLike: (float) $data['main']['feels_like'],
            humidity: (int) $data['main']['humidity'],
            description: $data['weather'][0]['description'] ?? 'Unknown',
            windSpeed: (float) ($data['wind']['speed'] ?? 0),
            country: $data['sys']['country'] ?? '',
        );
    }

    public function getForecast(string $location): ForecastWeatherDTO
    {
        $data = $this->request('/forecast', ['q' => $location]);

        $days = $this->aggregateForecastByDay($data['list'] ?? []);

        return new ForecastWeatherDTO(
            location: $data['city']['name'] ?? $location,
            country: $data['city']['country'] ?? '',
            days: $days,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function getWeatherSummary(string $location): array
    {
        $current = $this->getCurrentWeather($location);
        $forecast = $this->getForecast($location);

        return [
            'current' => $current->toArray(),
            'forecast' => $forecast->toArray(),
        ];
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function request(string $endpoint, array $query): array
    {
        $apiKey = config('services.openweather.key');
        $timeout = (int) config('services.openweather.timeout', 10);

        if (empty($apiKey)) {
            throw new WeatherApiException('OpenWeatherMap API key is not configured.', 500);
        }

        try {
            $response = Http::baseUrl(self::BASE_URL)
                ->timeout($timeout)
                ->retry(2, 200, throw: false)
                ->get($endpoint, array_merge($query, [
                    'appid' => $apiKey,
                    'units' => 'metric',
                ]));

            if ($response->status() === 404) {
                throw new LocationNotFoundException($query['q'] ?? 'unknown');
            }

            if ($response->status() === 429) {
                Log::warning('OpenWeatherMap rate limit exceeded', ['endpoint' => $endpoint]);

                throw new WeatherApiException('Weather service rate limit exceeded. Please try again later.', 429);
            }

            if ($response->failed()) {
                Log::error('OpenWeatherMap API error', [
                    'endpoint' => $endpoint,
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);

                throw new WeatherApiException(
                    'Unable to fetch weather data at this time.',
                    $response->status() >= 500 ? 502 : $response->status(),
                );
            }

            return $response->json();
        } catch (LocationNotFoundException|WeatherApiException $e) {
            throw $e;
        } catch (ConnectionException $e) {
            Log::error('OpenWeatherMap connection timeout', [
                'endpoint' => $endpoint,
                'message' => $e->getMessage(),
            ]);

            throw new WeatherApiException('Weather service timed out. Please try again.', 504);
        } catch (RequestException $e) {
            Log::error('OpenWeatherMap request failed', [
                'endpoint' => $endpoint,
                'message' => $e->getMessage(),
            ]);

            throw new WeatherApiException('Weather service request failed.', 502);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, ForecastDayDTO>
     */
    private function aggregateForecastByDay(array $items): array
    {
        $grouped = [];

        foreach ($items as $item) {
            $date = substr($item['dt_txt'], 0, 10);
            $grouped[$date][] = $item;
        }

        $days = [];

        foreach ($grouped as $date => $dayItems) {
            $temps = array_column(array_column($dayItems, 'main'), 'temp');
            $pops = array_column($dayItems, 'pop');
            $descriptions = array_column(array_column($dayItems, 'weather'), 0);

            $days[] = new ForecastDayDTO(
                date: $date,
                tempMin: (float) min($temps),
                tempMax: (float) max($temps),
                description: $descriptions[0]['description'] ?? 'Unknown',
                pop: (float) max($pops),
            );
        }

        return array_slice($days, 0, 5);
    }
}
