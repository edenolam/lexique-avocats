<?php

declare(strict_types=1);

if (PHP_SAPI === 'cli-server') {
    $staticPath = __DIR__ . (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
    if (is_file($staticPath)) {
        return false;
    }
}

use App\Infrastructure\Http\Controller\ClaimController;
use App\Application\Health\CheckHealth;
use App\Application\Availability\Manage\ManageAvailability;
use App\Application\Availability\Slots\GetAvailableSlots;
use App\Application\Appointment\Book\BookAppointment;
use App\Application\Appointment\Manage\ManageAppointments;
use App\Application\Notification\Manage\ManageUserNotifications;
use App\Application\Video\Access\ManageVideoAccess;
use App\Application\Payment\Manage\ManagePayments;
use App\Application\Admin\Query\AdminQueries;
use App\Application\Identity\CurrentUser\GetCurrentUser;
use App\Application\Identity\Login\LoginUser;
use App\Application\Identity\Register\RegisterUser;
use App\Application\Lawyer\Profile\GetLawyerProfile;
use App\Application\Lawyer\Profile\ListSpecialties;
use App\Application\Lawyer\Profile\SaveLawyerProfile;
use App\Application\Lawyer\Review\ReviewLawyerProfile;
use App\Application\Lawyer\Review\SubmitLawyerProfile;
use App\Application\Lawyer\Search\SearchLawyers;
use App\Application\Service\ListServices\ListPublicConsultationServices;
use App\Application\Service\Manage\ManageConsultationServices;
use App\Infrastructure\Config\EnvironmentLoader;
use App\Infrastructure\Availability\Persistence\PdoAvailabilityRepository;
use App\Infrastructure\Appointment\Persistence\PdoAppointmentRepository;
use App\Infrastructure\Database\ConnectionFactory;
use App\Infrastructure\Http\Controller\IdentityController;
use App\Infrastructure\Http\Controller\ConsultationServiceController;
use App\Infrastructure\Http\Controller\AvailabilityController;
use App\Infrastructure\Http\Controller\AppointmentController;
use App\Infrastructure\Http\Controller\SecurityController;
use App\Infrastructure\Http\Controller\NotificationController;
use App\Infrastructure\Http\Controller\VideoController;
use App\Infrastructure\Http\Controller\PaymentController;
use App\Infrastructure\Http\Controller\AdminController;
use App\Infrastructure\Http\Controller\LawyerProfileController;
use App\Infrastructure\Http\ErrorHandler;
use App\Infrastructure\Http\Security\CsrfProtection;
use App\Infrastructure\Http\Security\CsrfTokenManager;
use App\Infrastructure\Http\Security\SecurityHeaders;
use App\Infrastructure\Http\Controller\HealthController;
use App\Infrastructure\Identity\Persistence\PdoUserRepository;
use App\Infrastructure\Identity\Security\NativePasswordHasher;
use App\Infrastructure\Identity\Security\PhpSession;
use App\Infrastructure\Identity\Security\PdoLoginRateLimiter;
use App\Infrastructure\Lawyer\Persistence\CnbDirectory;
use App\Infrastructure\Lawyer\Persistence\PdoLawyerProfileRepository;
use App\Infrastructure\Lawyer\Persistence\PdoSpecialtyRepository;
use App\Infrastructure\Service\Persistence\PdoConsultationServiceRepository;
use App\Infrastructure\Notification\Persistence\PdoUserNotificationRepository;
use App\Infrastructure\Shared\SystemClock;
use App\Infrastructure\Video\Persistence\PdoVideoRoomRepository;
use App\Infrastructure\Video\Provider\LocalVideoRoomProvider;
use App\Infrastructure\Video\Security\HmacVideoAccessTokenSigner;
use App\Infrastructure\Payment\Gateway\LocalPaymentGateway;
use App\Infrastructure\Payment\Persistence\PdoPaymentRepository;
use App\Infrastructure\Admin\Persistence\PdoAdminReadRepository;
use App\Infrastructure\Logging\JsonStderrLogger;
use App\Infrastructure\Http\Controller\PublicDirectoryController;
use App\Presentation\Http\Request;
use App\Presentation\Http\Response;
use App\Presentation\Http\Router;
use App\Domain\Availability\SlotGenerator;

require dirname(__DIR__) . '/vendor/autoload.php';

EnvironmentLoader::load(dirname(__DIR__) . '/.env');

$config = require dirname(__DIR__) . '/config/app.php';
$logger = new JsonStderrLogger();
if ($config['environment'] === 'production' && getenv('VIDEO_TOKEN_SECRET') === false && !isset($_ENV['VIDEO_TOKEN_SECRET'])) {
    throw new RuntimeException('VIDEO_TOKEN_SECRET doit être défini en production.');
}
if ($config['environment'] === 'production' && getenv('PAYMENT_WEBHOOK_SECRET') === false && !isset($_ENV['PAYMENT_WEBHOOK_SECRET'])) {
    throw new RuntimeException('PAYMENT_WEBHOOK_SECRET doit être défini en production.');
}
$connection = ConnectionFactory::create($config['database']);
$users = new PdoUserRepository($connection);
$passwordHasher = new NativePasswordHasher();
$session = new PhpSession();
$csrfTokens = new CsrfTokenManager($session);
$identity = new IdentityController(
    new RegisterUser($users, $passwordHasher),
    new LoginUser($users, $passwordHasher, $session),
    new GetCurrentUser($users, $session),
    $session,
    new PdoLoginRateLimiter($connection),
);
$currentUser = new GetCurrentUser($users, $session);
$cnbFile = dirname(__DIR__) . '/var/database/cnb.sqlite';
$profiles = new PdoLawyerProfileRepository($connection, new CnbDirectory($cnbFile));
$publicDirectory = new PublicDirectoryController($connection, $cnbFile);
$lawyers = new LawyerProfileController(
    new SaveLawyerProfile($currentUser, $profiles),
    new GetLawyerProfile($profiles, $currentUser),
    new ListSpecialties(new PdoSpecialtyRepository($connection)),
    new SubmitLawyerProfile($currentUser, $profiles),
    new ReviewLawyerProfile($currentUser, $profiles),
    new SearchLawyers($profiles),
);
$consultationServiceRepository = new PdoConsultationServiceRepository($connection);
$consultationServices = new ConsultationServiceController(
    new ManageConsultationServices($currentUser, $profiles, $consultationServiceRepository),
    new ListPublicConsultationServices(new GetLawyerProfile($profiles, $currentUser), $consultationServiceRepository),
);
$availabilityRepository = new PdoAvailabilityRepository($connection);
$appointmentRepository = new PdoAppointmentRepository($connection);
$getAvailableSlots = new GetAvailableSlots(
    new GetLawyerProfile($profiles, $currentUser),
    $consultationServiceRepository,
    $availabilityRepository,
    new SlotGenerator(),
    $appointmentRepository,
);
$availability = new AvailabilityController(
    new ManageAvailability($currentUser, $profiles, $availabilityRepository),
    $getAvailableSlots,
);
$bookAppointment = new BookAppointment($currentUser, $consultationServiceRepository, $getAvailableSlots, $appointmentRepository);
$managePayments = new ManagePayments(
    $currentUser,
    $appointmentRepository,
    new PdoPaymentRepository($connection),
    new LocalPaymentGateway($config['payment']['webhook_secret']),
);
$appointments = new AppointmentController(
    $bookAppointment,
    new ManageAppointments($currentUser, $profiles, $appointmentRepository, $bookAppointment, $managePayments),
);
$payments = new PaymentController($managePayments);
$admin = new AdminController(new AdminQueries($currentUser, new PdoAdminReadRepository($connection)));
$security = new SecurityController($csrfTokens);
$notifications = new NotificationController(new ManageUserNotifications(
    $currentUser,
    new PdoUserNotificationRepository($connection),
));
$video = new VideoController(new ManageVideoAccess(
    $currentUser,
    $appointmentRepository,
    $profiles,
    new PdoVideoRoomRepository($connection),
    new LocalVideoRoomProvider(),
    new HmacVideoAccessTokenSigner($config['video']['token_secret']),
    new SystemClock(),
));

$router = new Router();
$webApplication = static fn (Request $request) => Response::html(
    (string) file_get_contents(__DIR__ . '/app.html')
);
$router->get('/', $webApplication);
$router->get('/app', $webApplication);
foreach (['faq', 'cgv', 'confidentialite'] as $page) {
    $router->get('/' . $page, static fn (Request $request) => Response::html(
        (string) file_get_contents(__DIR__ . '/' . $page . '.html')
    ));
}
$router->get('/cabinets/{siren}', [$publicDirectory, 'firm']);
$router->get("/barreaux", [$publicDirectory, "browse"]);
$router->get("/barreaux/{bar}", [$publicDirectory, "browse"]);
$router->get("/avocats/{city}/{specialty}", [$publicDirectory, "browse"]);
$router->get('/avocats/{slug}', [$publicDirectory, 'show']);
$router->get('/robots.txt', [$publicDirectory, 'robots']);
$router->get('/sitemap.xml', [$publicDirectory, 'index']);
$router->get('/sitemap-pages.xml', [$publicDirectory, 'pages']);
$router->get('/api', static fn (Request $request) => Response::json([
    'application' => 'lexique-avocats',
    'status' => 'ok',
    'endpoints' => [
        'GET /health',
        'POST /auth/register/client',
        'POST /auth/register/lawyer',
        'POST /auth/login',
        'POST /auth/logout',
        'GET /auth/me',
        'GET /auth/csrf',
        'GET /specialties',
        'PUT /lawyer/profile',
        'POST /lawyer/profile/submit',
        'POST /admin/lawyers/{id}/approve',
        'POST /admin/lawyers/{id}/reject',
        'GET /lawyers',
        'GET /lawyers/{id}',
        'POST /lawyer/services',
        'GET /lawyer/services',
        'PUT /lawyer/services/{id}',
        'DELETE /lawyer/services/{id}',
        'POST /lawyer/services/{id}/activate',
        'GET /lawyers/{id}/services',
        'PUT /lawyer/availability/weekly',
        'GET /lawyer/availability',
        'POST /lawyer/availability/time-off',
        'DELETE /lawyer/availability/time-off/{id}',
        'GET /lawyers/{id}/slots',
        'POST /appointments',
        'GET /appointments',
        'POST /appointments/{id}/cancel',
        'PUT /appointments/{id}/reschedule',
        'GET /notifications',
        'POST /notifications/{id}/read',
        'POST /appointments/{id}/video-access',
        'GET /video/join',
        'POST /appointments/{id}/payment',
        'GET /appointments/{id}/payment',
        'POST /webhooks/payments/local',
        'GET /admin/dashboard',
        'GET /admin/users',
        'GET /admin/lawyers',
        'GET /admin/appointments',
        'GET /admin/payments',
    ],
]));
$router->get('/health', new HealthController(new CheckHealth()));
$router->post('/auth/register/client', [$identity, 'registerClient']);
$router->post('/auth/register/lawyer', [$identity, 'registerLawyer']);
$router->post('/auth/login', [$identity, 'login']);
$router->post('/auth/logout', [$identity, 'logout']);
$claims = new ClaimController($connection, $cnbFile, $currentUser);
$router->get('/claims/{id}', [$claims, 'manage']);
$router->post('/claims/{id}', [$claims, 'manage']);
$router->put('/claims/{id}', [$claims, 'manage']);
$router->post('/claims/{id}/report', [$claims, 'report']);
$router->get('/admin/firm-contacts', [$claims, 'firmContacts']);
$router->post('/admin/firm-contacts/{id}', [$claims, 'firmContacts']);
$router->get('/admin/claims', [$claims, 'review']);
$router->post('/admin/claims/{id}', [$claims, 'review']);
$router->get('/auth/me', [$identity, 'me']);
$router->get('/auth/csrf', [$security, 'csrfToken']);
$router->get('/specialties', [$lawyers, 'specialties']);
$router->put('/lawyer/profile', [$lawyers, 'save']);
$router->post('/lawyer/profile/submit', [$lawyers, 'submit']);
$router->post('/admin/lawyers/{id}/approve', [$lawyers, 'approve']);
$router->post('/admin/lawyers/{id}/reject', [$lawyers, 'reject']);
$router->get('/lawyers', [$lawyers, 'search']);
$router->get('/lawyers/{id}', [$lawyers, 'show']);
$router->post('/lawyer/services', [$consultationServices, 'create']);
$router->get('/lawyer/services', [$consultationServices, 'mine']);
$router->put('/lawyer/services/{id}', [$consultationServices, 'update']);
$router->delete('/lawyer/services/{id}', [$consultationServices, 'deactivate']);
$router->post('/lawyer/services/{id}/activate', [$consultationServices, 'activate']);
$router->get('/lawyers/{id}/services', [$consultationServices, 'publicList']);
$router->put('/lawyer/availability/weekly', [$availability, 'replaceWeekly']);
$router->get('/lawyer/availability', [$availability, 'showMine']);
$router->post('/lawyer/availability/time-off', [$availability, 'addTimeOff']);
$router->delete('/lawyer/availability/time-off/{id}', [$availability, 'removeTimeOff']);
$router->get('/lawyers/{id}/slots', [$availability, 'slots']);
$router->post('/appointments', [$appointments, 'book']);
$router->get('/appointments', [$appointments, 'list']);
$router->post('/appointments/{id}/cancel', [$appointments, 'cancel']);
$router->put('/appointments/{id}/reschedule', [$appointments, 'reschedule']);
$router->get('/notifications', [$notifications, 'list']);
$router->post('/notifications/{id}/read', [$notifications, 'markAsRead']);
$router->post('/appointments/{id}/video-access', [$video, 'requestAccess']);
$router->get('/video/join', [$video, 'join']);
$router->post('/appointments/{id}/payment', [$payments, 'create']);
$router->get('/appointments/{id}/payment', [$payments, 'show']);
$router->post('/webhooks/payments/local', [$payments, 'webhook']);
$router->get('/admin/dashboard', [$admin, 'dashboard']);
$router->get('/admin/users', [$admin, 'users']);
$router->get('/admin/lawyers', [$admin, 'lawyers']);
$router->get('/admin/appointments', [$admin, 'appointments']);
$router->get('/admin/payments', [$admin, 'payments']);

$startedAt = microtime(true);
$requestId = bin2hex(random_bytes(16));
try {
    $request = Request::fromGlobals();
    $requestId = $request->requestId;
    (new CsrfProtection($csrfTokens))->validate($request);
    $response = $router->dispatch($request);
} catch (Throwable $exception) {
    $logger->error('http.request.failed', [
        'request_id' => $requestId,
        'exception' => $exception::class,
        'message' => $config['debug'] ? $exception->getMessage() : 'redacted',
    ]);
    $response = (new ErrorHandler($config['debug']))->handle($exception);
}

$logger->info('http.request.completed', [
    'request_id' => $requestId,
    'method' => $_SERVER['REQUEST_METHOD'] ?? 'GET',
    'path' => parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH),
    'status' => $response->status,
    'duration_ms' => round((microtime(true) - $startedAt) * 1000, 2),
    'client_ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
]);
(new SecurityHeaders())->apply($response, $requestId)->send();
