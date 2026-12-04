<?php
declare(strict_types=1);

namespace Tylio\Controllers;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Tylio\Services\ThemeUpdater;

class ThemeUpdateController
{
    public function __construct(protected ThemeUpdater $updater) {}

    public function check(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return AuthController::json($response, ['themes' => (object)$this->updater->check()]);
    }

    /** @param array<string,string> $args */
    public function update(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $result = $this->updater->update((string)$args['name']);
        return AuthController::json($response, $result, $result['ok'] ? 200 : 422);
    }
}
