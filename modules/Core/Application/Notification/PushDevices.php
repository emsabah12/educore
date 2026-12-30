<?php

namespace Modules\Core\Application\Notification;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Perangkat yang menyalakan push (PRD-016 NT-1), per akun. Satu alamat push hanya milik satu akun: bila HP dipakai
 * bergantian, akun terakhir yang menyalakanlah yang menerima.
 */
final class PushDevices
{
    /** Cookie (terenkripsi) penanda perangkat ini, supaya keluar akun menghentikan push di perangkat yang sama. */
    public const COOKIE = 'educore_push_device';

    public const MAX_PER_USER = 10;

    public function register(string $userId, string $endpoint, string $publicKey, string $authToken, string $userAgent): string
    {
        return DB::transaction(function () use ($userId, $endpoint, $publicKey, $authToken, $userAgent): string {
            DB::table('users')->where('id', $userId)->lockForUpdate()->value('id');
            $hash = hash('sha256', $endpoint);
            DB::table('push_subscriptions')->upsert([[
                'id' => (string) Str::uuid7(), 'user_id' => $userId, 'endpoint' => $endpoint, 'endpoint_hash' => $hash,
                'public_key' => $publicKey, 'auth_token' => $authToken, 'label' => self::label($userAgent),
                'created_at' => now(), 'updated_at' => now(),
            ]], ['endpoint_hash'], ['user_id', 'public_key', 'auth_token', 'label', 'updated_at']);

            $keep = DB::table('push_subscriptions')->where('user_id', $userId)->orderByDesc('updated_at')->orderByDesc('id')->limit(self::MAX_PER_USER)->pluck('id');
            DB::table('push_subscriptions')->where('user_id', $userId)->whereNotIn('id', $keep)->delete();

            return (string) DB::table('push_subscriptions')->where('endpoint_hash', $hash)->value('id');
        });
    }

    /**
     * @return list<array{id: string, label: string, since: string, current: bool}>
     */
    public function of(string $userId, ?string $currentId): array
    {
        $devices = [];

        foreach (DB::table('push_subscriptions')->where('user_id', $userId)->orderByDesc('updated_at')->get(['id', 'label', 'created_at']) as $row) {
            $devices[] = ['id' => (string) $row->id, 'label' => (string) $row->label, 'since' => (string) $row->created_at, 'current' => (string) $row->id === $currentId];
        }

        return $devices;
    }

    /**
     * @return object{id: string, endpoint: string, public_key: string, auth_token: string}|null
     */
    public function find(string $userId, ?string $id): ?object
    {
        if ($id === null || ! Str::isUuid($id)) {
            return null;
        }

        $row = DB::table('push_subscriptions')->where('user_id', $userId)->where('id', $id)->first(['id', 'endpoint', 'public_key', 'auth_token']);

        return $row === null ? null : (object) [
            'id' => (string) $row->id, 'endpoint' => (string) $row->endpoint, 'public_key' => (string) $row->public_key, 'auth_token' => (string) $row->auth_token,
        ];
    }

    public function remove(string $userId, string $id): bool
    {
        return DB::table('push_subscriptions')->where('user_id', $userId)->where('id', $id)->delete() > 0;
    }

    /** Perangkat dipakai akun lain (masuk tanpa keluar dulu): akun lama berhenti menerima push di sini. */
    public function releaseUnlessOwnedBy(string $id, string $userId): void
    {
        DB::table('push_subscriptions')->where('id', $id)->where('user_id', '!=', $userId)->delete();
    }

    private static function label(string $userAgent): string
    {
        $browser = match (true) {
            str_contains($userAgent, 'SamsungBrowser') => 'Samsung Internet',
            str_contains($userAgent, 'Edg') => 'Edge',
            str_contains($userAgent, 'OPR') => 'Opera',
            str_contains($userAgent, 'Firefox') => 'Firefox',
            str_contains($userAgent, 'Chrome') => 'Chrome',
            str_contains($userAgent, 'Safari'), str_contains($userAgent, 'iPhone'), str_contains($userAgent, 'iPad') => 'Safari',
            default => 'Browser',
        };
        $system = match (true) {
            str_contains($userAgent, 'Android') => 'Android',
            str_contains($userAgent, 'iPhone') => 'iPhone',
            str_contains($userAgent, 'iPad') => 'iPad',
            str_contains($userAgent, 'Windows') => 'Windows',
            str_contains($userAgent, 'Mac OS') => 'Mac',
            str_contains($userAgent, 'Linux') => 'Linux',
            default => 'perangkat lain',
        };

        return "{$browser} di {$system}";
    }
}
