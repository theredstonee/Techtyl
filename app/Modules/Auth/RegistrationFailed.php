<?php
namespace Pterodactyl\BlueprintFramework\Extensions\{identifier}\Modules\Auth;

class RegistrationFailed extends \RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct('techtyl auth: Registrierung nicht moeglich (' . $reason . ')');
    }
}
