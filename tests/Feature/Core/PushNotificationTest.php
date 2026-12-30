<?php

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Minishlink\WebPush\VAPID;
use Modules\Core\Application\Context\WorkContextSession;
use Modules\Core\Application\Notification\EmailMessage;
use Modules\Core\Application\Notification\EmailNotificationKinds;
use Modules\Core\Application\Notification\PushDevices;
use Modules\Core\Application\Notification\PushEndpoint;
use Modules\Core\Application\Notification\PushGateway;
use Modules\Core\Application\Notification\PushResult;
use Modules\Core\Application\Notification\SendEmailNotification;
use Modules\Core\Application\Notification\SendPushNotification;
use Modules\Core\Application\Notification\WebPushGateway;
use Modules\Core\Database\Seeders\DevAccountsSeeder;
use Modules\Core\Database\Seeders\FirstTenantSeeder;
use Modules\Core\Domain\Identity\User;
use Modules\Core\Domain\Tenancy\Membership;
use Modules\Core\Domain\Tenancy\Tenant;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;
use Tests\Support\FakePushGateway;

/*
 * Kotak notifikasi dan push (PRD-016 NT-1). Jenis tiruan `uji.kabar` dikirim ke admin dan guru lewat pengirim bersama;
 * layanan push diganti tiruan yang mencatat kiriman.
 */

beforeEach(function () {
    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);
    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $this->admin = DevAccounts::user('admin.yayasan');
    $this->guru = DevAccounts::user('guru');
    $this->gateway = new FakePushGateway;
    $this->app->instance(PushGateway::class, $this->gateway);
    app(EmailNotificationKinds::class)->register('uji.kabar', 'Kabar uji', 'Untuk test.', EmailNotificationKinds::GROUP_STAFF, fn (): bool => true);
    Notification::fake();
});

function ntfMember(mixed $test, User $user): string
{
    return (string) Membership::query()->withoutGlobalScopes()->where('tenant_id', $test->tenant->id)->where('person_id', $user->person_id)->value('id');
}

/**
 * @return array{endpoint: string, public_key: string, auth_token: string}
 */
function ntfKeys(string $device): array
{
    return ['endpoint' => "https://fcm.googleapis.com/fcm/send/{$device}", 'public_key' => str_repeat('B', 87), 'auth_token' => str_repeat('a', 22)];
}

function ntfDevice(User $user, string $device): string
{
    $keys = ntfKeys($device);

    return app(PushDevices::class)->register($user->id, $keys['endpoint'], $keys['public_key'], $keys['auth_token'], 'Mozilla/5.0 (Linux; Android 15) Chrome/140 Mobile');
}

function ntfSend(mixed $test, ?User $except = null, string $path = '/dashboard'): void
{
    app(SendEmailNotification::class)->send($test->tenant->id, 'uji.kabar', [ntfMember($test, $test->admin), ntfMember($test, $test->guru)],
        new EmailMessage('Catatan pelanggaran asrama: Ahmad', ['Baris satu.', 'Baris dua.'], 'Buka', $path), $except === null ? null : ntfMember($test, $except));
}

test('kotak notifikasi: satu baris per penerima, pelaku dikecualikan, angka lonceng, buka = dibaca, milik sendiri saja', function () {
    ntfSend($this, $this->guru);
    expect(DB::table('user_notifications')->pluck('membership_id')->all())->toBe([ntfMember($this, $this->admin)]);
    ntfSend($this);
    expect(DB::table('user_notifications')->count())->toBe(3);

    $this->actingAs($this->admin)->get(route('notifications.index'))->assertInertia(fn (Assert $page) => $page
        ->component('notifications/index')->has('items', 2)->where('unreadNotifications', 2)
        ->where('items.0.title', 'Catatan pelanggaran asrama: Ahmad')->where('items.0.body', "Baris satu.\nBaris dua.")->where('items.0.read', false));

    $mine = (string) DB::table('user_notifications')->where('membership_id', ntfMember($this, $this->admin))->value('id');
    $other = (string) DB::table('user_notifications')->where('membership_id', ntfMember($this, $this->guru))->value('id');
    $this->get(route('notifications.open', ['notification' => $mine]))->assertRedirect('/dashboard');
    $this->get(route('notifications.open', ['notification' => $other]))->assertNotFound();
    $this->get('/notifikasi/bukan-uuid/buka')->assertNotFound();
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('unreadNotifications', 1));

    $this->post(route('notifications.read-all'))->assertRedirect();
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('unreadNotifications', 0));
    // Milik guru tidak ikut tertandai.
    expect(DB::table('user_notifications')->where('id', $other)->value('read_at'))->toBeNull();
});

test('kotak notifikasi: akun atau keanggotaan nonaktif dilewati; tamu diminta masuk; 20 per halaman; dihapus setelah 180 hari', function () {
    DB::table('users')->where('id', $this->guru->id)->update(['status' => 'INACTIVE']);

    foreach (range(1, 21) as $_) {
        ntfSend($this);
    }

    expect(DB::table('user_notifications')->count())->toBe(21);
    $this->get(route('notifications.index'))->assertRedirect(route('login'));
    $this->actingAs($this->admin)->get(route('notifications.index'))->assertInertia(fn (Assert $page) => $page->has('items', 20)->where('lastPage', 2));
    $this->get(route('notifications.index', ['page' => 2]))->assertInertia(fn (Assert $page) => $page->has('items', 1));

    $this->travel(179)->days();
    $this->artisan('notifications:prune-inbox')->expectsOutput('0 notifikasi lama dihapus.');
    $this->travel(2)->days();
    $this->artisan('notifications:prune-inbox')->expectsOutput('21 notifikasi lama dihapus.');
});

test('notifikasi yayasan lain tidak dibuka di konteks yang salah', function () {
    ntfSend($this);
    $id = (string) DB::table('user_notifications')->where('membership_id', ntfMember($this, $this->admin))->value('id');
    $other = CoreFixtures::tenant('YYS-LAIN');
    $membership = CoreFixtures::member($this->admin, $other);
    DB::table('user_notifications')->where('id', $id)->update(['tenant_id' => $other->id, 'membership_id' => $membership->id]);

    $this->actingAs($this->admin)->withSession([WorkContextSession::MEMBERSHIP => ntfMember($this, $this->admin)]);
    $this->get(route('notifications.open', ['notification' => $id]))->assertRedirect(route('notifications.index'));
    expect(DB::table('user_notifications')->where('id', $id)->value('read_at'))->toBeNull();
});

test('push: ke semua perangkat penerima, tanpa nama atau rincian; jenis yang dimatikan dilewati', function () {
    ntfDevice($this->guru, 'hp');
    ntfDevice($this->guru, 'laptop');
    ntfDevice($this->admin, 'hp-admin');

    $this->actingAs($this->admin)->post(route('email-notifications.update'), ['enabled' => ['uji.kabar'], 'whatsapp' => ['uji.kabar']])->assertSessionHasNoErrors();
    $this->get(route('email-notifications.edit'))->assertInertia(fn (Assert $page) => $page
        ->where('kinds', fn ($kinds) => collect($kinds)->firstWhere('key', 'uji.kabar')['push'] === false && collect($kinds)->firstWhere('key', 'uji.kabar')['enabled'] === true));

    ntfSend($this);
    expect(collect($this->gateway->sent)->pluck('endpoint')->sort()->values()->all())
        ->toBe(['https://fcm.googleapis.com/fcm/send/hp', 'https://fcm.googleapis.com/fcm/send/laptop'])
        ->and(json_encode($this->gateway->sent))->not->toContain('Ahmad')->not->toContain('Baris');

    $payload = $this->gateway->sent[0]['payload'];
    $id = (string) DB::table('user_notifications')->where('membership_id', ntfMember($this, $this->guru))->value('id');
    expect($payload)->toBe(['title' => 'Kabar uji', 'body' => 'Ketuk untuk melihat rinciannya.', 'url' => "/notifikasi/{$id}/buka", 'tag' => $id])
        ->and(DB::table('push_subscriptions')->whereNotNull('last_sent_at')->count())->toBe(2)
        // Push dimatikan, kotak notifikasi tetap terisi.
        ->and(DB::table('user_notifications')->where('membership_id', ntfMember($this, $this->admin))->count())->toBe(1);
});

test('push: transaksi batal tidak mengirim; perangkat mati dihapus; gagal dilempar ke antrean; sudah dibaca dilewati', function () {
    ntfDevice($this->admin, 'hp');

    try {
        DB::transaction(function (): void {
            ntfSend($this);

            throw new RuntimeException('batal');
        });
    } catch (RuntimeException) {
    }

    expect($this->gateway->sent)->toBe([])->and(DB::table('user_notifications')->count())->toBe(0);

    Queue::fake();
    ntfSend($this);
    Queue::assertPushed(SendPushNotification::class, 1);
    $job = Queue::pushed(SendPushNotification::class)->first();
    $run = fn () => $job->handle($this->gateway, app(EmailNotificationKinds::class));

    $this->gateway->result = PushResult::Failed;
    expect($run)->toThrow(RuntimeException::class)->and(DB::table('push_subscriptions')->count())->toBe(1);

    $this->gateway->result = PushResult::Gone;
    DB::table('user_notifications')->update(['read_at' => now()]);
    $run();
    expect($this->gateway->sent)->toHaveCount(1);

    DB::table('user_notifications')->update(['read_at' => null]);
    $run();
    expect(DB::table('push_subscriptions')->count())->toBe(0);
    $run();
    expect($this->gateway->sent)->toHaveCount(2);
});

test('perangkat: aktifkan, kirim uji, matikan; hanya milik sendiri; layanan push asing ditolak', function () {
    $this->actingAs($this->admin);

    foreach (['http://fcm.googleapis.com/x', 'https://127.0.0.1/x', 'https://fcm.googleapis.com.jahat.test/x', 'https://fcm.googleapis.com@jahat.test/x', 'https://fcm.googleapis.com:8443/x'] as $bad) {
        expect(PushEndpoint::allowed($bad))->toBeFalse();
        $this->post(route('push-devices.store'), ['endpoint' => $bad] + ntfKeys('x'))->assertSessionHasErrors('push');
    }

    $this->post(route('push-devices.store'), ['auth_token' => 'pendek'] + ntfKeys('x'))->assertSessionHasErrors('push');
    $this->post(route('push-devices.store'), ['endpoint' => ['larik']] + ntfKeys('x'))->assertSessionHasErrors('push');
    $this->post(route('push-devices.test'))->assertSessionHasErrors('push');

    foreach (['https://updates.push.services.mozilla.com/wpush/v2/x', 'https://web.push.apple.com/x', 'https://wns2-sg2p.notify.windows.com/w/?token=x'] as $good) {
        expect(PushEndpoint::allowed($good))->toBeTrue();
    }

    $response = $this->withHeader('User-Agent', 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) Version/18.0 Safari/604.1')
        ->post(route('push-devices.store'), ntfKeys('hp'))->assertSessionHasNoErrors();
    $id = (string) DB::table('push_subscriptions')->sole()->id;
    $response->assertCookie(PushDevices::COOKIE, $id);

    $this->withCookie(PushDevices::COOKIE, $id)->get(route('email-notifications.edit'))->assertInertia(fn (Assert $page) => $page
        ->where('push.publicKey', 'kunci-publik')->where('push.devices.0.label', 'Safari di iPhone')->where('push.devices.0.current', true)
        ->missing('push.devices.0.endpoint'));
    $this->withCookie(PushDevices::COOKIE, $id)->post(route('push-devices.test'))->assertSessionHasNoErrors();
    expect($this->gateway->sent)->toHaveCount(1)->and($this->gateway->sent[0]['payload']['title'])->toBe('Uji notifikasi Educore');

    $this->gateway->result = PushResult::Failed;
    $this->withCookie(PushDevices::COOKIE, $id)->post(route('push-devices.test'))->assertSessionHasErrors('push');
    $this->post(route('push-devices.destroy', ['device' => ntfDevice($this->guru, 'hp-guru')]))->assertNotFound();
    $this->post(route('push-devices.destroy', ['device' => $id]))->assertSessionHasNoErrors();
    expect(DB::table('push_subscriptions')->pluck('user_id')->all())->toBe([$this->guru->id]);
});

test('satu perangkat satu akun: menyalakan ulang memindahkan; maksimal 10 perangkat', function () {
    $first = ntfDevice($this->admin, 'hp');
    expect(ntfDevice($this->guru, 'hp'))->toBe($first)
        ->and(DB::table('push_subscriptions')->sole()->user_id)->toBe($this->guru->id);

    foreach (range(1, 12) as $i) {
        $this->travel(1)->minutes();
        ntfDevice($this->admin, "perangkat-{$i}");
    }

    expect(DB::table('push_subscriptions')->where('user_id', $this->admin->id)->count())->toBe(10)
        ->and(DB::table('push_subscriptions')->where('endpoint', 'like', '%/perangkat-1')->exists())->toBeFalse();
});

test('keluar akun menghentikan push di perangkat itu saja; masuk dengan akun lain melepas akun sebelumnya', function () {
    $hp = ntfDevice($this->admin, 'hp');
    $laptop = ntfDevice($this->admin, 'laptop');
    $this->actingAs($this->admin)->withCookie(PushDevices::COOKIE, $hp)->post(route('logout'));
    expect(DB::table('push_subscriptions')->pluck('id')->all())->toBe([$laptop]);

    $this->withCookie(PushDevices::COOKIE, $laptop)->post(route('login.store'), ['login' => $this->guru->email, 'email' => $this->guru->email, 'password' => DevAccountsSeeder::PASSWORD]);
    $this->assertAuthenticatedAs($this->guru);
    expect(DB::table('push_subscriptions')->count())->toBe(0);
});

test('push belum diatur di server: kotak tetap jalan, pengaturan menjelaskan', function () {
    ntfDevice($this->admin, 'hp');
    $this->gateway->key = null;
    ntfSend($this);
    expect($this->gateway->sent)->toBe([])->and(DB::table('user_notifications')->count())->toBe(2);
    $this->actingAs($this->admin)->post(route('push-devices.store'), ntfKeys('baru'))->assertSessionHasErrors('push');
    $this->get(route('email-notifications.edit'))->assertInertia(fn (Assert $page) => $page->where('push.publicKey', null));
});

test('pengirim web push: terenkripsi, bertanda tangan server, dan membaca jawaban layanan', function () {
    // Windows: PHP tanpa openssl.cnf tidak bisa membuat kunci (README §7.10). Server Linux tidak terpengaruh.
    if (openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]) === false) {
        $this->markTestSkipped('OpenSSL di komputer ini belum bisa membuat kunci; atur OPENSSL_CONF (README §7.10).');
    }

    $server = VAPID::createVapidKeys();
    $device = VAPID::createVapidKeys();
    config(['services.webpush' => ['public_key' => $server['publicKey'], 'private_key' => $server['privateKey'], 'subject' => 'https://educore.test']]);
    $history = [];
    $stack = HandlerStack::create(new MockHandler([new Response(201), new Response(410), new Response(429), new Response(403)]));
    $stack->push(Middleware::history($history));
    $gateway = new WebPushGateway(new Client(['handler' => $stack, 'http_errors' => false]));
    $send = fn (string $endpoint = 'https://fcm.googleapis.com/fcm/send/abc') => $gateway->send($endpoint, $device['publicKey'], rtrim(strtr(base64_encode(str_repeat('k', 16)), '+/', '-_'), '='),
        ['title' => 'Judul rahasia', 'body' => 'Isi', 'url' => '/notifikasi', 'tag' => 't']);

    expect([$send(), $send(), $send(), $send()])->toBe([PushResult::Sent, PushResult::Gone, PushResult::Failed, PushResult::Failed])
        ->and($send('https://jahat.test/x'))->toBe(PushResult::Failed)
        ->and($history)->toHaveCount(4);

    $request = $history[0]['request'];
    expect($request->getHeaderLine('Content-Encoding'))->toBe('aes128gcm')
        ->and($request->getHeaderLine('Authorization'))->toStartWith('vapid t=')->toContain($server['publicKey'])
        ->and((string) $request->getBody())->not->toContain('Judul rahasia');

    config(['services.webpush.private_key' => null]);
    expect($gateway->publicKey())->toBeNull();
});
