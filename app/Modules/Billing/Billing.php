<?php
namespace Pterodactyl\BlueprintFramework\Extensions\{identifier}\Modules\Billing;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class Billing
{
    public const PACKAGES = 'techtyl_billing_packages';
    public const SUBSCRIPTIONS = 'techtyl_billing_subscriptions';
    public const PAYMENTS = 'techtyl_billing_payments';
    public const EVENTS = 'techtyl_billing_events';
    public const LOG = 'techtyl_billing_log';

    public const EXTERNAL_PREFIX = 'techtyl-billing-';

    public static function stripe(): StripeGateway
    {
        if (app()->bound(StripeGateway::class)) {
            return app(StripeGateway::class);
        }

        return new HttpStripeGateway(Config::secretKey());
    }

    public static function t(string $key, array $replace = []): string
    {
        return \Pterodactyl\BlueprintFramework\Extensions\{identifier}\I18n::t('billing.' . $key, $replace);
    }

    public static function externalId(int $subscriptionId): string
    {
        return self::EXTERNAL_PREFIX . $subscriptionId;
    }

    // Scheitert nie laut
    public static function log(string $action, string $detail = '', ?int $subscriptionId = null, ?int $userId = null, ?int $serverId = null, ?int $actorId = null): void
    {
        try {
            DB::table(self::LOG)->insert([
                'action' => substr($action, 0, 32),
                'subscription_id' => $subscriptionId,
                'user_id' => $userId,
                'server_id' => $serverId,
                'actor_id' => $actorId,
                'detail' => mb_substr($detail, 0, 400),
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::error('techtyl billing: Protokoll nicht schreibbar', ['action' => $action, 'error' => $e->getMessage()]);
        }
        Log::info('techtyl billing: ' . $action, ['subscription' => $subscriptionId, 'user' => $userId, 'server' => $serverId, 'detail' => $detail]);
    }

    public static function specOf(object $package): array
    {
        return [
            'memory' => (int) $package->memory,
            'cpu' => (int) $package->cpu,
            'disk' => (int) $package->disk,
            'databases' => (int) $package->databases,
            'backups' => (int) $package->backups,
            'allocations' => (int) $package->allocations,
            'node_ids' => self::ids($package->node_ids),
            'location_ids' => self::ids($package->location_ids),
        ];
    }

    public static function ids(mixed $json): array
    {
        $decoded = is_string($json) ? json_decode($json, true) : $json;
        if (!is_array($decoded)) {
            return [];
        }

        return array_values(array_unique(array_filter(array_map('intval', $decoded), fn ($id) => $id > 0)));
    }
}
