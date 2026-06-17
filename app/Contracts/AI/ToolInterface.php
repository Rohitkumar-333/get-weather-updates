<?php

namespace App\Contracts\AI;

interface ToolInterface
{
    public function name(): string;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array;

    /**
     * @param  array<string, mixed>  $arguments
     */
    public function execute(array $arguments): string;
}
