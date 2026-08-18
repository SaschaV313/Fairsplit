<?php declare(strict_types=1);
namespace FairShare\Support;

final class Id
{
    private const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    public static function ulid(): string
    {
        $bytes = pack('J', (int) floor(microtime(true) * 1000)) . random_bytes(10);
        $bits = '';
        foreach (str_split($bytes) as $byte) $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        $bits = str_pad($bits, 130, '0', STR_PAD_LEFT);
        $out = '';
        for ($i = 0; $i < 26; $i++) $out .= self::ALPHABET[bindec(substr($bits, $i * 5, 5))];
        return $out;
    }
}
