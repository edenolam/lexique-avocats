<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller;

use App\Application\Identity\CurrentUser\GetCurrentUser;
use App\Application\Identity\Login\LoginUser;
use App\Application\Identity\Port\AuthenticatedSession;
use App\Application\Identity\Register\RegisterUser;
use App\Domain\Identity\Role;
use App\Domain\Identity\User;
use App\Application\Identity\Security\LoginRateLimiter;
use App\Application\Identity\Exception\InvalidCredentials;
use App\Presentation\Http\Request;
use App\Presentation\Http\Response;
use InvalidArgumentException;

final readonly class IdentityController
{
    public function __construct(
        private RegisterUser $registerUser,
        private LoginUser $loginUser,
        private GetCurrentUser $getCurrentUser,
        private AuthenticatedSession $session,
        private LoginRateLimiter $loginRateLimiter,
    ) {
    }

    public function registerClient(Request $request): Response
    {
        return $this->register($request, Role::Client);
    }

    public function registerLawyer(Request $request): Response
    {
        return $this->register($request, Role::Lawyer);
    }

    public function login(Request $request): Response
    {
        $email = $this->requiredString($request, 'email');
        $this->loginRateLimiter->assertAllowed($email, $request->clientIp);
        try {
            $user = $this->loginUser->execute($email, $this->requiredString($request, 'password'));
        } catch (InvalidCredentials $exception) {
            $this->loginRateLimiter->registerFailure($email, $request->clientIp);
            throw $exception;
        }
        $this->loginRateLimiter->reset($email, $request->clientIp);

        return Response::json(['user' => $this->serialize($user)]);
    }

    public function logout(Request $request): Response
    {
        $this->session->clear();

        return new Response(status: 204);
    }

    public function me(Request $request): Response
    {
        $user = $this->getCurrentUser->execute();
        if ($user === null) {
            return Response::json(['error' => 'Authentification requise.'], 401);
        }

        return Response::json(['user' => $this->serialize($user)]);
    }

    private function register(Request $request, Role $role): Response
    {
        $user = $this->registerUser->execute(
            $this->requiredString($request, 'email'),
            $this->requiredString($request, 'password'),
            $role,
        );

        return Response::json(['user' => $this->serialize($user)], 201);
    }

    private function requiredString(Request $request, string $name): string
    {
        $value = $request->parsedBody[$name] ?? null;
        if (!is_string($value) || trim($value) === '') {
            throw new InvalidArgumentException(sprintf('Le champ « %s » est obligatoire.', $name));
        }

        return $value;
    }

    /** @return array{id: int, email: string, role: string} */
    private function serialize(User $user): array
    {
        return [
            'id' => $user->id ?? throw new \LogicException('Utilisateur non persisté.'),
            'email' => $user->email->value,
            'role' => $user->role->value,
        ];
    }
}
