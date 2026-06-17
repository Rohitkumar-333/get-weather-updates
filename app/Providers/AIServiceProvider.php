<?php

namespace App\Providers;

use App\Contracts\Repositories\ConversationRepositoryInterface;
use App\Repositories\ConversationRepository;
use App\Services\AI\AgentService;
use App\Services\AI\OpenAIService;
use App\Services\AI\Tools\WeatherTool;
use App\Services\Weather\WeatherService;
use Illuminate\Support\ServiceProvider;

class AIServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ConversationRepositoryInterface::class, ConversationRepository::class);
        $this->app->singleton(WeatherService::class);
        $this->app->singleton(OpenAIService::class);
        $this->app->singleton(WeatherTool::class);

        $this->app->tag([WeatherTool::class], 'ai.tools');

        $this->app->singleton(AgentService::class, function ($app) {
            return new AgentService(
                openAIService: $app->make(OpenAIService::class),
                conversationRepository: $app->make(ConversationRepositoryInterface::class),
                tools: $app->tagged('ai.tools'),
            );
        });
    }

    public function boot(): void
    {
        //
    }
}
