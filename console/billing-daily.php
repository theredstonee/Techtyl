<?php
$techtylBillingResult = \Pterodactyl\BlueprintFramework\Extensions\{identifier}\Modules\Billing\Jobs::daily();
echo 'techtyl billing daily: ' . json_encode($techtylBillingResult) . PHP_EOL;
