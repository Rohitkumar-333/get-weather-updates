<?php

namespace App\DTOs\Weather;

readonly class ForecastDayDTO
{
    public function __construct(
        public string $date,
        public float $tempMin,
        public float $tempMax,
        public string $description,
        public float $pop,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'date' => $this->date,
            'temp_min_celsius' => $this->tempMin,
            'temp_max_celsius' => $this->tempMax,
            'description' => $this->description,
            'precipitation_probability_percent' => round($this->pop * 100),
        ];
    }
}
