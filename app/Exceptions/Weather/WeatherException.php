<?php

namespace App\Exceptions\Weather;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WeatherException extends Exception
{
    public function __construct(
        string $message,
        public readonly int $statusCode = 502,
    ) {
        parent::__construct($message);
    }

    public function render(Request $request): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
        ], $this->statusCode);
    }
}
