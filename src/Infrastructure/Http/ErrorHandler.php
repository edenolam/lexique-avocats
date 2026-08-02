<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Application\Identity\Exception\EmailAlreadyUsed;
use App\Application\Identity\Exception\InvalidCredentials;
use App\Application\Identity\Exception\WeakPassword;
use App\Application\Identity\Exception\TooManyLoginAttempts;
use App\Application\Lawyer\Exception\AccessDenied;
use App\Application\Lawyer\Exception\ProfileNotFound;
use App\Application\Lawyer\Exception\RegistrationNumberAlreadyUsed;
use App\Application\Service\Exception\ServiceNotFound;
use App\Application\Appointment\Exception\AppointmentNotFound;
use App\Application\Appointment\Exception\SlotUnavailable;
use App\Presentation\Http\Response;
use InvalidArgumentException;
use JsonException;
use Throwable;
use DomainException;
use App\Infrastructure\Http\Security\InvalidCsrfToken;
use App\Application\Notification\Exception\NotificationNotFound;
use App\Application\Video\Exception\VideoAccessDenied;
use App\Application\Payment\Exception\PaymentNotFound;
use App\Application\Payment\Exception\InvalidWebhook;

final readonly class ErrorHandler
{
    public function __construct(private bool $debug = false)
    {
    }

    public function handle(Throwable $exception): Response
    {
        return match (true) {
            $exception instanceof InvalidCredentials => Response::json(['error' => $exception->getMessage()], 401),
            $exception instanceof TooManyLoginAttempts => Response::json(['error' => $exception->getMessage()], 429),
            $exception instanceof InvalidCsrfToken => Response::json(['error' => $exception->getMessage()], 403),
            $exception instanceof VideoAccessDenied => Response::json(['error' => $exception->getMessage()], 403),
            $exception instanceof InvalidWebhook => Response::json(['error' => $exception->getMessage()], 401),
            $exception instanceof EmailAlreadyUsed => Response::json(['error' => $exception->getMessage()], 409),
            $exception instanceof RegistrationNumberAlreadyUsed => Response::json(['error' => $exception->getMessage()], 409),
            $exception instanceof AccessDenied => Response::json(['error' => $exception->getMessage()], 403),
            $exception instanceof ProfileNotFound => Response::json(['error' => $exception->getMessage()], 404),
            $exception instanceof ServiceNotFound => Response::json(['error' => $exception->getMessage()], 404),
            $exception instanceof AppointmentNotFound => Response::json(['error' => $exception->getMessage()], 404),
            $exception instanceof NotificationNotFound => Response::json(['error' => $exception->getMessage()], 404),
            $exception instanceof PaymentNotFound => Response::json(['error' => $exception->getMessage()], 404),
            $exception instanceof SlotUnavailable => Response::json(['error' => $exception->getMessage()], 409),
            $exception instanceof WeakPassword,
            $exception instanceof InvalidArgumentException,
            $exception instanceof JsonException => Response::json(['error' => $exception->getMessage()], 422),
            $exception instanceof DomainException => Response::json(['error' => $exception->getMessage()], 422),
            default => Response::json([
                'error' => 'Une erreur interne est survenue.',
                ...($this->debug ? ['detail' => $exception->getMessage()] : []),
            ], 500),
        };
    }
}
