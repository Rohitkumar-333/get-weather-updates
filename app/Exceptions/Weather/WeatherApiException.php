<?php

namespace App\Exceptions\Weather;

class WeatherApiException extends WeatherException
{
    public function __construct(string $message, int $statusCode = 502)
    {
        parent::__construct($message, $statusCode);
    }
}
