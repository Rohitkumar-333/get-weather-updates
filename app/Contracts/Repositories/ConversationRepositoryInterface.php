<?php

namespace App\Contracts\Repositories;

use Illuminate\Support\Collection;

interface ConversationRepositoryInterface
{
    public function store(string $sessionId, string $role, string $content): void;

    /**
     * @return Collection<int, array{role: string, content: string}>
     */
    public function getHistoryForSession(string $sessionId, int $limit = 20): Collection;
}
