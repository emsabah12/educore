<?php

namespace Modules\Core\Application\Notification;

/**
 * Registri template WhatsApp (PRD-010 DM-16b): modul mendaftarkan nama, teks body (dengan {{1}}, {{2}}, …), dan contoh
 * nilai. Dipakai `whatsapp:templates` (cek status & ajukan ke Meta lewat Kapso) dan `whatsapp:test` (kirim contoh),
 * sehingga teks yang diajukan selalu sama dengan yang dipakai kode.
 */
final class WhatsAppTemplates
{
    public const STOP = 'Balas BERHENTI bila tidak ingin menerima pesan ini.';

    /** @var array<string, array{name: string, text: string, example: list<string>}> */
    private array $templates = [];

    /**
     * @param  list<string>  $example
     */
    public function register(string $name, string $text, array $example): void
    {
        $this->templates[$name] = ['name' => $name, 'text' => $text, 'example' => $example];
    }

    /**
     * @return list<array{name: string, text: string, example: list<string>}>
     */
    public function all(): array
    {
        return array_values($this->templates);
    }

    /**
     * @return array{name: string, text: string, example: list<string>}|null
     */
    public function find(string $name): ?array
    {
        return $this->templates[$name] ?? null;
    }

    /**
     * Teks pesan WA Web (PRD-010 DM-17): teks template dengan {{1}}, {{2}}, … diisi parameter, ditambah ajakan
     * BERHENTI bila belum ada. Null bila template tidak terdaftar.
     *
     * @param  list<string>  $parameters
     */
    public function webText(string $name, array $parameters): ?string
    {
        $template = $this->find($name);

        if ($template === null) {
            return null;
        }

        $text = (string) preg_replace_callback('/\{\{(\d+)\}\}/', fn (array $match): string => $parameters[(int) $match[1] - 1] ?? '', $template['text']);

        return str_contains($text, 'BERHENTI') ? $text : $text.' '.self::STOP;
    }
}
