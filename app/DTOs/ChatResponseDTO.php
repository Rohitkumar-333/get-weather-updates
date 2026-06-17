<?php

namespace App\DTOs;

readonly class ChatResponseDTO
{
    public function __construct(
        public string $answer,
        public string $sessionId,
    ) {}

    /**
     * @return array{answer: string}
     */
    public function toArray(): array
    {
        return [
            'answer' => $this->answer,
        ];
    }
}
