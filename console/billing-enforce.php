<?php
$techtylBillingResult = \Pterodactyl\BlueprintFramework\Extensions\{identifier}\Modules\Billing\Jobs::enforce();
echo 'techtyl billing enforce: ' . json_encode($techtylBillingResult) . PHP_EOL;
