<?php
namespace Pterodactyl\BlueprintFramework\Extensions\{identifier}\Modules\Auth;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class Invites
{
    public const TABLE = 'techtyl_auth_invites';

    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public static function normalize(string $code): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? '');
    }

    public static function hash(string $code): string
    {
        return hash('sha256', self::normalize($code));
    }

    public static function create(?string $label, int $maxUses, ?CarbonImmutable $expiresAt, ?int $createdBy): string
    {
        $raw = '';
        $last = strlen(self::ALPHABET) - 1;
        for ($i = 0; $i < 20; $i++) {
            $raw .= self::ALPHABET[random_int(0, $last)];
        }

        DB::table(self::TABLE)->insert([
            'code_hash' => self::hash($raw),
            'hint' => substr($raw, 0, 4),
            'label' => $label,
            'max_uses' => $maxUses,
            'uses' => 0,
            'expires_at' => $expiresAt,
            'created_by' => $createdBy,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return implode('-', str_split($raw, 5));
    }

    public static function findUsable(string $code): ?int
    {
        $normalized = self::normalize($code);
        if (strlen($normalized) !== 20) {
            return null;
        }

        $id = self::usable()->where('code_hash', hash('sha256', $normalized))->value('id');

        return $id === null ? null : (int) $id;
    }

    public static function consume(int $id): bool
    {
        return self::usable()->where('id', $id)->update([
            'uses' => DB::raw('uses + 1'),
            'updated_at' => now(),
        ]) === 1;
    }

    public static function revoke(int $id): bool
    {
        return DB::table(self::TABLE)->where('id', $id)->whereNull('revoked_at')
            ->update(['revoked_at' => now(), 'updated_at' => now()]) === 1;
    }

    private static function usable(): \Illuminate\Database\Query\Builder
    {
        return DB::table(self::TABLE)
            ->whereNull('revoked_at')
            ->whereColumn('uses', '<', 'max_uses')
            ->where(function ($query) {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
            });
    }
}
