<?php

namespace App\DTOs\Weather;

readonly class ForecastWeatherDTO
{
    /**
     * @param  array<int, ForecastDayDTO>  $days
     */
    public function __construct(
        public string $location,
        public string $country,
        public array $days,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'location' => $this->location,
            'country' => $this->country,
            'forecast' => array_map(
                fn (ForecastDayDTO $day) => $day->toArray(),
                $this->days,
            ),
        ];
    }
}
