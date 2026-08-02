<?php

declare(strict_types=1);

namespace Tests\Integration\Infrastructure\Admin;

use App\Infrastructure\Admin\Persistence\PdoAdminReadRepository;
use App\Infrastructure\Database\ConnectionFactory;
use PHPUnit\Framework\TestCase;

final class PdoAdminReadRepositoryTest extends TestCase
{
    public function testDashboardFiltersAndPagination(): void
    {
        $db = ConnectionFactory::create(['dsn' => 'sqlite::memory:','user' => null,'password' => null]);
        $root = dirname(__DIR__, 4);
        foreach (glob($root . '/database/migrations/*.sql') ?: [] as $migration) {
            $db->exec((string) file_get_contents($migration));
        }
        $db->exec("INSERT INTO users(email,password_hash,role) VALUES ('admin@test.fr','x','admin'),('client@test.fr','x','client'),('lawyer@test.fr','x','lawyer')");
        $db->exec("INSERT INTO lawyers(user_id,first_name,last_name,bar_name,registration_number,address_line,postal_code,city,status) VALUES(3,'Jeanne','Martin','Paris','ADM-1','1 rue','75001','Paris','pending_approval')");
        $db->exec("INSERT INTO consultation_services(lawyer_id,title,duration_minutes,price_cents,mode) VALUES(1,'Consultation',60,15000,'both')");
        $db->exec("INSERT INTO appointments(client_user_id,lawyer_id,consultation_service_id,mode,start_at,end_at,price_cents,status) VALUES(2,1,1,'video','2030-01-01 10:00:00','2030-01-01 11:00:00',15000,'confirmed')");
        $db->exec("INSERT INTO payments(appointment_id,provider,provider_reference,amount_cents,currency,status,idempotency_key) VALUES(1,'local','ref',15000,'EUR','succeeded','key-12345')");
        $repository = new PdoAdminReadRepository($db);

        $dashboard = $repository->dashboard();
        self::assertSame(3, $dashboard['users_total']);
        self::assertSame(1, $dashboard['profiles_pending']);
        self::assertSame(15_000, $dashboard['revenue_cents']);
        self::assertSame(1, $repository->users(1, 10, 'client')->total);
        self::assertSame('pending_approval', $repository->lawyers(1, 10, 'pending_approval')->items[0]['status']);
        self::assertSame(1, $repository->appointments(1, 10, 'confirmed')->total);
        self::assertSame(1, $repository->payments(1, 10, 'succeeded')->total);
    }
}
