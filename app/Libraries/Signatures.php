<?php

namespace App\Libraries;

use App\Models\QuoteModel;

/**
 * Customer signatures on a quote: drawn on screen (in person) or on the customer's phone
 * from an emailed link. The PNG is kept in writable/signatures (never publicly served).
 */
class Signatures
{
    public const TTL_DAYS = 14;

    public static function dir(): string
    {
        $dir = WRITEPATH . 'signatures/';
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        return $dir;
    }

    public static function path(?string $file): ?string
    {
        $file = basename((string) $file);

        return $file !== '' && is_file(self::dir() . $file) ? self::dir() . $file : null;
    }

    /** @return string|null error message, or null when the data URL is a usable drawn signature */
    public static function decode(string $dataUrl, ?string &$png): ?string
    {
        if (! preg_match('#^data:image/png;base64,([A-Za-z0-9+/=\s]+)$#', $dataUrl, $m)) {
            return 'Draw the signature in the box.';
        }
        $png = base64_decode(preg_replace('/\s+/', '', $m[1]), true);
        if ($png === false || strlen($png) > 600 * 1024) {
            return 'The signature image is invalid or too large.';
        }
        $info = @getimagesizefromstring($png);
        if (! $info || $info[2] !== IMAGETYPE_PNG || $info[0] > 2400 || $info[1] > 1200) {
            return 'The signature image is invalid.';
        }

        // Must contain actual ink, not a blank canvas.
        $im = @imagecreatefromstring($png);
        if (! $im) {
            return 'The signature image is invalid.';
        }
        $ink = 0;
        for ($y = 0; $y < $info[1]; $y += 2) {
            for ($x = 0; $x < $info[0]; $x += 2) {
                if (((imagecolorat($im, $x, $y) >> 24) & 127) < 100 && ++$ink >= 30) {
                    break 2;
                }
            }
        }
        if ($ink < 30) {
            return 'Please draw the signature in the box.';
        }

        return null;
    }

    /** Saves the signature on the quote and closes any pending email request. @return string|null error */
    public static function store(array $quote, string $dataUrl, string $name, string $via, ?string $ip): ?string
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 120) {
            return 'Type the name of the person who signs.';
        }
        if ($err = self::decode($dataUrl, $png)) {
            return $err;
        }

        $file = sprintf('quote-%d-%s.png', $quote['id'], bin2hex(random_bytes(6)));
        if (file_put_contents(self::dir() . $file, $png) === false) {
            return 'The signature could not be saved. Please try again.';
        }
        if ($old = self::path($quote['signature_file'] ?? null)) {
            @unlink($old);
        }

        (new QuoteModel())->update($quote['id'], [
            'sign_status'     => 'signed',
            // The token hash stays, so reopening the emailed link says "already signed" instead of "not found".
            'sign_expires_at' => null,
            'signed_at'       => date('Y-m-d H:i:s'),
            'signer_name'     => $name,
            'signed_via'      => $via,
            'signature_file'  => $file,
            'signer_ip'       => $ip,
        ]);

        return null;
    }

    /** New single-use signing link token (only its hash is stored). */
    public static function newToken(int $quoteId, string $email): string
    {
        $token = bin2hex(random_bytes(24));
        (new QuoteModel())->update($quoteId, [
            'sign_status'     => 'pending',
            'sign_token_hash' => hash('sha256', $token),
            'sign_sent_to'    => $email,
            'sign_sent_at'    => date('Y-m-d H:i:s'),
            'sign_expires_at' => date('Y-m-d H:i:s', strtotime('+' . self::TTL_DAYS . ' days')),
        ]);

        return $token;
    }

    public static function findByToken(string $token): ?array
    {
        if (! preg_match('/^[a-f0-9]{48}$/', $token)) {
            return null;
        }

        return (new QuoteModel())->where('sign_token_hash', hash('sha256', $token))->first();
    }

    /** Drops the signature and any open request (used when the quote changes after being signed). */
    public static function reset(array $quote): void
    {
        if ($old = self::path($quote['signature_file'] ?? null)) {
            @unlink($old);
        }
        (new QuoteModel())->update($quote['id'], [
            'sign_status' => 'none', 'sign_token_hash' => null, 'sign_sent_to' => null, 'sign_sent_at' => null, 'sign_expires_at' => null,
            'signed_at' => null, 'signer_name' => null, 'signed_via' => null, 'signature_file' => null, 'signer_ip' => null,
            'prod_requested_at' => null, 'prod_requested_by' => null,   // the dealer's request went with the signature
            'accept_name' => null, 'accept_reference' => null, 'accept_date' => null,
        ]);
        (new \App\Models\NotificationModel())->closeForQuote((int) $quote['id'], 'production_request');
    }
}
