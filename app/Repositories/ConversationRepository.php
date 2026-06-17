<?php

namespace App\Repositories;

use App\Contracts\Repositories\ConversationRepositoryInterface;
use App\Models\Conversation;
use Illuminate\Support\Collection;

class ConversationRepository implements ConversationRepositoryInterface
{
    public function store(string $sessionId, string $role, string $content): void
    {
        Conversation::query()->create([
            'session_id' => $sessionId,
            'role' => $role,
            'content' => $content,
        ]);
    }

    public function getHistoryForSession(string $sessionId, int $limit = 20): Collection
    {
        return Conversation::query()
            ->where('session_id', $sessionId)
            ->orderBy('id')
            ->limit($limit)
            ->get(['role', 'content'])
            ->map(fn (Conversation $conversation) => [
                'role' => $conversation->role,
                'content' => $conversation->content,
            ]);
    }
}
