<?php
namespace Pterodactyl\BlueprintFramework\Extensions\{identifier}\Modules\Assistant\Providers;

class AzureDriver extends OpenAiCompatibleDriver
{
    public function __construct(Transport $transport, string $endpoint, string $key, string $deployment, string $apiVersion = '')
    {
        $url = $apiVersion === ''
            ? $endpoint . '/openai/v1/chat/completions'
            : $endpoint . '/openai/deployments/' . rawurlencode($deployment) . '/chat/completions?api-version=' . rawurlencode($apiVersion);

        parent::__construct($transport, $url, ['api-key' => $key], $deployment, 'max_completion_tokens', true);
    }
}
