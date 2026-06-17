<?php

namespace App\Http\Controllers;

use App\Http\Requests\ChatRequest;
use App\Services\AI\AgentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

class AgentController extends Controller
{
    public function __construct(
        private readonly AgentService $agentService,
    ) {}

    public function chat(ChatRequest $request): JsonResponse
    {
        $sessionId = $request->validated('session_id') ?? (string) Str::uuid();

        $response = $this->agentService->chat(
            $sessionId,
            $request->validated('message'),
        );

        return response()
            ->json($response->toArray())
            ->header('X-Session-Id', $response->sessionId);
    }
}
