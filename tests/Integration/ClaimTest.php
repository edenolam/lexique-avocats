<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Application\Identity\CurrentUser\GetCurrentUser;
use App\Application\Identity\Port\AuthenticatedSession;
use App\Infrastructure\Http\Controller\ClaimController;
use App\Infrastructure\Identity\Persistence\PdoUserRepository;
use App\Infrastructure\Lawyer\Persistence\ProfessionalContacts;
use App\Presentation\Http\Request;
use InvalidArgumentException;
use PDO;
use PHPUnit\Framework\TestCase;

final class ClaimTest extends TestCase
{
    private string $file;
    private PDO $db;
    private const ID = 'abcdef1234567890';

    protected function setUp(): void
    {
        $this->file = tempnam(sys_get_temp_dir(), 'claim');
        $this->db = new PDO('sqlite:' . $this->file);
        $this->db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        foreach (glob(dirname(__DIR__, 2) . '/database/migrations/*.sql') as $file) {
            $this->db->exec(file_get_contents($file));
        }
        $this->db->exec("CREATE TABLE directory(public_id,first_name,last_name,city,bar_name);
            INSERT INTO directory VALUES('abcdef1234567890','Anne','Test','Paris','Paris');
            INSERT INTO users(email,password_hash,role) VALUES ('a@example.org','x','lawyer'),
            ('b@example.org','x','lawyer'), ('c@example.org','x','admin'), ('d@example.org','x','client')");
    }

    protected function tearDown(): void
    {
        unlink($this->file);
    }

    private function controller(int $id): ClaimController
    {
        $session = $this->createStub(AuthenticatedSession::class);
        $session->method('userId')->willReturn($id);
        $current = new GetCurrentUser(new PdoUserRepository($this->db), $session);
        return new ClaimController($this->db, $this->file, $current);
    }

    public function testOnlyVerifiedOwnerCanEdit(): void
    {
        $lawyer = $this->controller(1);
        $other = $this->controller(2);
        $admin = $this->controller(3);
        $args = ['id' => self::ID];
        $post = new Request('POST', '/', routeParameters: $args);
        $fields = ['phone' => '01 23 45 67 89', 'email' => '', 'website' => ''];
        $edit = new Request('PUT', '/', parsedBody: $fields, routeParameters: $args);
        self::assertSame(403, $this->controller(4)->manage($post)->status);
        $claim = json_decode($lawyer->manage($post)->body, true);
        self::assertSame('pending', $claim['status']);
        self::assertSame(409, $lawyer->manage($post)->status);
        self::assertSame(403, $lawyer->manage($edit)->status);
        self::assertSame(403, $lawyer->review($post)->status);
        $review = fn ($code, $action = 'approved') => $admin->review(new Request('POST', '/', parsedBody: [
            'claim' => $claim['id'], 'verified' => true, 'code' => $code, 'action' => $action,
        ], routeParameters: $args));
        self::assertSame(409, $review('wrong')->status);
        self::assertSame(200, $review($claim['verification_code'])->status);
        self::assertSame(403, $other->manage($edit)->status);
        self::assertSame(409, $other->manage($post)->status);
        self::assertSame(200, $lawyer->manage($edit)->status);
        $contacts = new ProfessionalContacts($this->db, '');
        $row = ['public_id' => self::ID];
        self::assertSame('0123456789', $contacts->get($row)['phone']);
        self::assertSame(200, $lawyer->report($post)->status);
        self::assertSame(200, $lawyer->report($post)->status);
        $queue = new Request('GET', '/admin/claims');
        self::assertCount(1, json_decode($admin->review($queue)->body, true)['reports']);
        self::assertSame(200, $review('', 'hide')->status);
        self::assertCount(0, json_decode($admin->review($queue)->body, true)['reports']);
        self::assertSame([], $contacts->get($row));
        self::assertSame(200, $review('', 'revoked')->status);
        self::assertSame(403, $lawyer->manage($edit)->status);
    }

    public function testPublicImportRequiresMatchingSnapshotAndRecentSource(): void
    {
        $this->db->exec("CREATE TABLE contacts(public_id,snapshot,street,postal_code,source,phone,email,website,checked);
            INSERT INTO contacts VALUES('abcdef1234567890','2026-12-15','1 rue A','75001',
            'https://www.openstreetmap.org/node/1','01 23 45 67 89','','javascript:bad',date('now'))");
        $contacts = new ProfessionalContacts($this->db, $this->file);
        $row = ['public_id' => self::ID, 'street' => '1 rue A', 'postal_code' => '75001', 'snapshot' => '2026-12-15'];
        self::assertSame('0123456789', $contacts->get($row)['phone']);
        self::assertSame('', $contacts->get($row)['website']);
        self::assertSame([], $contacts->get(['street' => '2 rue A'] + $row));
        self::assertSame([], $contacts->get(['snapshot' => '2026-12-16'] + $row));
        $this->db->exec("UPDATE contacts SET checked=date('now','-31 days')");
        self::assertSame([], $contacts->get($row));
    }

    public function testUntrustedFields(): void
    {
        $bad = ['phone' => 'x', 'email' => 'a%0Ab@example.org', 'website' => 'javascript:alert(1)'];
        self::assertSame([], array_filter(ProfessionalContacts::clean($bad, false)));
        $this->expectException(InvalidArgumentException::class);
        ProfessionalContacts::clean(['website' => 'https://trusted.org@elsewhere.org/']);
    }
}
