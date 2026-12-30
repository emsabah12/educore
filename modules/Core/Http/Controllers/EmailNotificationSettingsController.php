<?php

namespace Modules\Core\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Application\Notification\EmailNotificationKinds;
use Modules\Core\Application\Notification\PushDevices;
use Modules\Core\Application\Notification\PushGateway;
use Modules\Core\Application\Notification\SendEmailNotification;
use Modules\Core\Application\Notification\WhatsAppConsents;
use Modules\Core\Application\Notification\WhatsAppPhone;
use Modules\Core\Domain\Identity\User;
use Modules\Core\Domain\Tenancy\TenantContext;

/**
 * Pengaturan → Notifikasi (PRD-010 DM-15, DM-16): sakelar per jenis untuk email, WhatsApp, dan push
 * (PRD-016 NT-1), plus persetujuan WhatsApp mandiri dan daftar perangkat push. Bawaan semua jenis aktif; yang dimatikan disimpan di email_notification_opt_outs (per akun,
 * per saluran). WhatsApp baru dikirim bila persetujuan aktif dan nomor HP sah.
 */
final class EmailNotificationSettingsController
{
    private const CHANNELS = [
        SendEmailNotification::CHANNEL_EMAIL => 'enabled',
        SendEmailNotification::CHANNEL_WHATSAPP => 'whatsapp',
        SendEmailNotification::CHANNEL_PUSH => 'push',
    ];

    public function __construct(
        private readonly EmailNotificationKinds $kinds,
        private readonly WhatsAppConsents $consents,
        private readonly PushGateway $push,
        private readonly PushDevices $devices,
    ) {}

    public function edit(Request $request): Response
    {
        $user = $this->user($request);
        $context = app(TenantContext::class)->require();
        $disabled = [];

        foreach (DB::table('email_notification_opt_outs')->where('user_id', $user->id)->get(['kind', 'channel']) as $row) {
            $disabled[(string) $row->channel][(string) $row->kind] = true;
        }

        $rows = [];

        foreach ($this->visibleKinds() as $kind) {
            $rows[] = $kind + [
                'enabled' => ! isset($disabled[SendEmailNotification::CHANNEL_EMAIL][$kind['key']]),
                'whatsapp' => ! isset($disabled[SendEmailNotification::CHANNEL_WHATSAPP][$kind['key']]),
                'push' => ! isset($disabled[SendEmailNotification::CHANNEL_PUSH][$kind['key']]),
            ];
        }

        $phone = WhatsAppPhone::normalize((string) DB::table('persons')->where('id', $user->person_id)->value('phone'));

        $device = $request->cookie(PushDevices::COOKIE);

        return Inertia::render('settings/notifications', [
            'kinds' => $rows,
            'push' => [
                'publicKey' => $this->push->publicKey(),
                'devices' => $this->devices->of($user->id, is_string($device) ? $device : null),
            ],
            'email' => $user->email,
            'whatsapp' => [
                'phone' => $phone === null ? null : WhatsAppPhone::mask($phone),
                'since' => $this->consents->activeSince($context->tenantId, $context->membershipId),
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $request->validate(['enabled' => ['array'], 'enabled.*' => ['string', 'max:60'], 'whatsapp' => ['array'], 'whatsapp.*' => ['string', 'max:60'], 'push' => ['array'], 'push.*' => ['string', 'max:60']]);
        $keys = array_column($this->visibleKinds(), 'key');
        $rows = [];

        foreach (self::CHANNELS as $channel => $field) {
            $enabled = array_map('strval', (array) $request->input($field, []));

            foreach ($keys as $key) {
                if (! in_array($key, $enabled, true)) {
                    $rows[] = ['user_id' => $user->id, 'kind' => $key, 'channel' => $channel, 'created_at' => now()];
                }
            }
        }

        DB::transaction(function () use ($user, $keys, $rows): void {
            DB::table('email_notification_opt_outs')->where('user_id', $user->id)->whereIn('kind', $keys)->delete();

            if ($rows !== []) {
                DB::table('email_notification_opt_outs')->insert($rows);
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pengaturan notifikasi disimpan.']);

        return back();
    }

    /**
     * Persetujuan WhatsApp oleh pemilik akun sendiri (nyalakan/matikan).
     */
    public function whatsapp(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $context = app(TenantContext::class)->require();
        $on = $request->boolean('aktif');

        if ($on) {
            if (WhatsAppPhone::normalize((string) DB::table('persons')->where('id', $user->person_id)->value('phone')) === null) {
                return back()->withErrors(['whatsapp' => 'Nomor HP Anda belum tercatat atau tidak sah. Minta petugas melengkapinya dulu.']);
            }

            $this->consents->grant($context->tenantId, $context->membershipId, WhatsAppConsents::SOURCE_SELF, $context->membershipId);
        } else {
            $this->consents->revoke($context->tenantId, $context->membershipId, WhatsAppConsents::SOURCE_SELF, $context->membershipId);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $on ? 'Notifikasi WhatsApp dinyalakan.' : 'Notifikasi WhatsApp dimatikan.']);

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
