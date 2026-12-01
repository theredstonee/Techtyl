<?php
namespace Pterodactyl\BlueprintFramework\Extensions\{identifier}\Modules\Auth\OAuth;

interface Transport
{
    public function postForm(string $url, array $form): ?array;

    public function getJson(string $url, string $bearer): ?array;
}
