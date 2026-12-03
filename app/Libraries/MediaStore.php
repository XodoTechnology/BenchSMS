<?php

namespace App\Libraries;

use App\Models\MessageAttachmentModel;

/** MMS media persistence -- files live under writable/uploads/mms/{message_id}/ */
class MediaStore
{
    /** Fetch a remote media URL and attach it to a message. */
    public static function fetchRemote(int $messageId, string $url): bool
    {
        if (!preg_match('#^https?://#i', $url)) return false;

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_MAXFILESIZE    => 5 * 1024 * 1024, // MMS practical ceiling
        ]);
        $data = curl_exec($ch);
        $mime = curl_getinfo($ch, CURLINFO_CONTENT_TYPE) ?: 'application/octet-stream';
        $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if (!$data || $code >= 400) return false;

        $ext  = \Config\Mimes::guessExtensionFromType(explode(';', $mime)[0]) ?? 'bin';
        $name = basename(parse_url($url, PHP_URL_PATH) ?: '') ?: 'media';
        return self::put($messageId, $data, explode(';', $mime)[0], $name, $ext);
    }

    /** Store a base64 attachment pushed up by the phone. */
    public static function putBase64(int $messageId, string $dataB64, string $mime, string $filename): bool
    {
        $data = base64_decode($dataB64, true);
        if ($data === false || $data === '') return false;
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
}
