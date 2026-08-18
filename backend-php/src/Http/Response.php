<?php declare(strict_types=1);
namespace FairShare\Http;

final class Response
{
    public static function json(array $data, int $status = 200, array $headers = []): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        foreach ($headers as $name => $value) header("{$name}: {$value}");
        echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        exit;
    }

    public static function error(string $code, string $message, int $status, array $fields = []): never
    {
        $error = ['code' => $code, 'message' => $message];
        if ($fields !== []) $error['fields'] = $fields;
        self::json(['error' => $error], $status);
    }
}
