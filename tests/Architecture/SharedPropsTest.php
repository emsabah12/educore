<?php

use Symfony\Component\Finder\Finder;

/*
 * Data halaman (Inertia::render) tidak boleh memakai nama yang sama dengan data bersama (Inertia::share dan
 * HandleInertiaRequests): data halaman menang, sehingga menu samping membaca data yang salah. Pernah terjadi dua kali:
 * `name` menimpa nama aplikasi (MT-1b) dan `partner` membuat layar putih di detail mitra (LD-1-fix1).
 */

test('nama data halaman tidak menimpa data bersama', function () {
    $root = dirname(__DIR__, 2);
    $shared = ['name', 'auth', 'context', 'permissions', 'unreadNotifications', 'sidebarOpen', 'sidebarWidth'];
    $files = Finder::create()->files()->name('*.php')->in(["{$root}/modules", "{$root}/app"]);

    foreach ($files as $file) {
        preg_match_all("/Inertia::share\('(\w+)'/", $file->getContents(), $matches);
        array_push($shared, ...$matches[1]);
    }

    // Tabrakan lama (sebelum aturan ini): hanya menyembunyikan menu Kamar saya / Aset di halaman itu, tidak membuat galat.
    $known = ['dormitory', 'inventory'];
    $clashes = [];

    foreach ($files as $file) {
        preg_match_all("/Inertia::render\('([^']+)',\s*\[(.*?)\n {8}\]\)/s", $file->getContents(), $renders, PREG_SET_ORDER);

        foreach ($renders as $render) {
            preg_match_all("/^ {12}'(\w+)' =>/m", $render[2], $keys);

            foreach (array_diff(array_intersect($keys[1], $shared), $known) as $key) {
                $clashes[] = "{$render[1]}: {$key}";
            }
        }
    }

    expect($clashes)->toBe([])
        ->and($shared)->toContain('myBusiness');
});
