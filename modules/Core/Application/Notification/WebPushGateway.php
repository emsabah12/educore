<?php

namespace Modules\Core\Application\Notification;

use GuzzleHttp\Client;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\ContentEncoding;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Psr\Http\Client\ClientInterface;
use Psr\Log\NullLogger;
use Throwable;

/**
 * Web Push lewat minishlink/web-push (PRD-016 §5): isi pesan dienkripsi untuk perangkat tujuan, jadi layanan push
 * browser (Google, Apple, Mozilla, Microsoft) tidak bisa membacanya. Kunci VAPID hanya dari .env.
 */
final class WebPushGateway implements PushGateway
{
    /** Pesan yang belum sampai setelah sehari dibuang; isinya sudah ada di kotak notifikasi. */
    private const TTL_SECONDS = 86400;

    public function __construct(private readonly ?ClientInterface $client = null) {}

    public function publicKey(): ?string
    {
        $public = trim((string) config('services.webpush.public_key'));

        return $public === '' || trim((string) config('services.webpush.private_key')) === '' ? null : $public;
    }

    public function send(string $endpoint, string $publicKey, string $authToken, array $payload): PushResult
    {
        $key = $this->publicKey();

        // Alamat diperiksa lagi saat mengirim: server tidak boleh menghubungi alamat sembarang.
        if ($key === null || ! PushEndpoint::allowed($endpoint)) {
            return PushResult::Failed;
        }

        try {
            $push = new WebPush(
                ['VAPID' => ['subject' => (string) config('services.webpush.subject'), 'publicKey' => $key, 'privateKey' => trim((string) config('services.webpush.private_key'))]],
                ['TTL' => self::TTL_SECONDS],
                $this->client ?? new Client(['timeout' => 10, 'connect_timeout' => 5, 'allow_redirects' => false]),
                // Tanpa logger, saran pustaka (mis. ekstensi gmp belum ada) menjadi galat dan semua push gagal.
                logger: new NullLogger,
            );
            $report = $push->sendOneNotification(
                new Subscription($endpoint, $publicKey, $authToken, ContentEncoding::aes128gcm),
                json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            );
        } catch (Throwable $exception) {
            Log::warning('Push gagal disiapkan.', ['galat' => $exception->getMessage()]);

            return PushResult::Failed;
        }

        $status = $report->getResponse()?->getStatusCode();

        if ($status !== null && $status >= 200 && $status < 300) {
            return PushResult::Sent;
        }

        if ($status === 404 || $status === 410) {
            return PushResult::Gone;
        }

        // Alamat perangkat tidak dicatat: siapa pun yang memilikinya bersama kunci bisa mengirim ke perangkat itu.
        Log::warning('Push ditolak layanan push.', ['layanan' => parse_url($endpoint, PHP_URL_HOST), 'status' => $status]);

        return PushResult::Failed;
    }
}
