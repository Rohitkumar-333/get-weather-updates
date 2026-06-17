<?php

namespace App\Exceptions\Weather;

class LocationNotFoundException extends WeatherException
{
    public function __construct(string $location)
    {
        parent::__construct("Location not found: {$location}", 404);
    }
}
