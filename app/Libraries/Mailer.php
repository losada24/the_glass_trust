<?php

namespace App\Libraries;

use App\Models\SettingModel;

/**
 * Sends documents (quotes, price lists…) through the SMTP account configured in Settings → Email.
 * The SMTP password is stored encrypted with the application's encryption key.
 */
class Mailer
{
    public const CRYPTO = ['none' => 'None', 'tls' => 'STARTTLS (587)', 'ssl' => 'SSL / TLS (465)'];

    /** Saved email settings (password decrypted; empty string when missing or undecryptable). */
    public static function settings(): array
    {
        $s = (new SettingModel())->allKeyed();

        $pass = '';
        if (! empty($s['mail_pass'])) {
            try {
                $pass = (string) service('encrypter')->decrypt(base64_decode($s['mail_pass'], true) ?: '');
            } catch (\Throwable $e) {
                $pass = '';
            }
        }

        return [
            'from_name'  => (string) ($s['mail_from_name'] ?? ''),
            'from_email' => (string) ($s['mail_from_email'] ?? ''),
            'reply_to'   => (string) ($s['mail_reply_to'] ?? ''),
            'host'       => (string) ($s['mail_host'] ?? ''),
            'port'       => (string) ($s['mail_port'] ?? ''),
            'crypto'     => (string) ($s['mail_crypto'] ?? 'tls'),
            'user'       => (string) ($s['mail_user'] ?? ''),
            'pass'       => $pass,
            'has_pass'   => ! empty($s['mail_pass']),
        ];
    }

    public static function encryptPassword(string $plain): string
    {
        return base64_encode(service('encrypter')->encrypt($plain));
    }

    /** Email is "configured" when there is a server, a port and a valid sender address. */
    public static function configured(): bool
    {
        $c = self::settings();

        return $c['host'] !== '' && ctype_digit($c['port']) && (int) $c['port'] > 0 && filter_var($c['from_email'], FILTER_VALIDATE_EMAIL) !== false;
    }

    /**
     * @param array{to:string,cc?:string,subject:string,view:string,data?:array,reply_to?:string,attachments?:list<array{content:string,name:string,mime:string}>} $o
     *
     * @return array{ok:bool,error:?string}
     */
    public function send(array $o): array
    {
        $c = self::settings();
        if (! self::configured()) {
            return ['ok' => false, 'error' => 'Email is not configured. Set it up in Settings → Email.'];
        }

        $email = \Config\Services::email(null, false);
        $email->initialize([
            'protocol'      => 'smtp',
            'SMTPHost'      => $c['host'],
            'SMTPPort'      => (int) $c['port'],
            'SMTPUser'      => $c['user'],
            'SMTPPass'      => $c['pass'],
            'SMTPCrypto'    => $c['crypto'] === 'none' ? '' : $c['crypto'],
            'SMTPTimeout'   => 15,
            'SMTPKeepAlive' => false,
            'mailType'      => 'html',
            'charset'       => 'UTF-8',
            'newline'       => "\r\n",
            'CRLF'          => "\r\n",
            'wordWrap'      => false,
        ]);

        $email->setFrom($c['from_email'], $c['from_name'] ?: (string) gt_setting('app_name', 'Glass Trust'));
        $reply = $o['reply_to'] ?? $c['reply_to'];
        if ($reply) {
            $email->setReplyTo($reply);
        }
        $email->setTo($o['to']);
        if (! empty($o['cc'])) {
            $email->setCC($o['cc']);
        }
        $email->setSubject($o['subject']);

        // Company logo, embedded (PNG: webp is not supported by most mail clients).
        $logoSrc = '';
        if ($png = self::logoPng()) {
            // No MIME argument: CodeIgniter then reads the file (with a MIME it would treat the path as the content).
            $email->attach($png, 'inline', 'logo.png');
            $logoSrc = 'cid:' . $email->setAttachmentCID($png);
        }

        // Files built in memory (e.g. a PDF): with a MIME type CodeIgniter takes the first argument as the content.
        foreach ($o['attachments'] ?? [] as $a) {
            $email->attach($a['content'], 'attachment', $a['name'], $a['mime']);
        }

        $html = view($o['view'], ($o['data'] ?? []) + ['logoSrc' => $logoSrc]);
        $email->setMessage($html);
        // Plain-text alternative: keep line breaks and cell separation.
        $plain = preg_replace('/<(style|head)[^>]*>.*?<\/\1>/is', '', $html);
        $plain = preg_replace('/<\s*(br|\/p|\/div|\/tr|\/h\d)[^>]*>/i', "\n", $plain);
        $plain = preg_replace('/<\s*\/t[dh]\s*>/i', '  ', $plain);
        $plain = html_entity_decode(strip_tags($plain), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $plain = trim(preg_replace(["/[ \t]+/", "/\n[ \t]+/", "/\n{3,}/"], [' ', "\n", "\n\n"], $plain));
        $email->setAltMessage($plain);

        if ($email->send(false)) {
            return ['ok' => true, 'error' => null];
        }

        return ['ok' => false, 'error' => $this->cleanError($email->printDebugger(['headers']), $c['pass'], $c['host'], $c['port'])];
    }

    /** PNG copy of the logo (cached), because webp does not render in many mail clients. */
    public static function logoPng(): ?string
    {
        $src = FCPATH . ltrim((string) gt_setting('logo'), '/');
        if (! is_file($src) || ! function_exists('imagecreatefromstring')) {
            return null;
        }
        $dir = WRITEPATH . 'cache/';
        $dst = $dir . 'email-logo-' . filemtime($src) . '.png';
        if (is_file($dst)) {
            return $dst;
        }

        $im = @imagecreatefromstring((string) file_get_contents($src));
        if (! $im) {
            return null;
        }
        $w = imagesx($im);
        $h = imagesy($im);
        $tw = min(420, $w);
        $th = (int) round($h * $tw / $w);
        $out = imagecreatetruecolor($tw, $th);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagefill($out, 0, 0, imagecolorallocatealpha($out, 255, 255, 255, 127));
        imagecopyresampled($out, $im, 0, 0, 0, 0, $tw, $th, $w, $h);
        imagepng($out, $dst, 6);

        return is_file($dst) ? $dst : null;
    }

    private function cleanError(string $debug, string $password, string $host = '', string $port = ''): string
    {
        $text = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($debug))));
        if ($password !== '') {
            $text = str_replace($password, '••••', $text);
        }
        // CodeIgniter echoes the message headers after its own message: drop them.
        $text = preg_split('/Date:\s*[A-Z][a-z]{2},/', $text)[0];

        // The SMTP server's own reply (4xx / 5xx) is the most useful thing to show.
        if (preg_match('/\b([45]\d\d)[ -]([^<]{3,160})/', $text, $m)) {
            return trim($m[1] . ' ' . $m[2]);
        }
        if (stripos($text, 'authenticat') !== false) {
            return 'The mail server rejected the username or password.';
        }

        return 'Could not connect to the mail server' . ($host !== '' ? " ({$host}:{$port})" : '') . '. Check the host, port and encryption, and that your network allows the connection.';
    }}
