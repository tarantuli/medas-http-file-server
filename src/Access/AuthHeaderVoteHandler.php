<?php

declare(strict_types=1);

namespace Medas\HttpFileServer\Access;

use Medas\Core\{
    Attributes\EventListener,
    Attributes\Service,
    Events\AllowedAccess,
    Interfaces\AuthenticationTokenController
};

#[Service]
readonly class AuthHeaderVoteHandler
{
    public function __construct(
        private AuthenticationTokenController $tokenController,
    )
    {
    }

    #[EventListener]
    public function handleRequest(AuthHeaderVote $authVote): void
    {
        $authHeader = $this->findHeader($authVote->request->headers, 'Authorization');

        if ($authHeader === null) {
            // No Authorization header - this handler abstains rather than
            // explicitly allowing or denying. RequestHandler treats an
            // abstained (still-null) vote as denied by default - see the
            // comment there. A reverse proxy or other trusted upstream
            // that strips/replaces the header before requests reach here
            // is expected to be the thing that actually grants access in
            // that case, not this handler.
            return;
        }

        if (!str_starts_with($authHeader, 'Bearer ')) {
            $this->disallow($authVote);

            return;
        }

        $token = substr($authHeader, 7);

        if ($this->tokenController->data($token) === null) {
            $this->disallow($authVote);

            return;
        }

        $authVote->allowedAccess = AllowedAccess::Allowed;
    }

    // Header names are case-insensitive, and over HTTP/2 they always arrive in lower
    // case, so getallheaders() may well return "authorization".
    private function findHeader(array $headers, string $name): string|null
    {
        foreach ($headers as $headerName => $value) {
            if (strcasecmp((string) $headerName, $name) === 0) {
                return $value;
            }
        }

        return null;
    }

    private function disallow(AuthHeaderVote $authVote): void
    {
        $authVote->allowedAccess = AllowedAccess::Denied;
    }
}
