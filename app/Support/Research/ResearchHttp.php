<?php

namespace App\Support\Research;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Klien HTTP bersama untuk layanan data riset. Hanya mengirim ID peneliti/DOI;
 * tidak pernah menyertakan nama, email, atau data pribadi pengguna.
 */
class ResearchHttp
{
    public const USER_AGENT = 'ResearchProfileSync/1.0';

    public static function client(): PendingRequest
    {
        return Http::withUserAgent(self::USER_AGENT)
            ->acceptJson()
            ->timeout(25)
            ->connectTimeout(10)
            ->retry(2, 500, fn ($exception) => $exception instanceof ConnectionException, throw: false);
    }

    /**
     * Jalankan permintaan dan ubah kegagalan jaringan/HTTP menjadi pesan yang ramah pengguna.
     *
     * Dengan $nullOnNotFound, respons 404 dikembalikan sebagai null (data tidak ditemukan).
     *
     * @param  callable(): Response  $request
     */
    public static function send(string $service, callable $request, bool $nullOnNotFound = false): ?Response
    {
        try {
            $response = $request();
        } catch (ConnectionException) {
            throw new ResearchSyncException("{$service} tidak dapat dihubungi. Periksa koneksi server lalu coba lagi.");
        }

        if ($nullOnNotFound && $response->status() === 404) {
            return null;
        }

        if ($response->status() === 429) {
            throw new ResearchSyncException("{$service} sedang membatasi permintaan. Coba lagi beberapa menit lagi.");
        }

        if ($response->failed()) {
            throw new ResearchSyncException("{$service} mengembalikan galat ({$response->status()}). Coba lagi nanti.");
        }

        return $response;
    }
}
