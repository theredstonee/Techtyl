<?php
namespace Pterodactyl\BlueprintFramework\Extensions\{identifier}\Modules\Billing;

use Pterodactyl\Models\Server;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Pterodactyl\Services\Servers\SuspensionService;
use Pterodactyl\Services\Servers\ServerDeletionService;

class Enforcer
{
    public static function ownServer(object $subscription): ?Server
    {
        if ($subscription->server_id === null) {
            return null;
        }
        $server = Server::query()->find((int) $subscription->server_id);
        if ($server === null || $server->external_id !== Billing::externalId((int) $subscription->id)) {
            return null;
        }

        return $server;
    }

    public static function shouldBeSuspended(object $subscription): bool
    {
        if ($subscription->status === 'active') {
            return false;
        }
        if ($subscription->status === 'past_due' && $subscription->kind === 'stripe') {
            $since = $subscription->past_due_since !== null ? \Carbon\Carbon::parse($subscription->past_due_since) : now();

            return $since->copy()->addDays((int) Config::all()['suspend_days'])->lte(now());
        }

        return in_array($subscription->status, ['past_due', 'canceled'], true);
    }

    public static function sync(int $subscriptionId): void
    {
        $subscription = DB::table(Billing::SUBSCRIPTIONS)->where('id', $subscriptionId)->first();
        if ($subscription === null) {
            return;
        }
        $server = self::ownServer($subscription);
        if ($server === null) {
            return;
        }

        $want = self::shouldBeSuspended($subscription);
        try {
            if ($want && $subscription->suspended_at === null) {
                app(SuspensionService::class)->toggle($server, SuspensionService::ACTION_SUSPEND);
                DB::table(Billing::SUBSCRIPTIONS)->where('id', $subscriptionId)->update(['suspended_at' => now(), 'updated_at' => now()]);
                Billing::log('suspend', 'Server ' . $server->uuidShort . ' suspended (subscription status ' . $subscription->status . ').', $subscriptionId, (int) $subscription->user_id, (int) $server->id);
            } elseif (!$want && $subscription->suspended_at !== null) {
                app(SuspensionService::class)->toggle($server, SuspensionService::ACTION_UNSUSPEND);
                DB::table(Billing::SUBSCRIPTIONS)->where('id', $subscriptionId)->update(['suspended_at' => null, 'updated_at' => now()]);
                Billing::log('unsuspend', 'Server ' . $server->uuidShort . ' unsuspended.', $subscriptionId, (int) $subscription->user_id, (int) $server->id);
            }
        } catch (\Throwable $e) {
            Log::warning('techtyl billing: Sperren/Entsperren fehlgeschlagen, wird beim nächsten Lauf wiederholt', [
                'subscription' => $subscriptionId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public static function deleteDue(): int
    {
        $limit = now()->subDays((int) Config::all()['delete_days']);
        $due = DB::table(Billing::SUBSCRIPTIONS)
            ->whereNotNull('server_id')
            ->whereNotNull('suspended_at')
            ->where('suspended_at', '<=', $limit)
            ->whereIn('status', ['past_due', 'canceled'])
            ->orderBy('id')
            ->limit(50)
            ->get();

        $deleted = 0;
        foreach ($due as $subscription) {
            $id = (int) $subscription->id;
            try {
                $server = self::ownServer($subscription);
                if ($server === null) {
                    Billing::log('delete-skipped', 'Server was not created by this module or no longer exists.', $id, (int) $subscription->user_id, (int) $subscription->server_id);
                    DB::table(Billing::SUBSCRIPTIONS)->where('id', $id)->update(['suspended_at' => null, 'updated_at' => now()]);
                    continue;
                }
                if (!$server->isSuspended()) {
                    DB::table(Billing::SUBSCRIPTIONS)->where('id', $id)->update(['suspended_at' => null, 'updated_at' => now()]);
                    Billing::log('delete-skipped', 'Server is no longer suspended.', $id, (int) $subscription->user_id, (int) $server->id);
                    continue;
                }

                if ($subscription->kind === 'stripe' && $subscription->status !== 'canceled' && $subscription->stripe_subscription_id !== null) {
                    Billing::stripe()->cancelSubscription((string) $subscription->stripe_subscription_id, 'techtyl-end-' . $id);
                }

                $serverId = (int) $server->id;
                $label = $server->uuidShort . ' "' . $server->name . '"';
                app(ServerDeletionService::class)->handle($server);

                DB::table(Billing::SUBSCRIPTIONS)->where('id', $id)->update([
                    'status' => 'ended',
                    'server_id' => null,
                    'server_deleted_at' => now(),
                    'ended_at' => $subscription->ended_at ?? now(),
                    'updated_at' => now(),
                ]);
                Billing::log('delete', 'Server ' . $label . ' deleted after the deletion period.', $id, (int) $subscription->user_id, $serverId);
                $deleted++;
            } catch (\Throwable $e) {
                Log::error('techtyl billing: Löschen fehlgeschlagen', ['subscription' => $id, 'error' => $e->getMessage()]);
                Billing::log('delete-failed', 'Deletion failed, will be retried on the next run.', $id, (int) $subscription->user_id, (int) $subscription->server_id);
            }
        }

        return $deleted;
    }
}
