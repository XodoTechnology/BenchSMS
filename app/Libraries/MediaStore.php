<?php

namespace App\Libraries;

use App\Models\MessageAttachmentModel;

/** MMS media persistence -- files live under writable/uploads/mms/{message_id}/ */
class MediaStore
{
    const MAX_BYTES = 5 * 1024 * 1024; // MMS practical ceiling
    const MAX_REDIRECTS = 3;

    /**
     * Fetch a remote media URL and attach it to a message.
     * SSRF-guarded: only public http(s) targets, DNS answers validated AND
     * pinned into curl (no re-resolution window), every redirect hop re-validated.
     */
    public static function fetchRemote(int $messageId, string $url): bool
    {
        $target = self::publicHttpTarget($url);
        if (!$target) return false;

        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            [$data, $mime, $code, $location] = self::fetchOnce($target);
            if ($location) {
                $next = self::publicHttpTarget(self::resolveRedirect($target['url'], $location));
                if (!$next) return false;
                $target = $next;
                continue;
            }
            if (!$data || $code >= 400 || strlen($data) > self::MAX_BYTES) return false;

            $ext  = \Config\Mimes::guessExtensionFromType(explode(';', $mime)[0]) ?? 'bin';
            $name = basename((string) (parse_url($target['url'], PHP_URL_PATH) ?: '')) ?: 'media';
            return self::put($messageId, $data, explode(';', $mime)[0], $name, $ext);
        }
        return false;
    }

    /**
     * Returns ['url','host','port','ips'] only when the URL is http(s) and every
     * DNS answer is a public IP. The resolved IPs are pinned into the curl
     * request so a hostile DNS server cannot rebind between check and fetch.
     */
    protected static function publicHttpTarget(string $url): ?array
    {
        $parts = parse_url(trim($url));
        $scheme = strtolower($parts['scheme'] ?? '');
        if (!$parts || !in_array($scheme, ['http', 'https'], true)) {
            return null;
        }
        $host = $parts['host'] ?? '';
        if ($host === '') return null;
        $port = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));

        $ips = self::resolveIps($host);
        if (!$ips) return null; // unresolvable or literal-IP failure: refuse
        foreach ($ips as $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return null; // any private/reserved answer poisons the host
            }
        }
        // IPv4 only: CURLOPT_RESOLVE cannot safely pin AAAA answers (curl
        // fails the whole request when a pinned v6 is unreachable), and an
        // unpinned AAAA lookup would reopen the rebinding window. IPv6-only
        // origins are refused -- rare for media CDNs, and the caller falls
        // back to sending the URL as text.
        $ips = array_values(array_filter($ips, fn ($ip) => filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)));
        if (!$ips) return null;
        return ['url' => $url, 'host' => $host, 'port' => $port, 'ips' => $ips];
    }

    /** All A/AAAA answers for a host, or the literal itself when it is an IP. */
    protected static function resolveIps(string $host): array
    {
        $host = trim($host, '[]');
        if (filter_var($host, FILTER_VALIDATE_IP)) return [$host];
        $ips = [];
        foreach (dns_get_record($host, DNS_A + DNS_AAAA) ?: [] as $rec) {
            if (!empty($rec['ip']))   $ips[] = $rec['ip'];
            if (!empty($rec['ipv6'])) $ips[] = $rec['ipv6'];
        }
        return $ips;
    }

    /** One GET, no auto-redirect; returns [body, mime, code, location|null]. */
    protected static function fetchOnce(array $target): array
    {
        $headers = [];
        $data = '';
        $size = 0;
        $ch = curl_init($target['url']);

        // Pin the pre-validated IPv4s so curl cannot re-resolve to a private
        // address (DNS rebinding). Hostname is still used for SNI/Host/cert.
        $resolve = [];
        foreach ($target['ips'] as $ip) {
            $resolve[] = $target['host'] . ':' . $target['port'] . ':' . $ip;
        }

        curl_setopt_array($ch, [
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_IPRESOLVE      => CURL_IPRESOLVE_V4,
            CURLOPT_RESOLVE        => $resolve,
            CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$headers) {
                $headers[] = $line;
                return strlen($line);
            },
            // Byte cap enforced during transfer -- MAXFILESIZE alone misses
            // chunked responses that carry no Content-Length.
            CURLOPT_WRITEFUNCTION => function ($ch, $chunk) use (&$data, &$size) {
                $size += strlen($chunk);
                if ($size > self::MAX_BYTES) return 0; // abort: CURLE_WRITE_ERROR
                $data .= $chunk;
                return strlen($chunk);
            },
        ]);
        $ok = curl_exec($ch) !== false;
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $mime = (string) (curl_getinfo($ch, CURLINFO_CONTENT_TYPE) ?: 'application/octet-stream');
        $location = null;
        if (in_array($code, [301, 302, 303, 307, 308], true)) {
            foreach ($headers as $h) {
                if (stripos($h, 'Location:') === 0) {
                    $location = trim(substr($h, 9));
                    break;
                }
            }
        }
        curl_close($ch);
        return [$ok && $size > 0 && $size <= self::MAX_BYTES ? $data : null, $mime, $code, $location];
    }

    /** Resolve a (possibly relative) Location header against the request URL. */
    protected static function resolveRedirect(string $base, string $location): string
    {
        if (preg_match('#^https?://#i', $location)) return $location;
        $p = parse_url($base);
        $origin = ($p['scheme'] ?? 'https') . '://' . ($p['host'] ?? '')
            . (isset($p['port']) ? ':' . $p['port'] : '');
        if (str_starts_with($location, '/')) return $origin . $location;
        $dir = preg_replace('#/[^/]*$#', '/', $p['path'] ?? '/');
        return $origin . $dir . $location;
    }

    /** Store a base64 attachment pushed up by the phone. Capped at 2MB decoded. */
    public static function putBase64(int $messageId, string $dataB64, string $mime, string $filename): bool
    {
        // Reject oversized payloads before decoding -- a huge base64 string
        // would otherwise be fully materialised in memory first.
        if (strlen($dataB64) > 3 * 1024 * 1024) return false;
        $data = base64_decode($dataB64, true);
        if ($data === false || $data === '' || strlen($data) > 2 * 1024 * 1024) return false;
        return self::put($messageId, $data, $mime, $filename);
    }

    protected static function put(int $messageId, string $data, string $mime, string $filename, ?string $ext = null): bool
    {
        $dir = WRITEPATH . 'uploads/mms/' . $messageId;
        if (!is_dir($dir)) mkdir($dir, 0775, true);

        $name = preg_replace('/[^\w.-]/', '_', $filename) ?: 'media';
        $rel  = 'uploads/mms/' . $messageId . '/' . uniqid() . '-' . substr($name, 0, 80)
            . ($ext ? '.' . $ext : '');
        file_put_contents(WRITEPATH . $rel, $data);

        (new MessageAttachmentModel())->insert([
            'message_id' => $messageId,
            'mime'       => substr($mime, 0, 100) ?: 'application/octet-stream',
            'filename'   => substr($name, 0, 255),
            'size'       => strlen($data),
            'path'       => $rel,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        return true;
    }

    /**
     * Response headers for serving a stored attachment.
     * Active content (html/svg/xml/js) is forced to download; everything gets
     * nosniff + a sandboxed CSP so nothing executes on this origin.
     */
    public static function safeHeaders(\CodeIgniter\HTTP\Response $response, string $mime, string $filename): \CodeIgniter\HTTP\Response
    {
        $base = strtolower(trim(explode(';', $mime)[0]));
        $active = (bool) preg_match('#(html|xml|svg|javascript|ecmascript|pdf)#', $base)
            || str_ends_with($base, '+xml');
        return $response
            ->setContentType($mime)
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setHeader('Content-Security-Policy', "default-src 'none'; sandbox")
            ->setHeader('Cache-Control', 'private, max-age=86400')
            ->setHeader('Content-Disposition',
                ($active ? 'attachment' : 'inline') . '; filename="' . basename($filename) . '"');
    }
}
