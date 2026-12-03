<?php

namespace Modules\Core\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Application\Notification\EmailNotificationKinds;
use Modules\Core\Domain\Identity\User;
use Modules\Core\Domain\Tenancy\TenantContext;

/**
 * Pengaturan → Notifikasi email (PRD-010 DM-15): sakelar per jenis yang relevan bagi pengguna. Bawaan semua aktif;
 * yang dimatikan disimpan di email_notification_opt_outs (per akun).
 */
final class EmailNotificationSettingsController
{
    public function __construct(private readonly EmailNotificationKinds $kinds) {}

    public function edit(Request $request): Response
    {
        $user = $this->user($request);
        $disabled = DB::table('email_notification_opt_outs')->where('user_id', $user->id)->pluck('kind')->all();
        $rows = [];

        foreach ($this->visibleKinds() as $kind) {
            $rows[] = $kind + ['enabled' => ! in_array($kind['key'], $disabled, true)];
        }

        return Inertia::render('settings/notifications', [
            'kinds' => $rows,
            'email' => $user->email,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $request->validate(['enabled' => ['array'], 'enabled.*' => ['string', 'max:60']]);
        $enabled = array_map('strval', (array) $request->input('enabled', []));
        $keys = array_column($this->visibleKinds(), 'key');

        DB::transaction(function () use ($user, $keys, $enabled): void {
            DB::table('email_notification_opt_outs')->where('user_id', $user->id)->whereIn('kind', $keys)->delete();
            $rows = [];

            foreach ($keys as $key) {
                if (! in_array($key, $enabled, true)) {
                    $rows[] = ['user_id' => $user->id, 'kind' => $key, 'created_at' => now()];
                }
            }

            if ($rows !== []) {
                DB::table('email_notification_opt_outs')->insert($rows);
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pengaturan notifikasi email disimpan.']);

        return back();
    }

    /**
     * @return list<array{key: string, label: string, description: string, group: string}>
     */
    private function visibleKinds(): array
    {
        $context = app(TenantContext::class)->require();

        return $this->kinds->for($context->tenantId, $context->membershipId);
    }

    private function user(Request $request): User
    {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
}
