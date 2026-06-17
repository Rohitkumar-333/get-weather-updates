<?php

namespace App\DTOs\Weather;

readonly class CurrentWeatherDTO
{
    public function __construct(
        public string $location,
        public float $temperature,
        public float $feelsLike,
        public int $humidity,
        public string $description,
        public float $windSpeed,
        public string $country,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'location' => $this->location,
            'country' => $this->country,
            'temperature_celsius' => $this->temperature,
            'feels_like_celsius' => $this->feelsLike,
            'humidity_percent' => $this->humidity,
            'description' => $this->description,
            'wind_speed_mps' => $this->windSpeed,
        ];
    }
}
