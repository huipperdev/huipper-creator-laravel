<?php

namespace App\Domains\Realtime\Support;

/**
 * Official Agora AccessToken2 (v007) binary packer & HMAC-SHA256 signer.
 * Spec: https://docs.agora.io/en/video-calling/develop/authentication-workflow
 */
final class AgoraAccessToken2
{
    public const VERSION = '007';

    public const SERVICE_TYPE_RTC = 1;

    public const PRIVILEGE_JOIN_CHANNEL = 1;

    public const PRIVILEGE_PUBLISH_AUDIO_STREAM = 2;

    public const PRIVILEGE_PUBLISH_VIDEO_STREAM = 3;

    public const PRIVILEGE_PUBLISH_DATA_STREAM = 4;

    public const ROLE_PUBLISHER = 1;

    public const ROLE_SUBSCRIBER = 2;

    /**
     * Builds an official v007 Agora RTC token bound to a string userAccount (ULID public_id).
     */
    public static function buildTokenWithUserAccount(
        string $appId,
        string $appCertificate,
        string $channelName,
        string $account,
        int $role = self::ROLE_PUBLISHER,
        int $tokenExpireSeconds = 300,
        ?int $privilegeExpireSeconds = null,
        ?int $issueTs = null,
        ?int $salt = null,
    ): string {
        $issueTimestamp = $issueTs ?? time();
        $randomSalt = $salt ?? random_int(1, 99_999_999);
        $privExpire = $privilegeExpireSeconds ?? $tokenExpireSeconds;

        $privileges = [
            self::PRIVILEGE_JOIN_CHANNEL => $privExpire,
        ];

        if ($role === self::ROLE_PUBLISHER) {
            $privileges[self::PRIVILEGE_PUBLISH_AUDIO_STREAM] = $privExpire;
            $privileges[self::PRIVILEGE_PUBLISH_VIDEO_STREAM] = $privExpire;
            $privileges[self::PRIVILEGE_PUBLISH_DATA_STREAM] = $privExpire;
        }

        // Pack ServiceRtc: serviceType (uint16) + privileges map + channelName + account
        $serviceRtc = self::packUint16(self::SERVICE_TYPE_RTC)
            .self::packMapUint32($privileges)
            .self::packString($channelName)
            .self::packString($account);

        // Pack token body: appId + issueTs + expire + salt + serviceCount (1) + serviceRtc
        $signingInfo = self::packString($appId)
            .self::packUint32($issueTimestamp)
            .self::packUint32($tokenExpireSeconds)
            .self::packUint32($randomSalt)
            .self::packUint16(1)
            .$serviceRtc;

        // Two-stage HMAC-SHA256 signing per Agora AccessToken2 specification
        $signing = hash_hmac('sha256', self::packUint32($issueTimestamp), $appCertificate, true);
        $signing = hash_hmac('sha256', self::packUint32($randomSalt), $signing, true);
        $signature = hash_hmac('sha256', $signingInfo, $signing, true);

        $content = self::packString($signature).$signingInfo;
        $compressed = zlib_encode($content, ZLIB_ENCODING_DEFLATE);

        if ($compressed === false) {
            $compressed = $content;
        }

        return self::VERSION.base64_encode($compressed);
    }

    private static function packUint16(int $value): string
    {
        return pack('v', $value);
    }

    private static function packUint32(int $value): string
    {
        return pack('V', $value);
    }

    private static function packString(string $value): string
    {
        return self::packUint16(strlen($value)).$value;
    }

    /**
     * @param  array<int, int>  $map
     */
    private static function packMapUint32(array $map): string
    {
        ksort($map);
        $out = self::packUint16(count($map));
        foreach ($map as $key => $value) {
            $out .= self::packUint16($key).self::packUint32($value);
        }

        return $out;
    }
}
