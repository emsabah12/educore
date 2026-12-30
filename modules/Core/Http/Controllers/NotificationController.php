<?php

namespace Modules\Core\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Domain\Identity\User;
use Modules\Core\Domain\Tenancy\TenantContext;

/**
 * Kotak notifikasi (ikon lonceng, PRD-016 OD-NT-03): hanya milik sendiri di yayasan kerja aktif.
 */
final class NotificationController
{
    public function index(): Response
    {
        $page = DB::table('user_notifications')
            ->where('membership_id', $this->membershipId())
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(20, ['id', 'title', 'body', 'read_at', 'created_at']);
        $items = [];

        foreach ($page->items() as $row) {
            $items[] = [
                'id' => (string) $row->id,
                'title' => (string) $row->title,
                'body' => (string) $row->body,
                'read' => $row->read_at !== null,
                'at' => (string) $row->created_at,
            ];
        }

        return Inertia::render('notifications/index', [
            'items' => $items,
            'page' => $page->currentPage(),
            'lastPage' => $page->lastPage(),
        ]);
    }

    /**
     * Tandai dibaca lalu buka halamannya; dipakai kotak notifikasi dan ketukan push. Hak akses halaman tujuan tetap
     * diperiksa halaman itu sendiri.
     */
    public function open(Request $request, string $notification): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $row = DB::table('user_notifications as n')->join('memberships as m', 'm.id', '=', 'n.membership_id')
            ->where('n.id', $notification)->where('m.person_id', $user->person_id)
            ->first(['n.path', 'n.membership_id']);
        abort_if($row === null, 404);

        if ((string) $row->membership_id !== $this->membershipId()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Notifikasi ini dari yayasan lain. Ganti yayasan dulu, lalu buka dari ikon lonceng.']);

            return redirect()->route('notifications.index');
        }

        DB::table('user_notifications')->where('id', $notification)->whereNull('read_at')->update(['read_at' => now()]);

        return redirect((string) $row->path);
    }

    public function readAll(): RedirectResponse
    {
        DB::table('user_notifications')->where('membership_id', $this->membershipId())->whereNull('read_at')->update(['read_at' => now()]);

        return back();
    }

    private function membershipId(): string
    {
        return app(TenantContext::class)->require()->membershipId;
    }
}
