<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\ApiException;
use App\Http\Response;

final class ClientController
{
    private readonly string $publicPath;

    public function __construct()
    {
        $this->publicPath = dirname(__DIR__, 2) . '/public';
    }

    public function page(string $file): Response
    {
        if (!in_array($file, ['index.html', 'login.html', 'register.html', 'profile.html'], true)) {
            throw ApiException::notFound();
        }

        return Response::html($this->readPublicFile($file));
    }

    public function asset(string $file): Response
    {
        $types = [
            'app.js' => 'text/javascript; charset=utf-8',
            'styles.css' => 'text/css; charset=utf-8',
        ];

        if (!isset($types[$file])) {
            throw ApiException::notFound();
        }

        return Response::raw($this->readPublicFile($file), $types[$file]);
    }

    private function readPublicFile(string $file): string
    {
        $path = $this->publicPath . '/' . $file;

        if (!is_file($path)) {
            throw ApiException::notFound();
        }

        return (string) file_get_contents($path);
    }
}
