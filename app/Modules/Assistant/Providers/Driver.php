<?php
namespace Pterodactyl\BlueprintFramework\Extensions\{identifier}\Modules\Assistant\Providers;

interface Driver
{
    public function chat(string $system, array $messages, int $maxTokens, callable $onText, callable $onIdle): Result;
}
