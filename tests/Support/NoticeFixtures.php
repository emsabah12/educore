<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use Modules\Academic\Application\Guardian\GuardianAccounts;
use Modules\Core\Domain\Identity\User;
use Tests\TestCase;

/**
 * Bantuan tes notifikasi (PRD-016): orang tua berakun dan isi kotak notifikasinya.
 */
final class NoticeFixtures
{
    /** Tambahkan ibu berakun ke siswa yang sudah ada; dijalankan sebagai $admin. Kosongkan kotak notifikasinya sendiri bila perlu. */
    public static function guardian(TestCase $test, User $admin, string $tenantId, string $studentName, string $name = 'Siti Aminah', string $phone = '081311112222'): User
    {
        $studentId = (string) DB::table('ac_students as s')->join('memberships as m', 'm.id', '=', 's.membership_id')->join('persons as p', 'p.id', '=', 'm.person_id')->where('p.name', $studentName)->value('s.id');
        $test->flushSession();
        $test->actingAs($admin)->post(route('academic.guardians.store', ['student' => $studentId]), ['mode' => 'baru', 'relation' => 'IBU', 'name' => $name, 'gender' => 'P', 'phone' => $phone])->assertSessionHasNoErrors();
        app(GuardianAccounts::class)->provision($tenantId, $studentId, (string) DB::table('ac_student_guardians')->where('student_id', $studentId)->orderByDesc('created_at')->value('id'));
        $user = User::query()->where('username', $phone)->sole();
        $user->forceFill(['must_change_password' => false])->save();

        return $user;
    }

    /**
     * @return list<object{kind: string, title: string, body: string, path: string}>
     */
    public static function inbox(User $user, string $prefix = ''): array
    {
        return array_values(DB::table('user_notifications as n')->join('memberships as m', 'm.id', '=', 'n.membership_id')->where('m.person_id', $user->person_id)
            ->where('n.kind', 'like', $prefix.'%')->orderBy('n.created_at')->orderBy('n.id')->get(['n.kind', 'n.title', 'n.body', 'n.path'])->all());
    }
}
